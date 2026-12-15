<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\UserPermission;
use App\Support\LikeSearch;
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

    /**
     * Department Directory (Haroon, 2026-12-06): READ-ONLY accordion
     * of photo cards - separate from departments.index on purpose.
     * Management (create/edit/delete) stays behind
     * manage-departments on the Departments page; this page has no
     * Edit/Delete buttons at all. Scoping (the gate only opens the
     * door): admin / HR and per-user-grant holders see ALL
     * departments; a Head (real or acting) sees only the departments
     * they head - another department's cards never render.
     * Employees are eager-loaded with their linked login (photoUrl()
     * falls back to it), so there is no N+1.
     */
    public function directory()
    {
        Gate::authorize('view-department-cards');

        $user = auth()->user();
        $query = Department::with(['employees' => fn ($q) => $q->orderBy('name')->with('user')])
            ->withCount('employees')
            ->orderBy('name');

        $seesAll = $user->isAdmin() || $user->isHr()
            || UserPermission::isGranted((int) $user->id, 'view-department-cards');
        if (! $seesAll) {
            $query->whereIn('id', $user->headDepartmentIds());
        }

        return view('departments.directory', ['departments' => $query->get()]);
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
            // check-then-act - a concurrent insert with the same name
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

    // Group C fix (2026-12-06): show() used to redirect to edit() -
    // there was no show view at all, so GET /departments/{id} never
    // returned a 200 detail page. This is now a read-only detail view;
    // editing stays on departments.edit.
    public function show(Request $request, Department $department)
    {
        Gate::authorize('manage-departments');

        // F6: paginated + name search - the old get() loaded every
        // employee in the department at once.
        $search = $request->input('search');
        // Q7 (security audit 2026-12-08): LIKE wildcard escape -
        // `%` ya `_` search mein aaye to woh wildcard na banein.
        // $search khud view ko waisa hi jata hai jaisa user ne
        // likha, query mein sirf $likeSearch istemal hota hai.
        $likeSearch = LikeSearch::pattern((string) $search);

        return view('departments.show', [
            'department' => $department,
            'employeeCount' => Employee::where('department_id', $department->id)->count(),
            'employees' => Employee::where('department_id', $department->id)
                ->when($search, fn ($query) => $query->where(function ($q) use ($likeSearch) {
                    $q->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch])
                        ->orWhereRaw("LOWER(employee_id) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch]);
                }))
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString(),
            'search' => $search,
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
                'department' => "This department has {$count} employee(s) - move them first. The department was not deleted.",
            ]);
        }

        $old = $department->toArray();
        $department->delete();

        AuditLog::record('department.deleted', $department, $old, null);

        return redirect()->route('departments.index')
            ->with('success', 'Department deleted.');
    }
}
