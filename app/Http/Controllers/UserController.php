<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * Login / user management UI (Admin fix, role testing 2026-12-03).
 * Admins only (manage-employees gate): list logins, create a login and
 * link it to an Employee, set its role, reset its password.
 *
 * Role safety mirrors EmployeeController:
 * - 'role' is NOT mass-assignable (User::$fillable) — it is set only by
 *   explicit assignment here.
 * - Only a super_admin may SET admin/super_admin.
 * - The last effective admin can never be demoted or deleted, and an
 *   admin can never demote their own login (another admin must do it).
 * - A user's effective role is the higher of users.role and the linked
 *   Employee.role, so changing a login role also syncs the linked
 *   employee record (and vice versa in EmployeeController) — the two
 *   must not drift apart.
 */
class UserController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage-employees');

        $search = $request->input('search');

        $users = User::with('employee')
            ->when($search, function ($query) use ($search) {
                $query->where('name', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%');
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    public function create()
    {
        Gate::authorize('manage-employees');

        // Fix (Role Test Admin, D1): EmployeeController redirects here
        // after creating an employee — pre-select that employee so the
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
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'string', Password::min(12)->letters()->numbers(), 'confirmed'],
            'employee_id' => 'nullable|exists:employees,id|unique:users,employee_id',
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
        ]);

        // Department Manager (2026-12-03): ONLY super_admin may assign
        // 'department_manager' — same rule as admin.
        if (in_array($data['role'], ['admin', 'super_admin', 'department_manager'], true) && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Two-step approval (2026-12-04, P1-2): a Department Head
        // WITHOUT a linked employee (or linked to an employee with no
        // department) sees nothing and decides nothing — fail closed
        // at creation, not at first login. Refuse, with a clear
        // message, instead of saving a broken manager account.
        if ($data['role'] === 'department_manager') {
            $linked = isset($data['employee_id']) ? Employee::find($data['employee_id']) : null;
            if (! $linked || $linked->department_id === null) {
                return back()->withInput()->withErrors(['employee_id' => 'A Department Head must be linked to an employee who belongs to a department — without a link and a department the account sees nothing and cannot approve.']);
            }
        }

        $user = new User();
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->password = Hash::make($data['password']);
        $user->employee_id = $data['employee_id'] ?? null;
        $user->role = $data['role'];
        // Must-change-password (audit Q3, 2026-12-05): Admin ne
        // password diya hai, is liye user ko pehli login par apna
        // password badalna LAZMI hai — tab tak dashboard nahi khulay ga.
        $user->must_change_password = true;
        $user->save();

        $this->syncEmployeeRole($user);
        $this->syncEmployeePhoto($user);

        AuditLog::record('user.created', $user, null, $user->toArray());

        return redirect()->route('users.index')
            ->with('success', 'Login account created: ' . $user->email . '.');
    }

    public function edit(User $user)
    {
        Gate::authorize('manage-employees');

        return view('users.edit', [
            'user' => $user,
            'employees' => Employee::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        Gate::authorize('manage-employees');

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'employee_id' => 'nullable|exists:employees,id|unique:users,employee_id,' . $user->id,
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
            'new_password' => ['nullable', 'string', Password::min(12)->letters()->numbers(), 'confirmed'],
        ]);

        $newRole = $data['role'];
        $isEffectiveAdmin = in_array($user->effectiveRole(), ['admin', 'super_admin'], true);
        // Round 5 fix (same type family as live-test failure #1): strict
        // === on users.id vs auth()->id() — on PostgreSQL PDO returns ids
        // as strings while the session id stays int, so the self-check
        // could silently not fire. Compare as ints (also in destroy()).
        $isSelf = (int) $user->id === (int) auth()->id();

        // Round 3 (Team 1 P1): a plain admin must not touch an admin /
        // super_admin login at all. The old code only guarded the ROLE
        // field (via the edit view), so any admin could reset a
        // super_admin's PASSWORD, change their EMAIL or unlink their
        // employee record — full account takeover of the top account.
        // Only a super_admin may edit another admin/super_admin login.
        // (Editing your OWN login stays allowed — self-demotion is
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
        // as store() — a Department Head must end up linked to an
        // employee who belongs to a department. Covers promoting a
        // login to department_manager without a link, and unlinking /
        // re-linking a manager to a department-less employee.
        if ($newRole === 'department_manager') {
            $linked = isset($data['employee_id']) ? Employee::find($data['employee_id']) : null;
            if (! $linked || $linked->department_id === null) {
                return back()->withInput()->withErrors(['employee_id' => 'A Department Head must be linked to an employee who belongs to a department — without a link and a department the account sees nothing and cannot approve.']);
            }
        }

        // Fix (Review P1-09): a login whose power lives ONLY on the linked
        // employee record (users.role = 'employee', employee.role = 'admin')
        // could be silently demoted by a plain admin saving the form with
        // role 'employee' — syncEmployeeRole() then lowered the employee
        // record too, with no warning. Only a super_admin may lower an
        // admin role that is held on the employee record (the last-admin
        // guards below still apply on top).
        $employeeHeldRole = $user->employee?->role;
        if (! auth()->user()->isSuperAdmin()
            && in_array($employeeHeldRole, ['admin', 'super_admin'], true)
            && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'This login\'s admin role lives on the linked employee record — only a super_admin can lower it.']);
        }

        // Self-demotion hole: an admin must never demote their own login
        // — another admin must do it (prevents lockout games and a
        // single admin quietly stepping the system down to zero admins).
        if ($isSelf && $isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'You cannot change your own admin role — ask another admin to do it.']);
        }

        // Last-admin demote guard (matches EmployeeController@update):
        // never demote the last effective admin to a non-admin role.
        if ($isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)
            && $this->countEffectiveAdmins() <= 1) {
            return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed — make someone else an admin first.']);
        }

        // Round 3 (Team 4 P1): the last-admin guard above only checked
        // the last ADMIN — demoting the last super_admin down to plain
        // admin passed it, leaving ZERO super_admins and nobody able to
        // create or promote one. Demoting a super_admin to anything else
        // needs another super_admin to still exist.
        if ($user->effectiveRole() === 'super_admin' && $newRole !== 'super_admin'
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed — make someone else a super_admin first.']);
        }

        // Round 3 (Team 4 P1 — step-up auth): lowering an admin role, or
        // resetting a login's password, is a privileged act — the acting
        // admin must re-enter their OWN current password first. The edit
        // form carries a "Your current password" field for exactly this;
        // it is required only here, never for an ordinary name/email edit.
        $isDemotingAdmin = $isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true);
        if ($isDemotingAdmin || ! empty($data['new_password'])) {
            $request->validate(['current_password' => ['required', 'current_password']]);
        }

        // Master Report 10: the write below used to run with NO
        // transaction and NO lock — the last-admin / last-super_admin
        // guards above were check-then-act, so two concurrent updates
        // demoting the last two admins both read count 2, both passed
        // and left zero admins (the same hole destroy() already
        // closed). The save + role sync + demote + audit now land in
        // ONE transaction, and the two counts are re-checked inside
        // it behind a lock on the admin user/employee rows, exactly
        // like destroy(). The re-check runs FIRST, before any write.
        return DB::transaction(function () use ($request, $user, $data, $newRole, $isEffectiveAdmin) {
            User::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();
            Employee::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();

            if ($isEffectiveAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)
                && $this->countEffectiveAdmins() <= 1) {
                return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed — make someone else an admin first.']);
            }
            if ($user->effectiveRole() === 'super_admin' && $newRole !== 'super_admin'
                && $this->countEffectiveSuperAdmins() <= 1) {
                return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed — make someone else a super_admin first.']);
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

        // Role Testing Round 8 Issue #1: re-linking a login (including a
        // first link from null) must also copy the new employee's photo
        // onto the login, so users.photo_path does not diverge from
        // employees.photo_path. Only on a link change — an unchanged
        // link keeps whatever photo the login already has.
        if ($user->employee_id && (int) ($oldEmployeeId ?? 0) !== (int) $user->employee_id) {
            $this->syncEmployeePhoto($user);
        }

        // Round 3 (Technical P1): re-linking a login leaves the OLD
        // employee record with its admin/hr/it role — a future login
        // linked to that record would inherit it. Demote the old record
        // to plain employee once the link has moved. Master Report 7
        // (Team 1 P1-2): 'department_manager' was missing from the
        // list — a future login linked to that old record inherited
        // department-manager scope with no admin action. Demote ANY
        // non-'employee' role now, exactly like destroy() does.
        if ($oldEmployeeId && (int) $oldEmployeeId !== (int) ($user->employee_id ?? 0)) {
            $oldEmployee = Employee::find($oldEmployeeId);
            if ($oldEmployee && $oldEmployee->role !== 'employee') {
                $oldEmployee->role = 'employee';
                $oldEmployee->save();
            }
        }

        AuditLog::record('user.updated', $user, $old, $user->fresh()->toArray());

        // Audit Trail report (Haroon, 2026-12-04): a role change is a
        // privilege change — it gets its OWN findable entry (old role →
        // new role) instead of hiding inside the generic user.updated
        // row, so an auditor can filter action = user.role_changed.
        if (($old['role'] ?? null) !== $newRole) {
            AuditLog::record('user.role_changed', $user, ['role' => $old['role'] ?? null, 'email' => $user->email], ['role' => $newRole, 'email' => $user->email]);
        }

        return redirect()->route('users.index')
            ->with('success', 'Login account updated: ' . $user->email . '.');
        });
    }

    public function destroy(User $user)
    {
        Gate::authorize('manage-employees');

        if ((int) $user->id === (int) auth()->id()) {
            return back()->withErrors(['user' => 'You cannot delete your own login.']);
        }

        if (in_array($user->effectiveRole(), ['admin', 'super_admin'], true)
            && $this->countEffectiveAdmins() <= 1) {
            return back()->withErrors(['user' => 'The last admin cannot be deleted — make someone else an admin first.']);
        }

        // Fix (Review P1-03, remainder): the guard above only protected the
        // last ADMIN — a plain admin could still delete the ONLY super_admin
        // while another plain admin remained, leaving the system with no
        // super_admin at all (and nobody able to create one). Deleting the
        // last super_admin is refused on its own count, like EmployeeController.
        if ($user->effectiveRole() === 'super_admin' && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withErrors(['user' => 'The last super_admin cannot be deleted — make someone else a super_admin first.']);
        }

        // Master Report 7 (Team 1 P1-4 / Team 4 P2-2): the guards
        // above are check-then-act with NO transaction and NO lock —
        // two concurrent deletes of the last two admins could both
        // read count 2, both pass, and leave zero admins (and a
        // demoted login if the delete then failed). The demote +
        // delete + audit now land in ONE transaction, with the
        // last-admin / last-super_admin counts re-checked inside it
        // behind a lock on the admin user rows — mirroring the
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
                return back()->withErrors(['user' => 'The last admin cannot be deleted — make someone else an admin first.']);
            }

            if ($user->effectiveRole() === 'super_admin' && $this->countEffectiveSuperAdmins() <= 1) {
                return back()->withErrors(['user' => 'The last super_admin cannot be deleted — make someone else a super_admin first.']);
            }

            // Round 3 (Technical P1): deleting the login must not leave the
            // linked employee record with a privileged role — a future login
            // linked to that record would inherit the rights from the
            // orphaned role. Demote the record to plain employee first.
            // (The last-admin guards above already refuse when this person
            // is the last effective admin.)
            // Round 5 fix (Team 4 F-8): the old code demoted only
            // admin/super_admin — an hr/it role survived the deletion, so a
            // new login linked to the same record inherited HR (global leave
            // approval, reports) or IT (devices, backups). Demote ANY
            // non-'employee' role, matching EmployeeController::
            // demoteLinkedUser().
            $linkedEmployee = $user->employee;
            if ($linkedEmployee && $linkedEmployee->role !== 'employee') {
                $linkedEmployee->role = 'employee';
                $linkedEmployee->save();
            }

            $user->delete();

            AuditLog::record('user.deleted', $user, $old, null);

            return redirect()->route('users.index')
                ->with('success', 'Login account deleted: ' . $old['email'] . '.');
        });
    }

    /**
     * Count DISTINCT effective admin/super_admin holders — same union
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
     * Count DISTINCT effective super_admin holders — same union logic as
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
     * copy ONLY when the employee has a photo AND the user has none —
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
