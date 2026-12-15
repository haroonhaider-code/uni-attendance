<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\RoleTemplate;
use App\Models\User;
use App\Models\UserPermission;
use App\Support\CaseInsensitiveUnique;
use App\Support\LikeSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Login / user management UI (Admin fix, role testing 2026-12-03).
 * Admins only (manage-employees gate): list logins, create a login and
 * link it to an Employee, set its role, reset its password.
 *
 * Role safety mirrors EmployeeController:
 * - 'role' is NOT mass-assignable (User::$fillable) - it is set only by
 *   explicit assignment here.
 * - Only a super_admin may SET admin/super_admin.
 * - The last effective admin can never be demoted or deleted, and an
 *   admin can never demote their own login (another admin must do it).
 * - A user's effective role is the higher of users.role and the linked
 *   Employee.role, so changing a login role also syncs the linked
 *   employee record (and vice versa in EmployeeController) - the two
 *   must not drift apart.
 */
class UserController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage-employees');

        $search = $request->input('search');
        // Q7 (security audit 2026-12-08): LIKE wildcard escape -
        // `%` ya `_` search mein aaye to woh wildcard na banein.
        // $search khud view ko waisa hi jata hai jaisa user ne
        // likha, query mein sirf $likeSearch istemal hota hai.
        $likeSearch = LikeSearch::pattern((string) $search);
        // C19: role filter - filters the login's stored role (the Role
        // column shows effectiveRole(); in practice the two agree - the
        // stored role wins every rank tie).
        $role = $request->input('role');

        $users = User::with('employee')
            ->when($search, function ($query) use ($likeSearch) {
                $query->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch])
                    ->orWhereRaw("LOWER(email) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch]);
            })
            ->when($role, fn ($query) => $query->where('role', $role))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'search' => $search,
            'role' => $role,
            // Per-user rights (Haroon, 2026-12-06): ids on this page
            // holding any individual grant - the list shows a small
            // "extra rights" tag on them (plan §4).
            'extraRightsUserIds' => UserPermission::userIdsWithGrants($users->pluck('id')->all()),
        ]);
    }

    public function create()
    {
        Gate::authorize('manage-employees');

        // Fix (Role Test Admin, D1): EmployeeController redirects here
        // after creating an employee - pre-select that employee so the
        // login is linked to them without hunting through the list.
        $requested = request()->input('employee_id');
        $selectedEmployeeId = $requested && Employee::where('id', (int) $requested)->exists()
            ? (int) $requested : null;

        return view('users.create', [
            'employees' => Employee::orderBy('name')->get(),
            'selectedEmployeeId' => $selectedEmployeeId,
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-employees');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', new CaseInsensitiveUnique('users', 'email')],
            'password' => ['required', 'string', 'max:72', Password::min(12)->letters()->numbers(), 'confirmed'],
            'employee_id' => 'nullable|exists:employees,id|unique:users,employee_id',
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
        ]);

        // Department Manager (2026-12-03): ONLY super_admin may assign
        // 'department_manager' - same rule as admin.
        if (in_array($data['role'], ['admin', 'super_admin', 'department_manager'], true) && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Two-step approval (2026-12-04, P1-2): a Department Head
        // WITHOUT a linked employee (or linked to an employee with no
        // department) sees nothing and decides nothing - fail closed
        // at creation, not at first login. Refuse, with a clear
        // message, instead of saving a broken manager account.
        if ($data['role'] === 'department_manager') {
            $linked = isset($data['employee_id']) ? Employee::find($data['employee_id']) : null;
            if (! $linked || $linked->department_id === null) {
                return back()->withInput()->withErrors(['employee_id' => 'A Department Head must be linked to an employee who belongs to a department - without a link and a department the account sees nothing and cannot approve.']);
            }
        }

        // Standalone admin (Haroon, 2026-12-06): admin / super_admin
        // logins are standalone accounts, NEVER linked to an employee
        // - so they never get a My Record. Haroon's own login
        // (employee 7044) is the one exception and stays untouched.
        // Enforced server-side: hiding the field is not enough.
        if (in_array($data['role'], ['admin', 'super_admin'], true) && ! empty($data['employee_id'])) {
            return back()->withInput()->withErrors(['employee_id' => 'An admin or super_admin login is standalone - it cannot be linked to an employee. Leave "Link to Employee" empty.']);
        }

        $user = new User();
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->password = Hash::make($data['password']);
        $user->employee_id = $data['employee_id'] ?? null;
        $user->role = $data['role'];
        // Must-change-password (audit Q3, 2026-12-05): Admin ne
        // password diya hai, is liye user ko pehli login par apna
        // password badalna LAZMI hai - tab tak dashboard nahi khulay ga.
        $user->must_change_password = true;
        $user->save();

        $this->syncEmployeeRole($user);
        $this->syncEmployeePhoto($user);

        // Q5 fix (security audit, 2026-12-08): audit log mein 2FA
        // secret / recovery codes NAHI jate (encrypted ciphertext
        // bhi credential material hai). User sirf password aur
        // remember_token chhupata hai, 2FA fields nahi, is liye
        // yahan Arr::except karna parta hai.
        AuditLog::record('user.created', $user, null, Arr::except($user->toArray(), ['two_factor_secret', 'two_factor_recovery_codes']));

        return redirect()->route('users.index')
            ->with('success', 'Login account created: ' . $user->email . '.');
    }

    public function edit(User $user)
    {
        Gate::authorize('manage-employees');

        // Per-user rights (Haroon, 2026-12-06): the checklist
        // section on the edit page - super_admin only, and only
        // for employee / hr / it / department_manager targets.
        // Admin / super_admin targets get no section at all. The
        // view itself hides the section from non-super_admins;
        // the POST route enforces it again (403).
        $checklist = [];
        $grants = [];
        if (auth()->user()->isSuperAdmin()
            && in_array($user->effectiveRole(), UserPermission::ROLES, true)) {
            $checklist = UserPermission::checklistFor($user->effectiveRole());
            $grants = UserPermission::grantsFor((int) $user->id, $user->effectiveRole());
        }

        // Acting Head delegations + role templates (Haroon,
        // 2026-12-06, Phase 3): super_admin only, same target
        // roles as the checklist (admin / super_admin get neither).
        $delegations = collect();
        $templates = collect();
        $grantsExpiry = null;
        if (auth()->user()->isSuperAdmin()
            && in_array($user->effectiveRole(), UserPermission::ROLES, true)) {
            $delegations = Delegation::query()->with(['department', 'grantedBy'])
                ->where('user_id', $user->id)->orderByDesc('created_at')->get();
            $templates = RoleTemplate::orderBy('name')->get();
            $grantsExpiry = UserPermission::grantsExpiry((int) $user->id, $user->effectiveRole());
        }

        return view('users.edit', [
            'user' => $user,
            'employees' => Employee::orderBy('name')->get(),
            'checklist' => $checklist,
            'grants' => $grants,
            'grantsExpiry' => $grantsExpiry,
            'delegations' => $delegations,
            'templates' => $templates,
            'departments' => Department::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        Gate::authorize('manage-employees');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', new CaseInsensitiveUnique('users', 'email', (int) $user->id)],
            'employee_id' => 'nullable|exists:employees,id|unique:users,employee_id,' . $user->id,
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
            'new_password' => ['nullable', 'string', 'max:72', Password::min(12)->letters()->numbers(), 'confirmed'],
        ]);

        $newRole = $data['role'];
        $isEffectiveAdmin = in_array($user->effectiveRole(), ['admin', 'super_admin'], true);
        // Round 5 fix (same type family as live-test failure #1): strict
        // === on users.id vs auth()->id() - on PostgreSQL PDO returns ids
        // as strings while the session id stays int, so the self-check
        // could silently not fire. Compare as ints (also in destroy()).
        $isSelf = (int) $user->id === (int) auth()->id();

        // Round 3 (Team 1 P1): a plain admin must not touch an admin /
        // super_admin login at all. The old code only guarded the ROLE
        // field (via the edit view), so any admin could reset a
        // super_admin's PASSWORD, change their EMAIL or unlink their
        // employee record - full account takeover of the top account.
        // Only a super_admin may edit another admin/super_admin login.
        // (Editing your OWN login stays allowed - self-demotion is
        // blocked separately below.)
        if (! auth()->user()->isSuperAdmin() && ! $isSelf
            && in_array($user->effectiveRole(), ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['email' => 'Only a super_admin can edit an admin or super_admin login account.']);
        }

        // Only a super_admin may SET a role to admin/super_admin.
        // Department Manager (2026-12-03): 'department_manager' is
        // super_admin-only to assign, same as admin.
        if (in_array($newRole, ['admin', 'super_admin', 'department_manager'], true)
            && $newRole !== $user->role && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Two-step approval (2026-12-04, P1-2): same fail-closed rule
        // as store() - a Department Head must end up linked to an
        // employee who belongs to a department. Covers promoting a
        // login to department_manager without a link, and unlinking /
        // re-linking a manager to a department-less employee.
        if ($newRole === 'department_manager') {
            $linked = isset($data['employee_id']) ? Employee::find($data['employee_id']) : null;
            if (! $linked || $linked->department_id === null) {
                return back()->withInput()->withErrors(['employee_id' => 'A Department Head must be linked to an employee who belongs to a department - without a link and a department the account sees nothing and cannot approve.']);
            }
        }

        // M-1 fix (review 2026-12-07): the standalone-admin check
        // that store() has was missing here - a super_admin editing
        // a login could link an admin account to an employee (and
        // syncEmployeeRole would copy the admin role onto the
        // employee record, giving it a My Record). Same rule as
        // store(): admin / super_admin logins are standalone, NEVER
        // linked to an employee. The ONE exception is a login that
        // is ALREADY an admin/super_admin AND already linked to
        // this same employee (Haroon's own login, employee 7044)
        // - editing it keeps its link, any NEW link is refused.
        $alreadyLinkedAdmin = in_array($user->effectiveRole(), ['admin', 'super_admin'], true)
            && ! empty($data['employee_id'])
            && (int) ($user->employee_id ?? 0) === (int) $data['employee_id'];
        if (in_array($newRole, ['admin', 'super_admin'], true) && ! empty($data['employee_id']) && ! $alreadyLinkedAdmin) {
            return back()->withInput()->withErrors(['employee_id' => 'An admin or super_admin login is standalone - it cannot be linked to an employee. Leave "Link to Employee" empty.']);
        }

        // Fix (Review P1-09): a login whose power lives ONLY on the linked
        // employee record (users.role = 'employee', employee.role = 'admin')
        // could be silently demoted by a plain admin saving the form with
        // role 'employee' - syncEmployeeRole() then lowered the employee
        // record too, with no warning. Only a super_admin may lower an
        // admin role that is held on the employee record (the last-admin
        // guards below still apply on top).
        $employeeHeldRole = $user->employee?->role;
        if (! auth()->user()->isSuperAdmin()
            && in_array($employeeHeldRole, ['admin', 'super_admin'], true)
            && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'This login\'s admin role lives on the linked employee record - only a super_admin can lower it.']);
        }

        // Self-demotion hole: an admin must never demote their own login
        // - another admin must do it (prevents lockout games and a
        // single admin quietly stepping the system down to zero admins).
        if ($isSelf && $isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'You cannot change your own admin role - ask another admin to do it.']);
        }

        // Last-admin demote guard (matches EmployeeController@update):
        // never demote the last effective admin to a non-admin role.
        if ($isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)
            && $this->countEffectiveAdmins() <= 1) {
            return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed - make someone else an admin first.']);
        }

        // Round 3 (Team 4 P1): the last-admin guard above only checked
        // the last ADMIN - demoting the last super_admin down to plain
        // admin passed it, leaving ZERO super_admins and nobody able to
        // create or promote one. Demoting a super_admin to anything else
        // needs another super_admin to still exist.
        if ($user->effectiveRole() === 'super_admin' && $newRole !== 'super_admin'
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed - make someone else a super_admin first.']);
        }

        // Round 3 (Team 4 P1 - step-up auth): lowering an admin role, or
        // resetting a login's password, is a privileged act - the acting
        // admin must re-enter their OWN current password first. The edit
        // form carries a "Your current password" field for exactly this;
        // it is required only here, never for an ordinary name/email edit.
        $isDemotingAdmin = $isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true);
        if ($isDemotingAdmin || ! empty($data['new_password'])) {
            $request->validate(['current_password' => ['required', 'current_password']]);
        }

        // Password-reset target matrix (Haroon, 2026-12-06): this
        // edit form also resets a login's password (new_password
        // above) - a plain admin used to reset ANY login's password
        // from here, including hr / it / department_manager /
        // admin. That bypasses the reset matrix, so the same rule
        // applies: only a super_admin may reset a password for a
        // target whose role (now, or after this save) is anything
        // but plain employee. Your own password is unaffected -
        // changing it here is your own change (and the step-up
        // check above already ran for it).
        if (! empty($data['new_password']) && ! $isSelf && ! auth()->user()->isSuperAdmin()
            && ($user->effectiveRole() !== 'employee' || $newRole !== 'employee')) {
            return back()->withInput()->withErrors(['new_password' => 'Only a super_admin can reset the password of an hr, it, department_manager, admin or super_admin login.']);
        }

        // Master Report 10: the write below used to run with NO
        // transaction and NO lock - the last-admin / last-super_admin
        // guards above were check-then-act, so two concurrent updates
        // demoting the last two admins both read count 2, both passed
        // and left zero admins (the same hole destroy() already
        // closed). The save + role sync + demote + audit now land in
        // ONE transaction, and the two counts are re-checked inside
        // it behind a lock on the admin user/employee rows, exactly
        // like destroy(). The re-check runs FIRST, before any write.
        // Q6 fix (security audit, 2026-12-08): role ya password
        // badalne par sessions bhi marni hain - neeche transaction
        // ke andar dekho.
        $passwordChanged = ! empty($data['new_password']);

        return DB::transaction(function () use ($request, $user, $data, $newRole, $isEffectiveAdmin, $passwordChanged) {
            User::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();
            Employee::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();

            if ($isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)
                && $this->countEffectiveAdmins() <= 1) {
                return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed - make someone else an admin first.']);
            }
            if ($user->effectiveRole() === 'super_admin' && $newRole !== 'super_admin'
                && $this->countEffectiveSuperAdmins() <= 1) {
                return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed - make someone else a super_admin first.']);
            }

            $oldEmployeeId = $user->employee_id;
            $old = $user->toArray();
            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->employee_id = $data['employee_id'] ?? null;
            $user->role = $newRole;
            if (! empty($data['new_password'])) {
                $user->password = Hash::make($data['new_password']);
            }
            $user->save();

        $this->syncEmployeeRole($user);

        // Role change (Haroon, 2026-12-06, Phase 3 - same stale-grant
        // hole setGrants() closes for template applies): extra-rights
        // rows from the OLD role's checklist must not survive a role
        // change on the edit form either - isGranted() has no role
        // check, so a stale row would keep granting a right the new
        // role cannot have.
        if (($old['role'] ?? null) !== $newRole) {
            UserPermission::clearStaleGrants((int) $user->id, $newRole);
        }

        // Q6 fix (security audit, 2026-12-08): role badla ya is
        // form se password reset hua to user ki SAARE sessions
        // khatam karo - purana role ya purana password ab kisi
        // session mein zinda na rahe. Apni khud ki record edit
        // karne par bhi yahi hota hai (khud logout), is liye
        // apna password Profile wale form se badlo, is form se
        // NAHI - wahan current session bachta hai.
        // Integration (2026-12-15): role/password/email/relink - koi bhi
        // identity change ho to purani sessions driver-independent tareeqe
        // se maro, warna chori shuda session nayi pehchan ke saath zinda
        // rehti hai. Naam-only edit par sessions nahi marti.
        $identityChanged = ($old['email'] ?? null) !== $data['email']
            || (int) ($oldEmployeeId ?? 0) !== (int) ($data['employee_id'] ?? 0);
        if (($old['role'] ?? null) !== $newRole || $passwordChanged || $identityChanged) {
            $user->invalidateAllSessions();
        }

        // Role Testing Round 8 Issue #1: re-linking a login (including a
        // first link from null) must also copy the new employee's photo
        // onto the login, so users.photo_path does not diverge from
        // employees.photo_path. Only on a link change - an unchanged
        // link keeps whatever photo the login already has.
        if ($user->employee_id && (int) ($oldEmployeeId ?? 0) !== (int) $user->employee_id) {
            $this->syncEmployeePhoto($user);
        }

        // Round 3 (Technical P1): re-linking a login leaves the OLD
        // employee record with its admin/hr/it role - a future login
        // linked to that record would inherit it. Demote the old record
        // to plain employee once the link has moved. Master Report 7
        // (Team 1 P1-2): 'department_manager' was missing from the
        // list - a future login linked to that old record inherited
        // department-manager scope with no admin action. Demote ANY
        // non-'employee' role now, exactly like destroy() does.
        if ($oldEmployeeId && (int) $oldEmployeeId !== (int) ($user->employee_id ?? 0)) {
            $oldEmployee = Employee::find($oldEmployeeId);
            if ($oldEmployee && $oldEmployee->role !== 'employee') {
                $oldEmployee->role = 'employee';
                $oldEmployee->save();
            }
        }

        // Q5 fix (security audit, 2026-12-08): audit log mein 2FA
        // secret / recovery codes NAHI jate - old aur new dono taraf
        // se nikaalo (ciphertext bhi credential material hai).
        AuditLog::record('user.updated', $user, Arr::except($old, ['two_factor_secret', 'two_factor_recovery_codes']), Arr::except($user->fresh()->toArray(), ['two_factor_secret', 'two_factor_recovery_codes']));

        // Audit Trail report (Haroon, 2026-12-04): a role change is a
        // privilege change - it gets its OWN findable entry (old role →
        // new role) instead of hiding inside the generic user.updated
        // row, so an auditor can filter action = user.role_changed.
        if (($old['role'] ?? null) !== $newRole) {
            AuditLog::record('user.role_changed', $user, ['role' => $old['role'] ?? null, 'email' => $user->email], ['role' => $newRole, 'email' => $user->email]);
        }

        return redirect()->route('users.index')
            ->with('success', 'Login account updated: ' . $user->email . '.');
        });
    }

    /**
     * Per-user rights checklist (Haroon, 2026-12-06): save the
     * extra-rights ticks for ONE user. Super_admin only - a plain
     * admin or IT user POSTing here gets a 403 (the gate runs
     * before anything else). Only keys in the target's checklist
     * are written (UserPermission::setGrants ignores the rest), so
     * a tampered POST cannot invent a grant. Admin / super_admin
     * targets have no checklist - saving one for them is refused.
     */
    public function updatePermissions(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-user-permissions');

        $role = $user->effectiveRole();
        if (! in_array($role, UserPermission::ROLES, true)) {
            return back()->withErrors(['permissions' => 'Admin and super_admin logins have no per-user checklist - their rights come from their role.']);
        }

        $definitions = UserPermission::checklistFor($role);
        $grants = [];
        foreach (array_keys($definitions) as $permission) {
            $grants[$permission] = $request->boolean('permissions.'.$permission);
        }

        // Time-bound grants (Haroon, 2026-12-06, Phase 3): an
        // optional expiry date applies to every grant ticked in
        // this save. No date = never expires (old behaviour).
        $data = $request->validate([
            'expires_at' => 'nullable|date|after_or_equal:today',
        ]);

        $old = UserPermission::grantsFor((int) $user->id, $role);
        UserPermission::setGrants((int) $user->id, $role, $grants, $data['expires_at'] ?? null);
        $new = UserPermission::grantsFor((int) $user->id, $role);

        AuditLog::record('user_permissions.updated', $user, ['email' => $user->email, 'permissions' => $old], ['email' => $user->email, 'permissions' => $new, 'expires_at' => $data['expires_at'] ?? null]);

        return back()->with('success', 'Extra rights saved for '.$user->email.' - they apply to this person only.');
    }

    /**
     * Password reset form (Haroon, 2026-12-06): a dedicated page
     * so an IT user with the grant can reset a password too - IT
     * cannot open the Users list or the user edit page
     * (manage-employees is admin-only), so the edit form alone
     * would leave the grant unusable. The gate (with the target)
     * decides who may open it; the button on the Users list only
     * ever links here when the gate passes for that target.
     */
    public function resetPasswordForm(User $user): View
    {
        Gate::authorize('reset-user-passwords', $user);

        return view('users.reset-password', ['user' => $user]);
    }

    /**
     * Password reset action (Haroon, 2026-12-06). The gate enforces
     * the target matrix (IT / plain admin -> employee targets only;
     * super_admin -> any target; own password -> never here) - the
     * form is never the authority. Same rule as everywhere else:
     * minimum 12 characters, letters + numbers, confirmed. The new
     * password is NEVER written to the audit log (only who reset
     * whose password, and when). After a reset the actor is told
     * once that the password changed - the new password is never
     * shown back. First-change (Haroon, 2026-12-06): a reset sets
     * must_change_password, so the target MUST set their own password
     * on next login before they can go anywhere (same as an
     * admin-created account - the resetter's password is temporary).
     */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('reset-user-passwords', $user);

        $data = $request->validate([
            // Security audit Q3 (2026-12-09): max 72, bcrypt ki
            // limit hai. 72 se lamba password hash nahi hota.
            'password' => ['required', 'string', 'max:72', Password::min(12)->letters()->numbers(), 'confirmed'],
        ]);

        $user->password = Hash::make($data['password']);
        // Must-change-password (Haroon, 2026-12-06): the reset
        // password is temporary - the user sets their own on next
        // login. Same flag as admin-created accounts.
        $user->must_change_password = true;
        $user->save();

        // Q6 fix (security audit, 2026-12-08): admin reset ke baad
        // target ki SAARE sessions khatam karo - chori shuda session
        // password reset ke baad bhi zinda na rahe. Target har jagah
        // logout hota hai, yahi intended effect hai.
        $user->invalidateAllSessions();

        AuditLog::record('user.password_reset', $user, ['email' => $user->email, 'reset_by' => $request->user()->email], ['email' => $user->email, 'reset_by' => $request->user()->email]);

        $message = 'Password changed for '.$user->email.'. Tell them the new password directly - it is not shown here. They must set their own password on next login before they can use the system.';

        // Admins go back to the list; an IT user cannot open the
        // list (admin-only), so they stay on the form with the
        // confirmation.
        if ($request->user()->can('manage-employees')) {
            return redirect()->route('users.index')->with('success', $message);
        }

        return back()->with('success', $message);
    }

    public function destroy(User $user)
    {
        Gate::authorize('manage-employees');

        if ((int) $user->id === (int) auth()->id()) {
            return back()->withErrors(['user' => 'You cannot delete your own login.']);
        }

        // Team 3 roles testing (2026-12-12): update() wala rule yahan
        // ghayab tha - plain admin admin/super_admin login ko edit to
        // nahi kar sakta tha, lekin DELETE kar sakta tha, hatta ke
        // Haroon ke linked super_admin login ko bhi. Delete edit se
        // zyada khatarnak hai, is liye wahi rule: admin/super_admin
        // login sirf super_admin delete kar sakta hai. Aam employee /
        // hr / it / department_manager login admin pehle ki tarah
        // delete kar sakta hai - yeh guard sirf privileged target par
        // hai, roz ke kaam par nahi.
        if (! auth()->user()->isSuperAdmin()
            && in_array($user->effectiveRole(), ['admin', 'super_admin'], true)) {
            return back()->withErrors(['user' => 'Only a super_admin can delete an admin or super_admin login account.']);
        }

        if (in_array($user->effectiveRole(), ['admin', 'super_admin'], true)
            && $this->countEffectiveAdmins() <= 1) {
            return back()->withErrors(['user' => 'The last admin cannot be deleted - make someone else an admin first.']);
        }

        // Fix (Review P1-03, remainder): the guard above only protected the
        // last ADMIN - a plain admin could still delete the ONLY super_admin
        // while another plain admin remained, leaving the system with no
        // super_admin at all (and nobody able to create one). Deleting the
        // last super_admin is refused on its own count, like EmployeeController.
        if ($user->effectiveRole() === 'super_admin' && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withErrors(['user' => 'The last super_admin cannot be deleted - make someone else a super_admin first.']);
        }

        // Master Report 7 (Team 1 P1-4 / Team 4 P2-2): the guards
        // above are check-then-act with NO transaction and NO lock -
        // two concurrent deletes of the last two admins could both
        // read count 2, both pass, and leave zero admins (and a
        // demoted login if the delete then failed). The demote +
        // delete + audit now land in ONE transaction, with the
        // last-admin / last-super_admin counts re-checked inside it
        // behind a lock on the admin user rows - mirroring the
        // EmployeeController::destroy() pattern (which re-checks
        // inside the transaction) plus locks.
        $old = $user->toArray();

        return DB::transaction(function () use ($user, $old) {
            // Lock the admin/super_admin login + employee rows before
            // counting, so a concurrent delete that landed first is
            // visible to the re-checks below (the counts themselves
            // re-read the same rows the pre-checks above read).
            User::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();
            Employee::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();

            if (in_array($user->effectiveRole(), ['admin', 'super_admin'], true) && $this->countEffectiveAdmins() <= 1) {
                return back()->withErrors(['user' => 'The last admin cannot be deleted - make someone else an admin first.']);
            }

            if ($user->effectiveRole() === 'super_admin' && $this->countEffectiveSuperAdmins() <= 1) {
                return back()->withErrors(['user' => 'The last super_admin cannot be deleted - make someone else a super_admin first.']);
            }

            // Round 3 (Technical P1): deleting the login must not leave the
            // linked employee record with a privileged role - a future login
            // linked to that record would inherit the rights from the
            // orphaned role. Demote the record to plain employee first.
            // (The last-admin guards above already refuse when this person
            // is the last effective admin.)
            // Round 5 fix (Team 4 F-8): the old code demoted only
            // admin/super_admin - an hr/it role survived the deletion, so a
            // new login linked to the same record inherited HR (global leave
            // approval, reports) or IT (devices, backups). Demote ANY
            // non-'employee' role, matching EmployeeController::
            // demoteLinkedUser().
            $linkedEmployee = $user->employee;
            if ($linkedEmployee && $linkedEmployee->role !== 'employee') {
                $linkedEmployee->role = 'employee';
                $linkedEmployee->save();
            }

            // Team 7 adversarial (2026-12-15): login delete ho to
            // us ki sessions bhi saath maren - orphan session row
            // peeche na rahe (id dobara istemal ho to woh session
            // naye login ki ban sakti hai, khaas kar SQLite par).
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();

            // Q5 fix (security audit, 2026-12-08): delete ke audit
            // mein bhi 2FA secret / recovery codes NAHI jate -
            // update wala hi reason.
            AuditLog::record('user.deleted', $user, Arr::except($old, ['two_factor_secret', 'two_factor_recovery_codes']), null);

            return redirect()->route('users.index')
                ->with('success', 'Login account deleted: ' . $old['email'] . '.');
        });
    }

    /**
     * Count DISTINCT effective admin/super_admin holders - same union
     * logic as EmployeeController::countEffectiveAdmins(): an Employee
     * whose Employee.role is admin/super_admin, or a login whose
     * users.role is admin/super_admin (linked or unlinked).
     */
    protected function countEffectiveAdmins(): int
    {
        $employeeIds = Employee::whereIn('role', ['admin', 'super_admin'])->pluck('id');
        $userEmployeeIds = User::whereIn('role', ['admin', 'super_admin'])->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedAdminUsers = User::whereIn('role', ['admin', 'super_admin'])->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedAdminUsers;
    }

    /**
     * Count DISTINCT effective super_admin holders - same union logic as
     * EmployeeController::countEffectiveSuperAdmins().
     */
    protected function countEffectiveSuperAdmins(): int
    {
        $employeeIds = Employee::where('role', 'super_admin')->pluck('id');
        $userEmployeeIds = User::where('role', 'super_admin')->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedSuperAdminUsers = User::where('role', 'super_admin')->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedSuperAdminUsers;
    }

    /**
     * Keep the linked employee record's role in step with the login
     * role (mirror of EmployeeController::syncLinkedUserRole, reversed).
     * effectiveRole() takes the higher of the two, so a drift would let
     * a demoted login keep admin rights via its employee record.
     */
    protected function syncEmployeeRole(User $user): void
    {
        $employee = $user->employee;
        if ($employee && $employee->role !== $user->role) {
            $employee->role = $user->role;
            $employee->save();
        }
    }

    /**
     * Role Testing Round 8 Issue #1: copy the linked employee's
     * existing photo_path onto the login, so the two columns do not
     * diverge until the next photo change. Safer variant chosen:
     * copy ONLY when the employee has a photo AND the user has none -
     * never overwrite a photo the login already has (e.g. one uploaded
     * via the profile page, or kept from a previous link). A brand-new
     * login always has photo_path null, so store() always copies when
     * the linked employee has a photo. Uses Employee::find() (fresh
     * load) rather than $user->employee, which may still hold the
     * pre-save cached relation after a re-link. photoUrl() fallback
     * behaviour is unchanged.
     */
    protected function syncEmployeePhoto(User $user): void
    {
        if (! empty($user->photo_path) || ! $user->employee_id) {
            return;
        }

        $employee = Employee::find($user->employee_id);
        if ($employee && ! empty($employee->photo_path)) {
            $user->photo_path = $employee->photo_path;
            $user->save();
        }
    }
}
