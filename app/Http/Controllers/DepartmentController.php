<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DepartmentController extends Controller
{
    public function index()
    {
        Gate::authorize('manage-departments');

        $departments = Department::withCount('employees')->orderBy('name')->paginate(20);

        return view('departments.index', ['departments' => $departments]);
    }

    public function create()
    {
        Gate::authorize('manage-departments');

        return view('departments.create');
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-departments');

        $data = $request->validate([
            'name' => 'required|string|max:255|unique:departments,name',
            'code' => 'nullable|string|max:50|unique:departments,code',
        ]);

        $department = Department::create($data);

        AuditLog::record('department.created', $department, null, $department->toArray());

        return redirect()->route('departments.index')
            ->with('success', 'Department add ho gaya.');
    }

    public function show(Department $department)
    {
        Gate::authorize('manage-departments');

        return redirect()->route('departments.edit', $department);
    }

    public function edit(Department $department)
    {
        Gate::authorize('manage-departments');

        return view('departments.edit', [
            'department' => $department,
            'employeeCount' => Employee::where('department_id', $department->id)->count(),
        ]);
    }

    public function update(Request $request, Department $department)
    {
        Gate::authorize('manage-departments');

        $data = $request->validate([
            'name' => 'required|string|max:255|unique:departments,name,' . $department->id,
            'code' => 'nullable|string|max:50|unique:departments,code,' . $department->id,
        ]);

        $old = $department->toArray();
        $department->update($data);

        AuditLog::record('department.updated', $department, $old, $department->fresh()->toArray());

        return redirect()->route('departments.index')
            ->with('success', 'Department update ho gaya.');
    }

    public function destroy(Department $department)
    {
        Gate::authorize('manage-departments');

        $count = Employee::where('department_id', $department->id)->count();
        if ($count > 0) {
            return back()->withErrors([
                'department' => "Is department mein {$count} employee(s) hain, pehle unhe move karein. Department delete nahi hua.",
            ]);
        }

        $old = $department->toArray();
        $department->delete();

        AuditLog::record('department.deleted', $department, $old, null);

        return redirect()->route('departments.index')
            ->with('success', 'Department delete ho gaya.');
    }
}
