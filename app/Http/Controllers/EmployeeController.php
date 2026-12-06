<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\OvertimeApproval;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use App\Services\DayHours;
use App\Services\WorkSchedule;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        // Department Manager (2026-12-03): views employees, but ONLY
        // their own department — search included (the scope applies
        // before the search filter, so another department's employee
        // can never match). Admins see all departments.
        Gate::authorize('view-department-employees');

        $search = $request->input('search');
        $user = auth()->user();
        $managedDepartmentId = $user->isDepartmentManager() ? $user->managedDepartmentId() : null;

        // Round 6 P1 N+1: photoUrl() falls back to the linked login's
        // photo, so 'user' must be eager-loaded with the list.
        $employees = Employee::with(['department', 'shift', 'user'])
            ->when($managedDepartmentId !== null, fn ($query) => $query->where('department_id', $managedDepartmentId))
            ->when($user->isDepartmentManager() && $managedDepartmentId === null, fn ($query) => $query->whereRaw('1 = 0'))
            // Search is GROUPED: the old bare orWhere() escaped the
            // department scope above — (dept AND name) OR employee_id
            // leaked another department's employee matching employee_id.
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', '%' . $search . '%')
                        ->orWhere('employee_id', 'like', '%' . $search . '%');
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('employees.index', [
            'employees' => $employees,
            'search' => $search,
        ]);
    }

    public function create()
    {
        Gate::authorize('manage-employees');

        return view('employees.create', [
            'departments' => Department::orderBy('name')->get(),
            'shifts' => Shift::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-employees');

        $data = $request->validate([
            'employee_id' => 'required|string|max:50|unique:employees,employee_id',
            'name' => 'required|string|max:255',
            'designation' => 'nullable|string|max:255',
            // ALMS Information card (Haroon, 2026-12-04): admin-only
            // fields — the form only shows them to manage-employees.
            'specialization' => 'nullable|string|max:255',
            'date_of_birth' => 'nullable|date|before:today',
            'category' => 'nullable|in:Faculty,Staff',
            'email' => 'nullable|email|max:255|unique:employees,email',
            'department_id' => 'nullable|exists:departments,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'campus' => 'nullable|string|max:255',
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
            'is_active' => 'nullable|boolean',
            // Joining date drives pro-rata entitlement (LeaveBalance).
            'joining_date' => 'nullable|date|before_or_equal:today',
            // Schedule (2026-12-05): employee ka weekly off-days
            // override (ISO 1-7). NULL = shift ke off days.
            'off_days' => 'nullable|array',
            'off_days.*' => 'integer|between:1,7',
            // Schedule form teen states bhejta hai (default/custom/
            // none) — off_days_mode form-only hai, save nahi hota.
            'off_days_mode' => 'nullable|in:default,custom,none',
            // Per-employee auto check-out (Haroon, 2026-12-06):
            // NULL = shift ke peeche chalo (ON jaisa), false =
            // kabhi auto check-out nahi.
            'auto_checkout_enabled' => 'nullable|boolean',
            // My Record check (2026-12-04): the create form HAS a photo
            // input, but store() never validated or saved it — the upload
            // was silently lost. Plain picture only, never a fingerprint.
            'photo' => ProfilePhotoService::rules(),
        ]);

        // Schedule (2026-12-05): mode ko off_days mein badlo —
        // default = NULL, none = [] (7 din kaam), custom = chune
        // hue din. Mode khud save nahi hota.
        $data['off_days'] = static::normaliseOffDaysInput($request);
        unset($data['off_days_mode']);

        // Per-employee auto check-out (Haroon, 2026-12-06):
        // checkbox unchecked ho to field hidden 0 ke saath aata
        // hai — boolean() se false likho; checked ho to true.
        // (NULL sirf purani rows ke liye hai, form se kabhi NULL
        // nahi aata.)
        $data['auto_checkout_enabled'] = $request->boolean('auto_checkout_enabled');

        // Only a super_admin may create another admin/super_admin
        // (Panel Round 2, P4 #3) — otherwise any admin could promote
        // themselves or others with no check above them.
        // Department Manager (2026-12-03): ONLY super_admin may
        // assign 'department_manager' — same rule as admin.
        if (in_array($data['role'], ['admin', 'super_admin', 'department_manager'], true) && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Two-step approval (2026-12-04, P1-2): a Department Head
        // WITHOUT a department sees nothing and decides nothing — fail
        // closed at creation, not at first login. Refuse, with a clear
        // message, instead of saving a broken manager record.
        if ($data['role'] === 'department_manager' && empty($data['department_id'])) {
            return back()->withInput()->withErrors(['department_id' => 'A Department Head must belong to a department — without one the manager sees nothing and cannot approve.']);
        }

        $data['campus'] = $data['campus'] ?? 'CFD Campus';
        $data['is_active'] = $request->boolean('is_active');

        // Round 6: Employee::$fillable no longer contains 'role', so
        // create($data) would silently drop it — assign explicitly,
        // after the super_admin-only guard above has approved it.
        // Round 6 P2: the whole create (record + role + photo + role
        // sync + audit) lands in ONE transaction — a failure mid-way
        // used to leave partial state. (The photo FILE itself cannot
        // roll back with the DB; a failed transaction may leave an
        // orphan file, which is harmless — it is never referenced.)
        $role = $data['role'];
        unset($data['role']);
        $employee = DB::transaction(function () use ($data, $role, $request) {
            $employee = Employee::create($data);
            $employee->role = $role;
            $employee->save();

            // My Record check (2026-12-04): save the uploaded photo now
            // that the employee id exists (the file name carries it).
            if ($request->hasFile('photo')) {
                $employee->photo_path = ProfilePhotoService::store($request->file('photo'), 'employee', (int) $employee->id);
                $employee->save();
                // Round 6 P1: sync the photo to the linked login, so
                // users.photo_path and employees.photo_path never drift.
                $this->syncPhotoToUser($employee);
            }

            $this->syncLinkedUserRole($employee);

            AuditLog::record('employee.created', $employee, null, $employee->toArray());

            return $employee;
        });

        // Fix (Role Test Admin): creating an employee created NO login, and
        // nothing prompted the admin to make one — the new employee could
        // never log in. After creating the employee, go straight to Add
        // Login with this employee pre-selected, so the login is created
        // as the next step instead of being forgotten.
        return redirect()->route('users.create', ['employee_id' => $employee->id])
            ->with('success', 'Employee added — now create their login account below (already linked to ' . $employee->name . ').');
    }

    /**
     * My Record (Haroon, 2026-12-04 — URGENT fix): the logged-in
     * user's OWN record via the dedicated /my-record route. Resolves
     * the linked employee through the users.employee_id relation, so
     * a login with no link (or a link to a deleted record) gets a
     * clear dashboard message instead of a vanished nav link or a
     * bare 404. Delegates to show() so the page is identical.
     * Role Testing Round 8 (F-EMP-1): resolution goes through
     * actorEmployee() — linked id, else the employee record whose
     * email matches the login's email (same fallback as
     * LeaveController::actorEmployeeId(), Master Report 7
     * Technical P1-1). An unlinked owner now sees their own record
     * instead of the "ask an admin to link it first" redirect.
     */
    public function myRecord(Request $request)
    {
        $employee = $this->actorEmployee();

        if (! $employee) {
            return redirect()->route('dashboard')
                ->with('error', 'Your account is not linked to any employee record yet — ask an admin to link it first.');
        }

        return $this->show($request, $employee);
    }

    /**
     * Who is acting, resolved the same way as
     * LeaveController::actorEmployeeId() (Master Report 7,
     * Technical P1-1 — Role Testing Round 8, F-EMP-1): the linked
     * users.employee_id first (fresh DB read, not the hydrated
     * model), else the employee record whose email matches the
     * login's email. Employees.email is unique, so the match is
     * unambiguous, and the fallback only ever ADDS ownership for
     * the login's own record. A login with neither a link nor a
     * matching record gets 0 and owns nothing (fail closed).
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        // Full-function audit 2026-12-05: email fallback is
        // case-insensitive (LOWER(TRIM())) — isLeaveOwner() already
        // compares this way; a login whose email case differs from
        // the employee email resolved as owner in destroy() but as
        // nobody here (show/edit/approve/scope), a 403 for the owner.
        return $email
            ? (int) (Employee::whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->value('id') ?? 0)
            : 0;
    }

    protected function actorEmployee(): ?Employee
    {
        $user = auth()->user();
        $linked = $user?->employee;
        if ($linked) {
            return $linked;
        }

        $actorEmployeeId = $this->actorEmployeeId();

        return $actorEmployeeId > 0 ? Employee::find($actorEmployeeId) : null;
    }

    public function show(Request $request, Employee $employee)
    {
        $this->authorizeEmployeeAccess($employee);

        // Role Testing Round 8 (F-EMP-1): ownership via
        // actorEmployeeId() — the resolved id, including the email
        // fallback for an unlinked login — so an unlinked owner
        // reaching show() through myRecord() still gets their own
        // summary (myToday / balances / week) instead of a bare
        // read-only record.
        $isOwner = $this->actorEmployeeId() === (int) $employee->id;

        // Round 6 P1 (Expert decision): show() ALWAYS renders the
        // read-only ALMS-style record — for every role, including
        // Admin/HR/IT/Department Manager viewing their OWN record.
        // The old code redirected anyone who could edit straight to
        // the edit form, so those four roles NEVER saw their own
        // Weekly Report, Leave Balances, My Today/Month, punches or
        // corrections. Editing stays available only via the explicit
        // Edit button on this page (canEdit), which still goes through
        // authorizeEmployeeEdit() — the form is never the landing page.

        // ALMS weekly report (Haroon, 2026-12-04): ?week=0 is this
        // week, -1 last week, and so on (past weeks only, max 12 back).
        $weekOffset = (int) $request->query('week', 0);
        $weekOffset = max(-12, min(0, $weekOffset));

        $record = $isOwner ? $this->myRecordSummary($employee, $weekOffset) : null;

        return view('employees.show', [
            'employee' => $employee->load(['department', 'shift', 'user']),
            'isOwner' => $isOwner,
            'canEdit' => $this->canEditEmployee($employee),
            'weekOffset' => $weekOffset,
            'myToday' => $record['myToday'] ?? null,
            'myMonth' => $record['myMonth'] ?? null,
            'myWeek' => $record['myWeek'] ?? null,
            'myBalances' => $record['myBalances'] ?? null,
            'myLeaves' => $record['myLeaves'] ?? collect(),
            'myPunches' => $record['myPunches'] ?? collect(),
            'myCorrections' => $record['myCorrections'] ?? collect(),
        ]);
    }

    public function edit(Employee $employee)
    {
        $this->authorizeEmployeeEdit($employee);

        return view('employees.edit', [
            'employee' => $employee,
            'departments' => Department::orderBy('name')->get(),
            'shifts' => Shift::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Employee $employee)
    {
        $this->authorizeEmployeeEdit($employee);

        $isAdmin = auth()->user()->isAdmin();

        // Non-admin editing their OWN record never submits the protected
        // fields (the form hides them), so they must not be required.
        $data = $request->validate([
            'employee_id' => 'required|string|max:50|unique:employees,employee_id,' . $employee->id,
            'name' => 'required|string|max:255',
            'designation' => 'nullable|string|max:255',
            // ALMS Information card (Haroon, 2026-12-04): admin-only
            // fields — the form only shows them to manage-employees.
            'specialization' => 'nullable|string|max:255',
            'date_of_birth' => 'nullable|date|before:today',
            'category' => 'nullable|in:Faculty,Staff',
            'email' => 'nullable|email|max:255|unique:employees,email,' . $employee->id,
            'department_id' => 'nullable|exists:departments,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'campus' => 'nullable|string|max:255',
            'role' => ($isAdmin ? 'required' : 'nullable') . '|in:employee,hr,it,department_manager,admin,super_admin',
            'is_active' => 'nullable|boolean',
            'joining_date' => 'nullable|date|before_or_equal:today',
            // Schedule (2026-12-05): employee ka weekly off-days
            // override (ISO 1-7). NULL = shift ke off days.
            'off_days' => 'nullable|array',
            'off_days.*' => 'integer|between:1,7',
            // Schedule form teen states bhejta hai (default/custom/
            // none) — off_days_mode form-only hai, save nahi hota.
            'off_days_mode' => 'nullable|in:default,custom,none',
            // Per-employee auto check-out (Haroon, 2026-12-06):
            // NULL = shift ke peeche chalo (ON jaisa), false =
            // kabhi auto check-out nahi.
            'auto_checkout_enabled' => 'nullable|boolean',
            // My Record check (2026-12-04): the edit form HAS a photo
            // input, but update() never validated or saved it — same
            // silent loss as store().
            'photo' => ProfilePhotoService::rules(),
            'remove_photo' => 'nullable|boolean',
        ]);

        // Schedule (2026-12-05): mode ko off_days mein badlo.
        // Mode aur off_days dono na milein to stored value rehti
        // hai (purana caller / bina field ke update wipe na kare).
        // DM/self-edit ka protected block neeche phir bhi stored
        // value force karta hai.
        $data['off_days'] = static::normaliseOffDaysInput($request, $employee->off_days);
        unset($data['off_days_mode']);

        // Per-employee auto check-out (Haroon, 2026-12-06): field
        // ho to wohi save karo, warna stored value rehti hai —
        // bina field ke update wipe na kare (off_days jaisa hi
        // rule). Form mein hidden 0 hota hai, is liye field
        // hamesha aata hai jab form mein dikh raha ho.
        if ($request->has('auto_checkout_enabled')) {
            $data['auto_checkout_enabled'] = $request->boolean('auto_checkout_enabled');
        } else {
            $data['auto_checkout_enabled'] = $employee->auto_checkout_enabled;
        }

        // Protected fields, by editor (Haroon, voice call 2026-12-04):
        // role and active status are admin-only for everyone else —
        // deactivation / role changes stay with Admin (the guards
        // below still apply). HR and IT edit any record's working
        // fields; a Department Manager edits only their own
        // department's people and never moves anyone out of it (no
        // department / joining-date / ALMS-field changes); and NOBODY
        // non-admin changes their OWN identity or membership fields
        // (employee_id, department, active status, joining date,
        // ALMS fields). Whatever a crafted form sends, the stored
        // values win server-side.
        $isSelfEdit = $this->actorEmployeeId() === (int) $employee->id;
        $isDm = auth()->user()->isDepartmentManager();
        if (! $isAdmin) {
            $data['role'] = $employee->role;
            $data['is_active'] = $employee->is_active;
            if ($isDm || $isSelfEdit) {
                $data['employee_id'] = $employee->employee_id;
                $data['department_id'] = $employee->department_id;
                $data['joining_date'] = $employee->joining_date;
                // Guard roster (2026-12-06): Department Head APNE
                // department ke guard ka weekly off_days badal sakta
                // hai — sirf off_days, baaki protected fields waisay
                // hi force-back hote hain. Self-edit par off_days ab
                // bhi force-back (apna off khud nahi badal sakta).
                $isOwnDeptGuard = $isDm && ! $isSelfEdit
                    && (int) $employee->department_id === (int) auth()->user()->managedDepartmentId();
                if (! $isOwnDeptGuard) {
                    $data['off_days'] = $employee->off_days;
                }
                // Per-employee auto check-out (Haroon, 2026-12-06):
                // apna khud ka toggle kabhi nahi badal sakta; DM
                // sirf apne department ke guard ka badal sakta hai
                // (off_days jaisa hi rule).
                if (! $isOwnDeptGuard) {
                    $data['auto_checkout_enabled'] = $employee->auto_checkout_enabled;
                }
                // ALMS fields are admin-only too — a non-admin editing
                // their own record must not set them, whatever the form sent.
                $data['specialization'] = $employee->specialization;
                $data['date_of_birth'] = $employee->date_of_birth;
                $data['category'] = $employee->category;
            }
            // Master Report 8 P2: a privileged user (HR/IT/DM)
            // editing their OWN record must not rewrite their own
            // identity — name, email and shift are forced back to
            // the stored values, whatever a crafted form sent. (A
            // DM editing SOMEBODY ELSE in their department may still
            // change those fields — this block is self-edits only.)
            if ($isSelfEdit) {
                $data['name'] = $employee->name;
                $data['email'] = $employee->email;
                $data['shift_id'] = $employee->shift_id;
            }
        } else {
            $data['is_active'] = $request->boolean('is_active');
        }

        // Fix (Review P1-10): same back-door as UserController — a plain
        // admin could silently demote a super_admin whose power lives only
        // on the LINKED LOGIN (employee.role = 'employee', users.role =
        // 'super_admin'): saving role 'employee' here syncs the login down
        // too. Only a super_admin may lower an admin role held on the
        // linked login (last-admin guards below still apply on top).
        $linkedUserRole = $employee->user?->role;
        if ($isAdmin && ! auth()->user()->isSuperAdmin()
            && in_array($linkedUserRole, ['admin', 'super_admin'], true)
            && ! in_array($data['role'] ?? $employee->role, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'This employee\'s admin role lives on the linked login account — only a super_admin can lower it.']);
        }

        // Master Report 7 (Team 4 P1-1): the mirror hole — the guard
        // above only checks the LINKED LOGIN's role. If the admin power
        // lives ONLY on the EMPLOYEE record (Employee.role = 'admin',
        // users.role = 'employee' — the Dec 2026 403 fix explicitly
        // allows power to live on either record), a plain admin could
        // save role = 'employee' and syncLinkedUserRole() would
        // propagate the demotion. Only a super_admin may lower an
        // admin role held on the employee record itself (same rule
        // UserController@update already enforces for the other
        // direction). The last-admin / last-super_admin guards below
        // still apply on top, so this cannot remove the last admin.
        if ($isAdmin && ! auth()->user()->isSuperAdmin()
            && in_array($employee->role, ['admin', 'super_admin'], true)
            && ! in_array($data['role'] ?? $employee->role, ['admin', 'super_admin'], true)) {
            return back()->withInput()->withErrors(['role' => 'This employee holds an admin role on their own record — only a super_admin can lower it.']);
        }

        // Same escalation guard as store(): only a super_admin may
        // SET a role to admin/super_admin. Lowering a role is always
        // allowed (demotion is safe).
        // Department Manager (2026-12-03): 'department_manager' is
        // super_admin-only to assign, same as admin.
        if ($isAdmin && in_array($data['role'] ?? '', ['admin', 'super_admin', 'department_manager'], true)
            && $data['role'] !== $employee->role && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        // Last-super_admin demote guard (Round 4 P0 #5): never demote
        // the last super_admin. NOTE — at HEAD there was NO demote guard
        // in update() at all, only the destroy() last-admin guard, so
        // this guard is added here, not extended. It counts EFFECTIVE
        // super_admins: Employee.role super_admin OR users.role
        // super_admin on the linked login (User::countSuperAdmins()
        // does not exist at HEAD, so the count is done here — see
        // countEffectiveSuperAdmins()). An employee whose Employee.role
        // is only 'admin' but whose users.role is 'super_admin' is
        // still the last super_admin and cannot be demoted, because
        // syncLinkedUserRole() below would lower users.role with it.
        if ($isAdmin && ($data['role'] ?? $employee->role) !== 'super_admin'
            && ($employee->role === 'super_admin'
                || ($employee->user && $employee->user->role === 'super_admin'))
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed — make someone else a super_admin first.']);
        }

        // Plain-admin self-demotion hole (Admin fix, role testing
        // 2026-12-03): the old comment said "lowering a role is always
        // allowed (demotion is safe)" — it is not. An admin must never
        // demote their OWN record out of admin (another admin must do
        // it), and the LAST effective admin (Employee.role OR linked
        // users.role, either source — same union count as destroy())
        // must never be demoted to a non-admin role, or the system is
        // left with zero admins. Both are blocked here.
        $newRole = $data['role'] ?? $employee->role;
        $holdsAdmin = in_array($employee->role, ['admin', 'super_admin'], true)
            || ($employee->user && in_array($employee->user->role, ['admin', 'super_admin'], true));
        if ($isAdmin && $holdsAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            if ($employee->user && (int) $employee->user->id === (int) auth()->id()) {
                return back()->withInput()->withErrors(['role' => 'You cannot change your own admin role — ask another admin to do it.']);
            }
            if ($this->countEffectiveAdmins() <= 1) {
                return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed — make someone else an admin first.']);
            }
        }

        // Round 3 (Team 4 P1): deactivation bypassed every destroy()
        // guard — deactivating the last admin/super_admin removes the
        // last admin just as surely as deleting them (deactivation also
        // demotes the linked login below). Refuse deactivating the last
        // effective admin / super_admin.
        $deactivating = $isAdmin && $employee->is_active && ! ($data['is_active'] ?? true);
        if ($deactivating && $holdsAdmin && $this->countEffectiveAdmins() <= 1) {
            return back()->withInput()->withErrors(['is_active' => 'The last admin cannot be deactivated — make someone else an admin first.']);
        }
        if ($deactivating
            && ($employee->role === 'super_admin'
                || ($employee->user && $employee->user->role === 'super_admin'))
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withInput()->withErrors(['is_active' => 'The last super_admin cannot be deactivated — make someone else a super_admin first.']);
        }

        // Two-step approval (2026-12-04, P1-2): same fail-closed rule
        // as store() — a Department Head must end up with a
        // department. Covers promoting a record to department_manager
        // without one, and removing the department from an existing
        // manager. ($data['department_id'] is the effective value in
        // every path: non-admins have it forced back to the stored
        // value above, so they cannot strip it either.)
        if ($newRole === 'department_manager' && empty($data['department_id'])) {
            return back()->withInput()->withErrors(['department_id' => 'A Department Head must belong to a department — without one the manager sees nothing and cannot approve.']);
        }

        // Round 3 (Team 4 P1 — step-up auth): lowering an admin role
        // needs the acting admin's own current password (same rule as
        // UserController@update). The edit form carries a "Your current
        // password" field for exactly this; it is required only here.
        if ($isAdmin && $holdsAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)) {
            $request->validate(['current_password' => ['required', 'current_password']]);
        }

        $data['campus'] = $data['campus'] ?? 'CFD Campus';

        // Round 6: Employee::$fillable no longer contains 'role', so
        // update($data) would silently drop it — assign explicitly
        // instead. Non-admins never reach a role change: the branch
        // above forced $data['role'] back to the stored value, and
        // authorizeEmployeeEdit() already blocks a department manager
        // editing outside their own department. ($newRole was already read
        // above for the self-demotion / last-admin guards.)
        unset($data['role']);
        unset($data['photo']);
        $removePhoto = $request->boolean('remove_photo');

        // Round 6 P2: the whole update (record + role + photo + role
        // sync + demote + audit) lands in ONE transaction. File
        // deletes happen after the commit, on both old paths
        // (employee + linked login, deduplicated) so a drifted file
        // can never be orphaned.
        $wasActive = (bool) $employee->is_active;
        $old = $employee->toArray();
        $oldPhoto = $employee->photo_path;
        $oldUserPhoto = $employee->user?->photo_path;

        $redirect = DB::transaction(function () use ($request, $employee, $data, $isAdmin, $newRole, $wasActive, $old, $removePhoto) {
            // Master Report 10: the last-admin / last-super_admin
            // guards above are check-then-act — two concurrent updates
            // demoting/deactivating the last two admins both read
            // count 2, both passed and left zero admins (the same hole
            // UserController::update() had, and destroy() already
            // closed). Re-check the counts HERE, inside the write
            // transaction, behind a lock on the admin user/employee
            // rows, before any write lands. On SQLite lockForUpdate()
            // is a no-op (documented in config/database.php) and the
            // re-check is still the correct second read.
            if ($isAdmin) {
                User::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();
                Employee::whereIn('role', ['admin', 'super_admin'])->lockForUpdate()->get();
                $freshEmployee = Employee::where('id', $employee->id)->first();
                $freshHoldsAdmin = $freshEmployee !== null
                    && (in_array($freshEmployee->role, ['admin', 'super_admin'], true)
                        || ($freshEmployee->user && in_array($freshEmployee->user->role, ['admin', 'super_admin'], true)));
                $freshHoldsSuper = $freshEmployee !== null
                    && ($freshEmployee->role === 'super_admin'
                        || ($freshEmployee->user && $freshEmployee->user->role === 'super_admin'));
                if ($freshHoldsAdmin && ! in_array($newRole, ['admin', 'super_admin'], true)
                    && $this->countEffectiveAdmins() <= 1) {
                    return back()->withInput()->withErrors(['role' => 'The last admin role cannot be changed — make someone else an admin first.']);
                }
                if ($freshHoldsSuper && $newRole !== 'super_admin'
                    && $this->countEffectiveSuperAdmins() <= 1) {
                    return back()->withInput()->withErrors(['role' => 'The last super_admin role cannot be changed — make someone else a super_admin first.']);
                }
                $freshDeactivating = $freshEmployee !== null && $freshEmployee->is_active && ! ($data['is_active'] ?? true);
                if ($freshDeactivating && $freshHoldsAdmin && $this->countEffectiveAdmins() <= 1) {
                    return back()->withInput()->withErrors(['is_active' => 'The last admin cannot be deactivated — make someone else an admin first.']);
                }
                if ($freshDeactivating && $freshHoldsSuper && $this->countEffectiveSuperAdmins() <= 1) {
                    return back()->withInput()->withErrors(['is_active' => 'The last super_admin cannot be deactivated — make someone else a super_admin first.']);
                }
            }

            $employee->update($data);
            if ($isAdmin && $newRole !== $employee->role) {
                $employee->role = $newRole;
                $employee->save();
            }

            // My Record check (2026-12-04): save / remove the photo the
            // edit form submitted.
            if ($request->hasFile('photo')) {
                $employee->photo_path = ProfilePhotoService::store($request->file('photo'), 'employee', (int) $employee->id);
                $employee->save();
                // Round 6 P1: keep users.photo_path in sync with the
                // employee record — same file on both sides.
                $this->syncPhotoToUser($employee);
            } elseif ($removePhoto && $employee->photo_path) {
                $employee->photo_path = null;
                $employee->save();
                $this->syncPhotoToUser($employee);
            }

            $this->syncLinkedUserRole($employee);

            // P1 Security: deactivation must disable the linked login's
            // privileges too. Login itself is already blocked for a
            // deactivated employee (LoginRequest::authenticate + every Gate
            // requires isActiveAccount()), but the linked users.role must
            // not stay 'admin'/'hr' while the record is inactive — that is
            // the orphan-admin hole. Demote AFTER syncLinkedUserRole(), or
            // the sync would restore the admin role from the employee
            // record. Reactivation restores the role on the next update
            // via the same sync.
            if ($wasActive && ! $employee->fresh()->is_active) {
                $this->demoteLinkedUser($employee);
            }

            AuditLog::record('employee.updated', $employee, $old, $employee->fresh()->toArray());

            return redirect()->route($isAdmin ? 'employees.index' : 'dashboard')
                ->with('success', 'Employee updated.');
        });

        foreach (array_unique(array_filter([$oldPhoto, $oldUserPhoto])) as $stale) {
            if ($stale !== $employee->fresh()->photo_path) {
                ProfilePhotoService::delete($stale);
            }
        }

        return $redirect;
    }

    public function destroy(Employee $employee)
    {
        Gate::authorize('manage-employees');

        // Last-admin guard (Panel Round 2, P4 #3): never delete your
        // own record, and never delete the last admin/super_admin —
        // the system must always have one admin left.
        // Round 5 fix (Technical P2-3): the self-delete comparison was
        // strict === on users.id vs auth()->id() — on PostgreSQL PDO
        // returns ids as strings while the session id stays int, so the
        // guard could silently not fire (self-delete + self-lockout).
        // Compare as ints.
        if ($employee->user && (int) $employee->user->id === (int) auth()->id()) {
            return back()->withErrors(['employee' => 'You cannot delete your own record.']);
        }
        // Round 5 (Panel Round 4, P4 note): the old guard counted
        // Employee.role only — a plain admin held ONLY via users.role
        // did not count, so the last effective admin's employee record
        // could be deleted. Count EFFECTIVE admins (either role source).
        if ((in_array($employee->role, ['admin', 'super_admin'], true)
            || ($employee->user && in_array($employee->user->role, ['admin', 'super_admin'], true)))
            && $this->countEffectiveAdmins() <= 1) {
            return back()->withErrors(['employee' => 'The last admin cannot be deleted — make someone else an admin first.']);
        }
        // Same blind spot as update(): a super_admin held only via
        // users.role must also block deletion of the last one.
        if (($employee->role === 'super_admin'
            || ($employee->user && $employee->user->role === 'super_admin'))
            && $this->countEffectiveSuperAdmins() <= 1) {
            return back()->withErrors(['employee' => 'The last super_admin cannot be deleted — make someone else a super_admin first.']);
        }

        // Round 4 P0 #18: NEVER hard-delete an employee who has
        // punches or leaves — history would be lost (leaves cascade-
        // delete, punches go orphan). Deactivate instead
        // (is_active = false); the record stays for reports/audit.
        if ($employee->punches()->exists() || $employee->leaves()->exists()) {
            return back()->withErrors(['employee' => 'This employee has punch/leave history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }

        // Item 13: a pending punch-correction request must never be
        // silently cascade-deleted with the employee (migration
        // 180200 cascadeOnDelete). Refuse the delete — decide or
        // reject the request first, or deactivate the employee.
        // (The refusal is returned as an error, like the punch/leave
        // guard above; nothing is deleted and nothing is audited.)
        if (PunchCorrectionRequest::where('employee_id', $employee->id)->where('status', 'pending')->exists()) {
            return back()->withErrors(['employee' => 'This employee has a pending punch-correction request — decide it (approve/reject) first, or deactivate the employee instead of deleting.']);
        }

        // Role Testing fix: the employee FK on leave_balances,
        // overtime_approvals and shift_change_requests is RESTRICT
        // (migration 2026_12_04_000010_restrict_employee_history_fks),
        // so ANY history row there blocks the delete at the DB — the
        // pre-checks above only covered punches/leaves and pending
        // corrections. Refuse up front with the same friendly
        // deactivate message instead of letting the delete hit
        // RESTRICT as an uncaught 500 (the QueryException catch
        // around the transaction below is the backstop for anything
        // these checks miss, e.g. a decided correction).
        if (LeaveBalance::where('employee_id', $employee->id)->exists()) {
            return back()->withErrors(['employee' => 'This employee has leave-balance history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }
        if (OvertimeApproval::where('employee_id', $employee->id)->exists()) {
            return back()->withErrors(['employee' => 'This employee has overtime history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }
        if (ShiftChangeRequest::where('employee_id', $employee->id)->exists()) {
            return back()->withErrors(['employee' => 'This employee has shift-change history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }

        // P1 Security: deleting the employee record must not leave an
        // orphan admin login behind — users.employee_id is cleared by
        // the FK (nullOnDelete) but users.role would stay 'admin'/'hr',
        // so the unlinked login would still administer the system.
        // Demote the linked login to plain employee first. (The
        // last-admin guards above already refuse when this person is
        // the last effective admin.)
        // Round 5 fix (Technical P2-3): the demote + delete + audit were
        // three separate, unlocked steps, and the last-admin counts above
        // were check-then-act — two concurrent deletes of the last two
        // admins both saw count 2 and both proceeded, and a delete
        // failure after the demote left a demoted login behind. The
        // demote, the delete and the audit now land in ONE transaction,
        // with the last-admin / last-super_admin counts re-checked
        // inside it (the re-check reads the same rows the guards above
        // read, so a concurrent delete that landed first is visible).
        $old = $employee->toArray();

        // Round 6 P1: capture the photo path(s) BEFORE the delete — the
        // file(s) are deleted after the transaction commits, so a
        // deleted employee's photo never stays on disk (publicly
        // reachable) forever.
        $photoPath = $employee->photo_path;
        $linkedPhotoPath = $employee->user?->photo_path;

        // Role Testing fix (RESTRICT backstop): the pre-checks above
        // should catch every history row, but a row created between
        // the check and the delete (or a decided correction, which
        // the pending-only check does not cover) still hits the
        // RESTRICT FK — and without this catch that is an uncaught
        // 500. The demote + delete + audit are one transaction, so a
        // RESTRICT failure rolls the demote back too; the user gets
        // the same friendly deactivate message as the pre-checks.
        try {
            $result = DB::transaction(function () use ($employee, $old, $photoPath) {
                if ((in_array($employee->role, ['admin', 'super_admin'], true)
                    || ($employee->user && in_array($employee->user->role, ['admin', 'super_admin'], true)))
                    && $this->countEffectiveAdmins() <= 1) {
                    return back()->withErrors(['employee' => 'The last admin cannot be deleted — make someone else an admin first.']);
                }
                if (($employee->role === 'super_admin'
                    || ($employee->user && $employee->user->role === 'super_admin'))
                    && $this->countEffectiveSuperAdmins() <= 1) {
                    return back()->withErrors(['employee' => 'The last super_admin cannot be deleted — make someone else a super_admin first.']);
                }

                $this->demoteLinkedUser($employee);
                // Clear the linked login's photo too when it points at the
                // same file, so the orphan login never keeps showing it.
                $linked = $employee->user;
                if ($linked && $linked->photo_path === $photoPath) {
                    $linked->photo_path = null;
                    $linked->save();
                }
                $employee->delete();

                AuditLog::record('employee.deleted', $employee, $old, null);

                return redirect()->route('employees.index')
                    ->with('success', 'Employee deleted.');
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->withErrors(['employee' => 'This employee has punch/leave/balance/overtime/shift-change history — hard-delete is not possible. Deactivate the employee first (is_active = false).']);
        }

        if (! $employee->exists) {
            foreach (array_unique(array_filter([$photoPath, $linkedPhotoPath])) as $stale) {
                ProfilePhotoService::delete($stale);
            }
        }

        return $result;
    }

    /**
     * My Record attendance (My Record check, 2026-12-04): the old
     * show page was 9 identity fields only — no punches, no leaves,
     * no balances, no month summary. An employee opening "My Record"
     * saw nothing about their attendance. This builds the owner's own
     * summary only (their punches/leaves, never anyone else's) with
     * the SAME status rules as DashboardController::mySummary —
     * Present needs an 'in' punch, weekend is "Weekend" not Absent,
     * a working day is "Not yet" until the shift ends, night-shift
     * Out before noon belongs to the previous day, holidays and
     * approved leave are never Absent, half-day leave = 0.5.
     */
    protected function myRecordSummary(Employee $employee, int $weekOffset = 0): array
    {
        $today = Carbon::today();
        $shift = $employee->shift;

        $mine = AttendancePunch::where('employee_id', $employee->employee_id)
            ->where(function ($q) use ($today, $shift) {
                $q->whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()]);
                if ($shift?->is_night_shift) {
                    $q->orWhere(function ($q2) use ($today) {
                        $nextDay = $today->copy()->addDay();
                        $q2->whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
                            ->where('punch_type', 'out');
                    });
                }
            })
            ->orderBy('punch_time')
            ->get();
        // Night shift: aaj subah 12 se pehle ka 'Out' pichle din
        // ki shift ka hai (shiftDayKey) — aaj ke hisaab mein na
        // aaye, warna out-only din 'Absent' dikhta hai jabke aaj
        // ki shift 20:00 se shuru hoti hai, aur pichle din ka
        // check-out aaj ka dikhta hai. Day shift par ye filter
        // no-op hai (shiftDayKey = calendar date).
        $mine = $mine->filter(fn ($p) => $this->recordShiftDayKey($p, $shift) === $today->toDateString())->values();
        $firstIn = $mine->where('punch_type', 'in')->sortBy('punch_time')->first();
        $lastOut = $mine->where('punch_type', 'out')->sortByDesc('punch_time')->first();
        $onLeaveToday = Leave::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->exists();
        // Aaj ka status — WorkSchedule::dayStatus() ek hi jagah se
        // (leave > holiday > off day > no punch > Late/Present).
        // Sirf ek khaas case: punch hain lekin koi 'in' nahi (sirf
        // 'out') to din 'Absent' hi rehta hai — out-only din present
        // nahi hota.
        $dayEndedToday = $this->recordShiftDayEnded($today, $shift);
        $halfLeaveToday = Leave::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->where('half_day', true)
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->exists();
        if ($mine->isNotEmpty() && ! $firstIn) {
            $status = 'Absent';
        } else {
            $status = WorkSchedule::dayStatus($employee, $today, [
                'has_punch' => (bool) $firstIn,
                'is_late' => $this->recordIsLate($firstIn?->punch_time, $shift),
                'on_leave' => $onLeaveToday,
                'half_leave' => $halfLeaveToday,
                'day_ended' => $dayEndedToday,
            ]);
        }
        $todayHours = DayHours::calculate($mine);
        $myToday = [
            'employee' => $employee,
            'shift' => $shift,
            'first_in' => $firstIn?->punch_time,
            'last_out' => $lastOut?->punch_time,
            // Auto check-out (Haroon, 2026-12-04): the employee sees
            // "Auto check-out" next to today's check-out when the last
            // Out was system-generated, never a biometric time.
            'last_out_auto' => $lastOut?->source === 'auto',
            'status' => $status,
            'early_out' => $this->recordIsEarlyOut($lastOut?->punch_time, $shift, $today),
            'missing_out' => (bool) $firstIn && ! $lastOut,
            'gross_hours' => $todayHours['gross'],
            'effective_hours' => $todayHours['effective'],
        ];

        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $shift?->is_night_shift ? $today->copy()->addDay() : $today;
        $monthPunches = AttendancePunch::where('employee_id', $employee->employee_id)
            ->whereBetween('punch_time', [$monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get();
        $punchesByDay = $monthPunches->groupBy(fn ($p) => $this->recordShiftDayKey($p, $shift));
        $monthHolidays = Holiday::datesBetween($monthStart->toDateString(), $today->toDateString());

        $halfLeaveDateSet = [];
        foreach (Leave::where('employee_id', $employee->id)->where('status', 'approved')->where('half_day', true)->where('from_date', '<=', $today->toDateString())->where('to_date', '>=', $monthStart->toDateString())->get() as $hl) {
            $halfLeaveDateSet[Carbon::parse($hl->from_date)->toDateString()] = true;
        }

        $byDay = [];
        $presentDays = 0;
        $lateDays = 0;
        foreach ($punchesByDay as $dayKey => $dayPunches) {
            if ($dayKey > $today->toDateString()) {
                continue;
            }
            $dayFirstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $dayLastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            $byDay[$dayKey] = ['first_in' => $dayFirstIn?->punch_time, 'last_out' => $dayLastOut?->punch_time, 'last_out_auto' => ($dayLastOut?->source ?? null) === 'auto'];
            if ($dayFirstIn) {
                $presentDays += isset($halfLeaveDateSet[$dayKey]) ? 0.5 : 1;
                if ($this->recordIsLate($dayFirstIn->punch_time, $shift)) {
                    $lateDays++;
                }
            }
        }

        $leaveDays = 0;
        $leaveDateSet = [];
        $monthLeaves = Leave::where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $monthStart->toDateString())
            ->get();
        foreach ($monthLeaves as $leave) {
            $from = $leave->from_date->greaterThan($monthStart) ? $leave->from_date->toDateString() : $monthStart->toDateString();
            $to = $leave->to_date->lessThan($today) ? $leave->to_date->toDateString() : $today->toDateString();
            // Leave ke din — WorkSchedule ek hi hisaab: sirf is
            // employee ke working days ginte hain (off day / holiday /
            // joining se pehle ka din leave mein nahi). Half-day = 0.5.
            $working = WorkSchedule::workingDaysInRange($employee, $from, $to, (bool) $leave->half_day, $monthHolidays);
            for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
                if (WorkSchedule::isWorkingDay($employee, $d, $monthHolidays)) {
                    $leaveDateSet[$d->toDateString()] = true;
                    if ($leave->half_day) {
                        $halfLeaveDateSet[$d->toDateString()] = true;
                    }
                }
            }
            $leaveDays += $working;
        }

        $absentDays = 0;
        $earlyOutDays = 0;
        $missingOutDays = 0;
        for ($d = $monthStart->copy(); $d->lte($today); $d->addDay()) {
            // Absent sirf working day par — off day, holiday aur
            // joining se pehle ka din kabhi Absent nahi (WorkSchedule).
            if (! WorkSchedule::isWorkingDay($employee, $d, $monthHolidays) || isset($leaveDateSet[$d->toDateString()])) {
                continue;
            }
            $key = $d->toDateString();
            $day = $byDay[$key] ?? null;
            $dayEnded = $this->recordShiftDayEnded($d, $shift);
            if (! ($day['first_in'] ?? null)) {
                if ($dayEnded) {
                    $absentDays++;
                }
                continue;
            }
            if ($this->recordIsEarlyOut($day['last_out'] ?? null, $shift, $d)) {
                $earlyOutDays++;
            }
            if (! ($day['last_out'] ?? null) && $dayEnded) {
                $missingOutDays++;
            }
        }

        $monthDays = [];
        $otMinutesTotal = 0;
        for ($d = $monthStart->copy(); $d->lte($today); $d->addDay()) {
            $key = $d->toDateString();
            $day = $byDay[$key] ?? null;
            $dayFirstIn = $day['first_in'] ?? null;
            $dayLastOut = $day['last_out'] ?? null;
            // Off din ka poora kaam OT hai (WorkSchedule) — shift end
            // se koi lena-dena nahi; working day par pehle wala
            // after-shift hisaab hi rehta hai.
            if (WorkSchedule::isOffDay($employee, $d)) {
                $dayOtMinutes = WorkSchedule::weekendWorkMinutes($employee, $d, $punchesByDay[$key] ?? collect());
            } elseif ($shift && $dayLastOut && $shift->end_time) {
                // Full-function audit 2026-12-05: after-shift minutes
                // shared rule se (WorkSchedule::afterShiftMinutes) —
                // end_time ko Out ki apni date par lagane se night
                // shift (20:00-04:00) par shaam 23:00 wala Out ~19
                // ghante ka farzi OT banata tha.
                $dayOtMinutes = WorkSchedule::afterShiftMinutes($dayLastOut, $d, $shift);
            } else {
                $dayOtMinutes = 0;
            }
            $otMinutesTotal += $dayOtMinutes;
            $dayHours = DayHours::calculate($punchesByDay[$key] ?? collect());
            $dayEnded = $this->recordShiftDayEnded($d, $shift);
            $dayStatus = WorkSchedule::dayStatus($employee, $d, [
                'has_punch' => (bool) $dayFirstIn,
                'is_late' => $this->recordIsLate($dayFirstIn, $shift),
                'on_leave' => isset($leaveDateSet[$key]),
                'half_leave' => isset($halfLeaveDateSet[$key]),
                'day_ended' => $dayEnded,
                'holidays' => $monthHolidays,
            ]);
            $monthDays[] = [
                'date' => $key,
                'status' => $dayStatus,
                'check_in_status' => $dayFirstIn ? ($this->recordIsLate($dayFirstIn, $shift) ? 'Late' : 'OnTime') : null,
                'check_out_status' => $dayLastOut ? ($this->recordIsEarlyOut($dayLastOut, $shift, $d) ? 'Early Leave' : ($dayOtMinutes > 0 ? 'Extra Time' : 'OnTime')) : null,
                'first_in' => $dayFirstIn ? Carbon::parse($dayFirstIn)->format('h:i A') : null,
                'last_out' => $dayLastOut ? Carbon::parse($dayLastOut)->format('h:i A') : null,
                'ot_hours' => round($dayOtMinutes / 60, 1),
                'gross_hours' => $dayHours['gross'],
                'effective_hours' => $dayHours['effective'],
                'missing_out' => $dayHours['missing_out'],
                // Auto check-out (Haroon, 2026-12-04): the day's last
                // Out was system-generated at shift end.
                'auto_checkout' => (bool) ($day['last_out_auto'] ?? false),
            ];
        }

        // ALMS weekly report (Haroon, 2026-12-04): Monday–Sunday of
        // the requested week (?week=0 this week, -1 last week...).
        // Punch data is fetched for the whole week so a week
        // straddling the month boundary is still complete.
        $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY)->addWeeks($weekOffset);
        $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
        $weekPunches = AttendancePunch::where('employee_id', $employee->employee_id)
            ->whereBetween('punch_time', [$weekStart->copy()->startOfDay(), $weekEnd->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get();
        $weekByDay = $weekPunches->groupBy(fn ($p) => $this->recordShiftDayKey($p, $shift));
        $weekHolidays = Holiday::datesBetween($weekStart->toDateString(), $weekEnd->toDateString());
        $weekLeaveDateSet = [];
        $weekHalfDateSet = [];
        foreach (Leave::where('employee_id', $employee->id)->where('status', 'approved')->where('from_date', '<=', $weekEnd->toDateString())->where('to_date', '>=', $weekStart->toDateString())->get() as $leave) {
            $wFrom = $leave->from_date->greaterThan($weekStart) ? $leave->from_date->toDateString() : $weekStart->toDateString();
            $wTo = $leave->to_date->lessThan($weekEnd) ? $leave->to_date->toDateString() : $weekEnd->toDateString();
            for ($wd = Carbon::parse($wFrom); $wd->lte(Carbon::parse($wTo)); $wd->addDay()) {
                // Leave sirf working day par mark hoti hai — off day
                // par leave balance kharch nahi hota (WorkSchedule).
                if (WorkSchedule::isWorkingDay($employee, $wd, $weekHolidays)) {
                    $weekLeaveDateSet[$wd->toDateString()] = true;
                    if ($leave->half_day) {
                        $weekHalfDateSet[$wd->toDateString()] = true;
                    }
                }
            }
        }
        $weekDays = [];
        $weekTotalHours = 0.0;
        for ($d = $weekStart->copy(); $d->lte($weekEnd); $d->addDay()) {
            $key = $d->toDateString();
            $dayPunches = $weekByDay[$key] ?? collect();
            $dayFirstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $dayLastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            // Off din ka poora kaam OT hai (WorkSchedule); working day
            // par pehle wala after-shift hisaab hi rehta hai.
            if (WorkSchedule::isOffDay($employee, $d)) {
                $dayOtMinutes = WorkSchedule::weekendWorkMinutes($employee, $d, $dayPunches);
            } elseif ($shift && $dayLastOut && $shift->end_time) {
                // Full-function audit 2026-12-05: shared rule
                // (WorkSchedule::afterShiftMinutes) — night shift par
                // shaam wala Out farzi OT banata tha (month loop jaisa).
                $dayOtMinutes = WorkSchedule::afterShiftMinutes($dayLastOut->punch_time, $d, $shift);
            } else {
                $dayOtMinutes = 0;
            }
            $dayHours = DayHours::calculate($dayPunches);
            // check_out_status ka formula pehle jaisa hi hai — sirf
            // working day par bina punch ke 'Absent'/'Not yet' dinon
            // mein null rehta hai (pehle wali branch ka hisaab).
            $weekCheckOutStatus = $dayLastOut ? ($this->recordIsEarlyOut($dayLastOut->punch_time, $shift, $d) ? 'Early Leave' : ($dayOtMinutes > 0 ? 'Extra Time' : 'OnTime')) : null;
            if ($d->gt($today)) {
                $dayStatus = 'Future';
                $checkOutStatus = null;
            } else {
                $dayEnded = $this->recordShiftDayEnded($d, $shift);
                $dayStatus = WorkSchedule::dayStatus($employee, $d, [
                    'has_punch' => (bool) $dayFirstIn,
                    'is_late' => $dayFirstIn ? $this->recordIsLate($dayFirstIn->punch_time, $shift) : false,
                    'on_leave' => isset($weekLeaveDateSet[$key]),
                    'half_leave' => isset($weekHalfDateSet[$key]),
                    'day_ended' => $dayEnded,
                    'holidays' => $weekHolidays,
                ]);
                // Weekly report mein leave 'Leave' likhi jati hai.
                if ($dayStatus === 'On leave') {
                    $dayStatus = 'Leave';
                }
                $checkOutStatus = in_array($dayStatus, ['Absent', 'Not yet'], true) ? null : $weekCheckOutStatus;
            }
            $weekDays[] = [
                'date' => $key,
                'status' => $dayStatus,
                'check_in_status' => $dayFirstIn ? ($this->recordIsLate($dayFirstIn->punch_time, $shift) ? 'Late' : 'OnTime') : null,
                'check_out_status' => $checkOutStatus,
                'first_in' => $dayFirstIn ? Carbon::parse($dayFirstIn->punch_time)->format('h:i A') : null,
                'last_out' => $dayLastOut ? Carbon::parse($dayLastOut->punch_time)->format('h:i A') : null,
                'ot_hours' => round($dayOtMinutes / 60, 1),
                'gross_hours' => $dayHours['gross'],
                'effective_hours' => $dayHours['effective'],
                'missing_out' => $dayHours['missing_out'],
                // Auto check-out (Haroon, 2026-12-04): the day's last
                // Out was system-generated at shift end. ($dayLastOut
                // is the punch model here, not a $byDay row.)
                'auto_checkout' => ($dayLastOut?->source ?? null) === 'auto',
            ];
            if ($dayHours['gross'] !== null) {
                $weekTotalHours += (float) $dayHours['gross'];
            }
        }
        $myWeek = [
            'label' => $weekStart->format('d M Y') . ' – ' . $weekEnd->format('d M Y'),
            'days' => $weekDays,
            'total_hours' => round($weekTotalHours, 1),
        ];

        return [
            'myToday' => $myToday,
            'myWeek' => $myWeek,
            'myMonth' => [
                'present_days' => $presentDays,
                'late_days' => $lateDays,
                'leave_days' => $leaveDays,
                'absent_days' => $absentDays,
                'early_out_days' => $earlyOutDays,
                'missing_out_days' => $missingOutDays,
                'ot_hours' => round($otMinutesTotal / 60, 1),
                'days' => $monthDays,
                'month_label' => $today->format('F Y'),
            ],
            'myBalances' => LeaveBalance::forEmployee($employee->id, $today->year),
            'myLeaves' => Leave::with('decidedBy')->where('employee_id', $employee->id)->latest()->take(10)->get(),
            'myPunches' => AttendancePunch::where('employee_id', $employee->employee_id)->latest('punch_time')->take(10)->get(),
            'myCorrections' => PunchCorrectionRequest::with('decidedBy')->where('employee_id', $employee->id)->latest()->take(10)->get(),
        ];
    }

    /**
     * Schedule (2026-12-05): form ka off_days_mode teen states
     * mein aata hai — 'default' = NULL (shift ke off days),
     * 'none' = [] (7 din kaam), 'custom' = chune hue din.
     * Mode na bheja ho (purana caller / test): off_days mila ho
     * to custom, warna $keep (update par stored value, store
     * par NULL) — bina field ke update kabhi override wipe
     * nahi karta.
     */
    protected static function normaliseOffDaysInput(Request $request, $keep = null): ?array
    {
        $mode = $request->input('off_days_mode');
        if ($mode === 'none') {
            return [];
        }
        if ($mode === 'custom') {
            return \App\Services\WorkSchedule::normaliseOffDays(array_map('intval', (array) $request->input('off_days', [])));
        }
        if ($mode === 'default') {
            return null;
        }
        if ($request->has('off_days')) {
            return \App\Services\WorkSchedule::normaliseOffDays(array_map('intval', (array) $request->input('off_days', [])));
        }

        return $keep !== null ? \App\Services\WorkSchedule::normaliseOffDays((array) $keep) : null;
    }

    /** Late rule, same as DashboardController::isLate (late_time + grace). */
    protected function recordIsLate($firstIn, $shift): bool
    {
        // Rule WorkSchedule mein hai — ye sirf delegation hai.
        return WorkSchedule::isLate($firstIn, $shift);
    }

    /** Early-out rule, same as DashboardController::isEarlyOut. */
    protected function recordIsEarlyOut($lastOut, $shift, $shiftDay = null): bool
    {
        // Rule WorkSchedule mein hai — ye sirf delegation hai.
        // $shiftDay milay to night-shift min_exit us shift-day ki
        // timeline par lagta hai (WorkSchedule::isEarlyOut).
        return WorkSchedule::isEarlyOut($lastOut, $shift, $shiftDay);
    }

    /** Night-shift day key, same as DashboardController::shiftDayKey. */
    protected function recordShiftDayKey($punch, $shift): string
    {
        // Rule WorkSchedule mein hai — ye sirf delegation hai.
        return WorkSchedule::shiftDayKey($punch, $shift);
    }

    /**
     * Kya is shift-day ka waqt khatam ho chuka hai? Day shift:
     * usi date ke end_time par; night shift: AGLE din ke
     * end_time par (20:00–04:00 shift-day kal subah 04:00
     * khatam hota hai, aaj subah 04:00 par nahi — warna night
     * staff subah 10 baje hi 'Absent' dikhta, jabke uski shift
     * raat 20:00 se shuru hoti hai). Koi shift/end_time na ho
     * to sirf guzra hua calendar din ended mana jata hai.
     */
    protected function recordShiftDayEnded(Carbon $date, $shift): bool
    {
        $end = WorkSchedule::shiftDayEnd($date, $shift);
        if ($end === null) {
            return ! $date->copy()->startOfDay()->isSameDay(Carbon::today());
        }

        return Carbon::now()->gte($end);
    }

    /**
     * IDOR scope check: admin may open any record; a department
     * manager may open only records of their OWN department (direct
     * URL / IDOR included), otherwise 403; anyone else only their
     * own linked employee record.
     */
    protected function authorizeEmployeeAccess(Employee $employee): void
    {
        if (auth()->user()->isAdmin()) {
            return;
        }

        // Round 3 (Team 1 P1): HR gets READ-ONLY directory access
        // (Gate view-department-employees, AppServiceProvider) — show()
        // was a 403 for HR because no HR branch existed here, and the
        // employees list showed HR an Edit link that only ever 403'd.
        // HR may VIEW any record; edits still go through
        // authorizeEmployeeEdit() (admin + own record only).
        if (auth()->user()->isHr()) {
            return;
        }

        if (auth()->user()->isDepartmentManager()) {
            $managed = auth()->user()->managedDepartmentId();
            if ($managed !== null && (int) $employee->department_id === $managed) {
                return;
            }
            abort(403, 'You can only view/edit employees of your own department.');
        }

        // Round 5 fix (live-test failure #1 root cause): strict !== on
        // employee_id vs the employee PK — int-cast both sides, like
        // every other owner check (EmployeeController::show() already
        // did). Same fix in authorizeEmployeeEdit() below.
        // Role Testing Round 8 (F-EMP-1): ownership via
        // actorEmployeeId() — the resolved id, including the email
        // fallback — or an unlinked owner 403s here even though
        // myRecord() resolved their record.
        if ($this->actorEmployeeId() !== (int) $employee->id) {
            abort(403, 'You can only view/edit your own record.');
        }
    }

    /**
     * Who may EDIT an employee record (Haroon, voice call 2026-12-04):
     * a plain Employee NEVER edits — not even their own record, not
     * even via direct URL (My Record is VIEW-ONLY for them). Editing
     * belongs to the people who manage the record: Admin (any record),
     * HR and IT (any record — HR owns the staff record), and the
     * Department Manager, but ONLY employees of their OWN department.
     * A plain Employee gets 403 on edit/update.
     */
    protected function canEditEmployee(Employee $employee): bool
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isHr() || $user->isIt()) {
            return true;
        }

        if ($user->isDepartmentManager()) {
            $managed = $user->managedDepartmentId();

            return $managed !== null && (int) $employee->department_id === $managed;
        }

        return false;
    }

    /**
     * IDOR scope check (EDIT/UPDATE): stricter than view — a plain
     * Employee gets 403 even on their own record (My Record is
     * read-only for them; see canEditEmployee()). Only an admin may
     * edit any record; HR / IT may edit any record; a Department
     * Manager may edit only employees of their own department.
     */
    protected function authorizeEmployeeEdit(Employee $employee): void
    {
        if (! $this->canEditEmployee($employee)) {
            abort(403, 'Only HR, IT, Department Manager or Admin can edit employee records. Your record is read-only.');
        }
    }

    /**
     * Count DISTINCT effective super_admin holders (Round 4 P0 #5).
     * A holder is an employee whose Employee.role is super_admin, or a
     * login whose users.role is super_admin (linked via employee_id, or
     * unlinked — an unlinked super_admin login still counts, it still
     * administers the system). Unioned on employee id so one person
     * holding the role on both records counts once.
     */
    protected function countEffectiveSuperAdmins(): int
    {
        $employeeIds = Employee::where('role', 'super_admin')->pluck('id');
        $userEmployeeIds = User::where('role', 'super_admin')->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedSuperAdminUsers = User::where('role', 'super_admin')->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedSuperAdminUsers;
    }

    /**
     * Count DISTINCT effective admin/super_admin holders (Round 5).
     * Same union logic as countEffectiveSuperAdmins(), but for both
     * admin roles: Employee.role OR users.role (linked or unlinked).
     */
    protected function countEffectiveAdmins(): int
    {
        $employeeIds = Employee::whereIn('role', ['admin', 'super_admin'])->pluck('id');
        $userEmployeeIds = User::whereIn('role', ['admin', 'super_admin'])->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedAdminUsers = User::whereIn('role', ['admin', 'super_admin'])->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedAdminUsers;
    }

    /**
     * Demote the linked login account to plain 'employee' (explicit
     * assignment — users.role is not mass-assignable). Used on employee
     * delete and on deactivation so no orphan admin login survives
     * without its employee record (P1 Security).
     */
    protected function demoteLinkedUser(Employee $employee): void
    {
        $user = $employee->user;
        if ($user && $user->role !== 'employee') {
            $user->role = 'employee';
            $user->save();
        }
    }

    /**
     * Round 6 P1: keep the linked login's photo in step with the
     * employee record — users.photo_path and employees.photo_path
     * hold the SAME file, so photoUrl() never has to fall back and
     * the two columns can never drift apart (drift is what orphaned
     * files on replace/remove).
     */
    protected function syncPhotoToUser(Employee $employee): void
    {
        $user = $employee->user;
        if ($user && $user->photo_path !== $employee->photo_path) {
            $user->photo_path = $employee->photo_path;
            $user->save();
        }
    }

    /**
     * Sync the linked login account's Gate role (users.role) with the
     * HR role on the employee record. users.role is the Gate authority;
     * Employee.role is the HR record — they must not drift apart.
     */
    protected function syncLinkedUserRole(Employee $employee): void
    {
        // Round 5 P0 #3: users.role is NOT mass-assignable any more, so
        // $user->update(['role' => ...]) would silently drop the write.
        // Explicit assignment only.
        $user = $employee->user;
        if ($user && $user->role !== $employee->role) {
            $user->role = $employee->role;
            $user->save();
        }
    }
}
