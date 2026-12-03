<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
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
     * Sync the linked login account's Gate role (users.role) with the
     * HR role on the employee record. users.role is the Gate authority;
     * Employee.role is the HR record — they must not drift apart.
     */
    protected function syncLinkedUserRole(Employee $employee): void
    {
        $user = $employee->user;
        if ($user && $user->role !== $employee->role) {
            $user->update(['role' => $employee->role]);
        }
    }
}
