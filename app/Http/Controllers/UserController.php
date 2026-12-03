<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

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
            'password' => 'required|string|min:12|confirmed',
            'employee_id' => 'nullable|exists:employees,id|unique:users,employee_id',
            'role' => 'required|in:employee,hr,it,department_manager,admin,super_admin',
        ]);

        // Department Manager (2026-12-03): ONLY super_admin may assign
        // 'department_manager' — same rule as admin.
        if (in_array($data['role'], ['admin', 'super_admin', 'department_manager'], true) && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
        }

        $user = new User();
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->password = Hash::make($data['password']);
        $user->employee_id = $data['employee_id'] ?? null;
        $user->role = $data['role'];
        $user->save();

        $this->syncEmployeeRole($user);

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
            'new_password' => 'nullable|string|min:12|confirmed',
        ]);

        $newRole = $data['role'];
        $isEffectiveAdmin = in_array($user->effectiveRole(), ['admin', 'super_admin'], true);
        $isSelf = $user->id === auth()->id();

        // Only a super_admin may SET a role to admin/super_admin.
        // Department Manager (2026-12-03): 'department_manager' is
        // super_admin-only to assign, same as admin.
        if (in_array($newRole, ['admin', 'super_admin', 'department_manager'], true)
            && $newRole !== $user->role && ! auth()->user()->isSuperAdmin()) {
            return back()->withInput()->withErrors(['role' => 'Only a super_admin can make someone an admin, super_admin or department_manager.']);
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

        AuditLog::record('user.updated', $user, $old, $user->fresh()->toArray());

        return redirect()->route('users.index')
            ->with('success', 'Login account updated: ' . $user->email . '.');
    }

    public function destroy(User $user)
    {
        Gate::authorize('manage-employees');

        if ($user->id === auth()->id()) {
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

        $old = $user->toArray();
        $user->delete();

        AuditLog::record('user.deleted', $user, $old, null);

        return redirect()->route('users.index')
            ->with('success', 'Login account deleted: ' . $old['email'] . '.');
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
}
