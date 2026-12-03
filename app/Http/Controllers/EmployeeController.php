<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage-employees');

        $search = $request->input('search');

        $employees = Employee::with(['department', 'shift'])
            ->when($search, function ($query) use ($search) {
                $query->where('name', 'like', '%' . $search . '%')
                    ->orWhere('employee_id', 'like', '%' . $search . '%');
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
            'role' => 'required|in:employee,admin,super_admin',
            'is_active' => 'nullable|boolean',
        ]);

        $data['campus'] = $data['campus'] ?? 'CFD Campus';
        $data['is_active'] = $request->boolean('is_active');

        // Role changes only by super_admin (Panel Round 3) — see
        // authorizeRoleChange() below (bootstrap: first super_admin).
        $this->authorizeRoleChange($data['role'], null);

        $employee = Employee::create($data);

        $this->syncLinkedUserRole($employee);

        AuditLog::record('employee.created', $employee, null, $employee->toArray());

        return redirect()->route('employees.index')
            ->with('success', 'Employee add ho gaya.');
    }

    public function show(Employee $employee)
    {
        $this->authorizeEmployeeAccess($employee);

        return redirect()->route('employees.edit', $employee);
    }

    public function edit(Employee $employee)
    {
        $this->authorizeEmployeeAccess($employee);

        return view('employees.edit', [
            'employee' => $employee,
            'departments' => Department::orderBy('name')->get(),
            'shifts' => Shift::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Employee $employee)
    {
        $this->authorizeEmployeeAccess($employee);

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
            'role' => ($isAdmin ? 'required' : 'nullable') . '|in:employee,admin,super_admin',
            'is_active' => 'nullable|boolean',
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
        } else {
            $data['is_active'] = $request->boolean('is_active');
        }

        $data['campus'] = $data['campus'] ?? 'CFD Campus';

        // Role guards (Panel Round 3): role changes only by super_admin;
        // nobody changes their OWN role to/from super_admin; the last
        // super_admin cannot be demoted.
        $this->authorizeRoleChange($data['role'], $employee->role);
        $isOwnRecord = auth()->user()->employee_id === $employee->id;
        if ($isOwnRecord && $data['role'] !== $employee->role
            && ($employee->role === 'super_admin' || $data['role'] === 'super_admin')) {
            abort(403, 'Aap apni khud ki role super_admin se/to nahi badal sakte.');
        }
        if ($employee->role === 'super_admin' && $data['role'] !== 'super_admin'
            && User::countSuperAdmins() <= 1) {
            return back()->withInput()->withErrors([
                'role' => 'Aakhri super_admin ki role nahi badli ja sakti — pehle kisi aur ko super_admin banayein.',
            ]);
        }

        $old = $employee->toArray();
        $employee->update($data);

        $this->syncLinkedUserRole($employee);

        AuditLog::record('employee.updated', $employee, $old, $employee->fresh()->toArray());

        return redirect()->route($isAdmin ? 'employees.index' : 'dashboard')
            ->with('success', 'Employee update ho gaya.');
    }

    public function destroy(Employee $employee)
    {
        Gate::authorize('manage-employees');

        $user = auth()->user();

        // Panel Round 3 — last-admin guards: nobody deletes their own
        // record, the last super_admin can never be deleted, and an
        // admin/super_admin record is deleted only by a super_admin.
        // The linked login account counts too: a super_admin may carry
        // the role on users.role even when Employee.role is lower
        // (effectiveRole() takes the higher of the two).
        $linkedIsSuperAdmin = $employee->user && $employee->user->isSuperAdmin();
        $linkedIsAdmin = $employee->user && $employee->user->isAdmin();
        if ($user->employee_id === $employee->id) {
            return back()->withErrors([
                'employee' => 'Aap apna khud ka record delete nahi kar sakte.',
            ]);
        }
        if (($employee->role === 'super_admin' || $linkedIsSuperAdmin) && User::countSuperAdmins() <= 1) {
            return back()->withErrors([
                'employee' => 'Aakhri super_admin delete nahi ho sakta — pehle kisi aur ko super_admin banayein.',
            ]);
        }
        if ((in_array($employee->role, ['admin', 'super_admin'], true) || $linkedIsAdmin) && ! $user->isSuperAdmin()) {
            abort(403, 'Admin/super_admin ka record sirf super_admin delete kar sakta hai.');
        }

        $old = $employee->toArray();
        $employee->delete();

        AuditLog::record('employee.deleted', $employee, $old, null);

        return redirect()->route('employees.index')
            ->with('success', 'Employee delete ho gaya.');
    }

    /**
     * IDOR scope check: admin may open any record; a non-admin may open
     * only their own linked employee record, otherwise 403.
     */
    protected function authorizeEmployeeAccess(Employee $employee): void
    {
        if (auth()->user()->isAdmin()) {
            return;
        }

        if (auth()->user()->employee_id !== $employee->id) {
            abort(403, 'Aap sirf apna record dekh/edit kar sakte hain.');
        }
    }

    /**
     * Role changes only by super_admin (Panel Round 3). $oldRole is null
     * when a new employee is created. Bootstrap exception: while NO
     * super_admin exists yet in the whole system, an admin may create
     * the FIRST super_admin — otherwise nobody could ever become one.
     * Creating a plain employee (role=employee) needs no privilege.
     */
    protected function authorizeRoleChange(string $newRole, ?string $oldRole): void
    {
        if ($newRole === $oldRole) {
            return;
        }
        if ($oldRole === null && $newRole === 'employee') {
            return;
        }

        $user = auth()->user();
        if ($user->isSuperAdmin()) {
            return;
        }
        if ($newRole === 'super_admin' && User::countSuperAdmins() === 0) {
            return;
        }

        abort(403, 'Role sirf super_admin badal sakta hai.');
    }

    /**
     * Sync the linked login account's Gate role (users.role) with the
     * HR role on the employee record. users.role is the Gate authority;
     * Employee.role is the HR record — they must not drift apart.
     * Explicit assignment (users.role is NOT $fillable any more — see
     * User.php — so a mass-assignment update would silently drop it).
     */
    protected function syncLinkedUserRole(Employee $employee): void
    {
        $user = $employee->user;
        if ($user && $user->role !== $employee->role) {
            $user->role = $employee->role;
            $user->save();
        }
    }
}
