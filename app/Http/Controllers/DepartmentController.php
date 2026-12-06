<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\QueryException;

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

        try {
            $department = Department::create($data);
        } catch (QueryException $e) {
            // Master Report 10: the unique rules above are
            // check-then-act — a concurrent insert with the same name
            // or code still trips the DB unique index as a raw 500.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['name' => 'A department with this name or code already exists.']);
            }
            throw $e;
        }

        AuditLog::record('department.created', $department, null, $department->toArray());

        return redirect()->route('departments.index')
            ->with('success', 'Department added.');
    }

    // Group C fix (2026-12-06): show() used to redirect to edit() —
    // there was no show view at all, so GET /departments/{id} never
    // returned a 200 detail page. This is now a read-only detail view;
    // editing stays on departments.edit.
    public function show(Department $department)
    {
        Gate::authorize('manage-departments');

        return view('departments.show', [
            'department' => $department,
            'employeeCount' => Employee::where('department_id', $department->id)->count(),
            'employees' => Employee::where('department_id', $department->id)->orderBy('name')->get(),
        ]);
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
        try {
            $department->update($data);
        } catch (QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['name' => 'A department with this name or code already exists.']);
            }
            throw $e;
        }

        AuditLog::record('department.updated', $department, $old, $department->fresh()->toArray());

        return redirect()->route('departments.index')
            ->with('success', 'Department updated.');
    }

    public function destroy(Department $department)
    {
        Gate::authorize('manage-departments');

        $count = Employee::where('department_id', $department->id)->count();
        if ($count > 0) {
            return back()->withErrors([
                'department' => "This department has {$count} employee(s) — move them first. The department was not deleted.",
            ]);
        }

        $old = $department->toArray();
        $department->delete();

        AuditLog::record('department.deleted', $department, $old, null);

        return redirect()->route('departments.index')
            ->with('success', 'Department deleted.');
    }
}
