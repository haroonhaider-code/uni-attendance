<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PunchCorrectionRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\ProfilePhotoService;
use Illuminate\Http\Request;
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

        $employees = Employee::with(['department', 'shift'])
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
            'email' => 'nullable|email|max:255|unique:employees,email',
            'department_id' => 'nullable|exists:departments,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'campus' => 'nullable|string|max:255',
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
            'is_active' => 'nullable|boolean',
            // Joining date drives pro-rata entitlement (LeaveBalance).
            'joining_date' => 'nullable|date|before_or_equal:today',
            // Profile photo (Haroon, 2026-12-04): plain picture only,
            // never a fingerprint/biometric image. JPG/PNG/WebP, max 2 MB.
            'photo' => ProfilePhotoService::rules(),
        ]);

        // Only a super_admin may create another admin/super_admin
        // (Panel Round 2, P4 #3) — otherwise any admin could promote
        // themselves or others with no check above them.
        // Department Manager (2026-12-03): ONLY super_admin may
        // assign 'department_manager' — same rule as admin.
        if (in_array($data['role'], ['admin', 'super_admin', 'department_manager'], true) && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        $data['campus'] = $data['campus'] ?? 'CFD Campus';
        $data['is_active'] = $request->boolean('is_active');

        // Round 6: Employee::$fillable no longer contains 'role', so
        // create($data) would silently drop it — assign explicitly,
        // after the super_admin-only guard above has approved it.
        $role = $data['role'];
        unset($data['role']);
        $employee = Employee::create($data);
        $employee->role = $role;
        $employee->save();

        $this->syncLinkedUserRole($employee);

        // Profile photo uploaded on create (admin/HR only — the
        // manage-employees Gate above already enforced that).
        $this->handlePhoto($request, $employee);

        AuditLog::record('employee.created', $employee, null, $employee->toArray());

        // Fix (Role Test Admin): creating an employee created NO login, and
        // nothing prompted the admin to make one — the new employee could
        // never log in. After creating the employee, go straight to Add
        // Login with this employee pre-selected, so the login is created
        // as the next step instead of being forgotten.
        return redirect()->route('users.create', ['employee_id' => $employee->id])
            ->with('success', 'Employee added — now create their login account below (already linked to ' . $employee->name . ').');
    }

    public function show(Employee $employee)
    {
        $this->authorizeEmployeeAccess($employee);

        // Round 3 (Team 1 P1 / Team 3 P1): anyone who cannot EDIT this
        // record gets the read-only show view — a department manager on
        // a colleague, HR on any record, anyone on a record that is not
        // their own. The old code only special-cased department managers
        // and sent HR to the edit form, which 403'd. Admins (and anyone
        // on their own record) still go to the edit form.
        $user = auth()->user();
        $canEdit = $user->isAdmin() || (int) ($user->employee_id ?? 0) === (int) $employee->id;
        if (! $canEdit) {
            return view('employees.show', ['employee' => $employee->load(['department', 'shift'])]);
        }

        return redirect()->route('employees.edit', $employee);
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
            'email' => 'nullable|email|max:255|unique:employees,email,' . $employee->id,
            'department_id' => 'nullable|exists:departments,id',
            'shift_id' => 'nullable|exists:shifts,id',
            'campus' => 'nullable|string|max:255',
            'role' => ($isAdmin ? 'required' : 'nullable') . '|in:employee,hr,it,department_manager,admin,super_admin',
            'is_active' => 'nullable|boolean',
            'joining_date' => 'nullable|date|before_or_equal:today',
            // Profile photo (Haroon, 2026-12-04): plain picture only.
            'photo' => ProfilePhotoService::rules(),
            'remove_photo' => 'nullable|boolean',
        ]);

        // Non-admin editing their OWN record cannot change protected
        // fields — force the stored values server-side, whatever the
        // form sent (the form also hides these fields from non-admins).
        if (! $isAdmin) {
            $data['employee_id'] = $employee->employee_id;
            $data['role'] = $employee->role;
            $data['department_id'] = $employee->department_id;
            $data['shift_id'] = $employee->shift_id;
            $data['is_active'] = $employee->is_active;
            $data['joining_date'] = $employee->joining_date;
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
            if ($employee->user && $employee->user->id === auth()->id()) {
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
        // editing anyone but themselves. ($newRole was already read
        // above for the self-demotion / last-admin guards.)
        unset($data['role']);

        $wasActive = (bool) $employee->is_active;
        $old = $employee->toArray();
        $employee->update($data);
        if ($isAdmin && $newRole !== $employee->role) {
            $employee->role = $newRole;
            $employee->save();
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

        // Profile photo changed on edit (admin, or the employee
        // themself on their own record — authorizeEmployeeEdit above).
        $this->handlePhoto($request, $employee->fresh());

        AuditLog::record('employee.updated', $employee, $old, $employee->fresh()->toArray());

        return redirect()->route($isAdmin ? 'employees.index' : 'dashboard')
            ->with('success', 'Employee updated.');
    }

    public function destroy(Employee $employee)
    {
        Gate::authorize('manage-employees');

        // Last-admin guard (Panel Round 2, P4 #3): never delete your
        // own record, and never delete the last admin/super_admin —
        // the system must always have one admin left.
        if ($employee->user && $employee->user->id === auth()->id()) {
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

        // P1 Security: deleting the employee record must not leave an
        // orphan admin login behind — users.employee_id is cleared by
        // the FK (nullOnDelete) but users.role would stay 'admin'/'hr',
        // so the unlinked login would still administer the system.
        // Demote the linked login to plain employee first. (The
        // last-admin guards above already refuse when this person is
        // the last effective admin.)
        $this->demoteLinkedUser($employee);

        // Profile photo: delete the stored file with the record.
        ProfilePhotoService::delete($employee->photo_path);

        $old = $employee->toArray();
        $employee->delete();

        AuditLog::record('employee.deleted', $employee, $old, null);

        return redirect()->route('employees.index')
            ->with('success', 'Employee deleted.');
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

        if (auth()->user()->employee_id !== $employee->id) {
            abort(403, 'You can only view/edit your own record.');
        }
    }

    /**
     * IDOR scope check (EDIT/UPDATE): stricter than view — a
     * Department Manager may NOT edit another employee, even in their
     * own department (view is read-only for them). Only an admin may
     * edit any record; anyone else may edit only their own record.
     */
    protected function authorizeEmployeeEdit(Employee $employee): void
    {
        if (auth()->user()->isAdmin()) {
            return;
        }

        if (auth()->user()->employee_id !== $employee->id) {
            abort(403, 'You can only edit your own record.');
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
     * Profile photo upload / remove (Haroon, 2026-12-04). A plain
     * profile picture — never a fingerprint/biometric image. The
     * file is stored once and the SAME path is written to both the
     * employee record and the linked login, so nav, dashboards and
     * lists all show it; the old file is deleted on replace/remove.
     * Only called after the edit Gate passed (admin, or the employee
     * themself on their own record).
     */
    protected function handlePhoto(Request $request, Employee $employee): void
    {
        if ($request->boolean('remove_photo')) {
            ProfilePhotoService::delete($employee->photo_path);
            $employee->photo_path = null;
            $employee->save();
            $this->syncPhotoToUser($employee, null);

            return;
        }

        if ($request->hasFile('photo')) {
            $path = ProfilePhotoService::store($request->file('photo'), 'employee', $employee->id);
            ProfilePhotoService::delete($employee->photo_path);
            $employee->photo_path = $path;
            $employee->save();
            $this->syncPhotoToUser($employee, $path);
        }
    }

    /** Mirror the employee photo path onto the linked login account. */
    protected function syncPhotoToUser(Employee $employee, ?string $path): void
    {
        $user = $employee->user;
        if ($user === null) {
            return;
        }

        ProfilePhotoService::delete($user->photo_path);
        $user->photo_path = $path;
        $user->save();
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
