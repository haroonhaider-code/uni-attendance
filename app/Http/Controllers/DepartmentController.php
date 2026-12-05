<?php
// Departments (shobay) banane, badalne aur hatane ka controller — sirf Admin/HR.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Database\QueryException;
/**
 * Departments (shobay) banane, badalne aur hatane ka controller — sirf Admin/HR.
 * Har tabdeeli audit hoti hai; jis department mein employee hon woh delete nahi hota.
 */
class DepartmentController extends Controller
{
    /**
     * Departments ki list dikhata hai, har aik ke saath uske employees ki tadad (20 per page).
     */
    public function index()
    {
        Gate::authorize('manage-departments');

        $departments = Department::withCount('employees')->orderBy('name')->paginate(20);

        return view('departments.index', ['departments' => $departments]);
    }
    /**
     * Naya department banane ka form dikhata hai.
     */
    public function create()
    {
        Gate::authorize('manage-departments');

        return view('departments.create');
    }
    /**
     * Naya department banata hai — naam aur code unique hone chahiye.
     */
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
            // Unique rule pehle check karta hai, phir save — beech mein koi aur wahi naam/code
            // daal de to database ka unique index rokta hai; usay 500 ki bajaye seedha
            // samajh mein aane wala duplicate error dikhaya jata hai.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors(['name' => 'A department with this name or code already exists.']);
            }
            throw $e;
        }

        AuditLog::record('department.created', $department, null, $department->toArray());

        return redirect()->route('departments.index')
            ->with('success', 'Department added.');
    }
    /**
     * Department khud dikhane ki bajaye seedha edit page par bhejta hai.
     */
    public function show(Department $department)
    {
        Gate::authorize('manage-departments');

        return redirect()->route('departments.edit', $department);
    }
    /**
     * Department edit karne ka form dikhata hai, saath mein uske employees ki tadad.
     */
    public function edit(Department $department)
    {
        Gate::authorize('manage-departments');

        return view('departments.edit', [
            'department' => $department,
            'employeeCount' => Employee::where('department_id', $department->id)->count(),
        ]);
    }
    /**
     * Department ka naam/code badalta hai — apna purana naam dobara rakhna bhi chalega.
     */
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
    /**
     * Department delete karta hai — lekin sirf tab jab us mein koi employee na ho.
     */
    public function destroy(Department $department)
    {
        Gate::authorize('manage-departments');
        // Jis department mein employee hon, woh delete nahi ho sakta — pehle unhein move karein.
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
