<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Scoping of the three lists a toggle holder can open (review
 * 2026-12-07: H-2 employees, H-3 leave balances, H-4 audit log).
 *
 * What these tests prove: a viewer who reaches a list only through
 * the role toggle / a per-user grant sees ONLY their own row (or
 * their own department, for a Head) - never the whole list.
 *
 * What they do NOT prove: the gate itself (who may open the page at
 * all lives in AppServiceProvider and is covered by the gate tests),
 * or the Admin/HR full view (covered by the existing role tests).
 * A toggle is granted here with UserPermission::setGrants, the same
 * call the Role Rights page makes.
 */
class ScopingListsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected Employee $labsEmployee;
    protected Employee $itEmployee;
    protected Employee $otherEmployee;
    protected Employee $managerEmployee;
    protected Employee $adminEmployee;
    protected User $labsUser;
    protected User $itUser;
    protected User $managerUser;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptIt = Department::create(['name' => 'IT Services']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->labsEmployee = $this->makeEmployee('7002', 'Labs Employee', $this->deptLabs, 'labs@uni.local');
        $this->itEmployee = $this->makeEmployee('7006', 'IT Employee', $this->deptLabs, 'it@uni.local');
        $this->otherEmployee = $this->makeEmployee('7003', 'Other Employee', $this->deptIt, 'other@uni.local');
        $this->managerEmployee = $this->makeEmployee('7004', 'IT Manager', $this->deptIt, 'manager@uni.local');
        $this->managerEmployee->role = 'department_manager';
        $this->managerEmployee->save();
        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs, 'admin@uni.local');

        $this->labsUser = $this->makeUser('labs@uni.local', $this->labsEmployee, 'employee');
        $this->itUser = $this->makeUser('it@uni.local', $this->itEmployee, 'it');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'admin');
    }

    protected function makeEmployee(string $code, string $name, Department $dept, ?string $email = null): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'email' => $email,
            'department_id' => $dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        return $employee->fresh();
    }

    protected function makeUser(string $email, Employee $employee, string $role): User
    {
        $user = User::factory()->create([
            'name' => $employee->name,
            'email' => $email,
            'employee_id' => $employee->id,
        ]);
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    /** H-2: an IT viewer with the toggle sees only their own row. */
    public function test_it_user_with_toggle_sees_only_own_row_on_employees_list(): void
    {
        UserPermission::setGrants($this->itUser->id, 'it', ['view-department-employees' => true]);

        $this->actingAs($this->itUser)
            ->get(route('employees.index'))
            ->assertOk()
            ->assertSee('Showing 1 of 1 employees')
            ->assertSee('IT Employee')
            ->assertSee('ID 7006')
            ->assertDontSee('Labs Employee')
            ->assertDontSee('Other Employee')
            ->assertDontSee('IT Manager')
            ->assertDontSee('Admin User')
            ->assertDontSee('IT Services');
    }

    /** H-2 guard: an admin still sees the whole directory. */
    public function test_admin_still_sees_all_employees(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('employees.index'))
            ->assertOk()
            ->assertSee('Showing 5 of 5 employees')
            ->assertSee('Labs Employee')
            ->assertSee('Other Employee')
            ->assertSee('IT Manager');
    }

    /** H-2 guard: a Head still sees only their own department. */
    public function test_department_manager_still_sees_only_own_department(): void
    {
        $this->actingAs($this->managerUser)
            ->get(route('employees.index'))
            ->assertOk()
            ->assertSee('Showing 2 of 2 employees')
            ->assertSee('Other Employee')
            ->assertSee('IT Manager')
            ->assertDontSee('Labs Employee')
            ->assertDontSee('IT Employee');
    }

    /** H-3: an IT viewer with the toggle sees only their own balances. */
    public function test_it_user_with_toggle_sees_only_own_row_on_leave_balances(): void
    {
        UserPermission::setGrants($this->itUser->id, 'it', ['view-leave-balances' => true]);

        $this->actingAs($this->itUser)
            ->get(route('leave-balances.index'))
            ->assertOk()
            ->assertSee('IT Employee')
            ->assertSee('ID 7006')
            ->assertDontSee('Labs Employee')
            ->assertDontSee('Other Employee')
            ->assertDontSee('IT Manager')
            ->assertDontSee('Admin User');
    }

    /** H-3 guard: an admin still sees every balance. */
    public function test_admin_still_sees_all_leave_balances(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('leave-balances.index'))
            ->assertOk()
            ->assertSee('Labs Employee')
            ->assertSee('Other Employee')
            ->assertSee('IT Manager');
    }

    /** H-4: a plain employee with the toggle sees only rows about themself. */
    public function test_employee_with_toggle_sees_only_own_rows_in_audit_log(): void
    {
        UserPermission::setGrants($this->labsUser->id, 'employee', ['view-audit-log' => true]);

        AuditLog::record('employee.updated', $this->otherEmployee, ['name' => 'Old'], ['name' => 'Other Employee']);
        AuditLog::record('employee.updated', $this->labsEmployee, ['name' => 'Old'], ['name' => 'Labs Employee']);

        $this->actingAs($this->labsUser)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('Labs Employee')
            ->assertDontSee('Other Employee')
            ->assertDontSee('IT Manager');

        // The CSV export carries the same scope, and the export
        // itself is audit-logged (M-14a).
        $csv = $this->actingAs($this->labsUser)
            ->get(route('audit-logs.csv'))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Labs Employee', $csv);
        $this->assertStringNotContainsString('Other Employee', $csv);
        $this->assertDatabaseHas('audit_logs', ['action' => 'audit-log.exported']);
    }

    /** H-4: a Head with the toggle sees only their own department. */
    public function test_head_with_toggle_sees_only_own_department_in_audit_log(): void
    {
        UserPermission::setGrants($this->managerUser->id, 'department_manager', ['view-audit-log' => true]);

        AuditLog::record('employee.updated', $this->labsEmployee, ['name' => 'Old'], ['name' => 'Labs Employee']);
        AuditLog::record('employee.updated', $this->otherEmployee, ['name' => 'Old'], ['name' => 'Other Employee']);
        AuditLog::record('employee.updated', $this->managerEmployee, ['name' => 'Old'], ['name' => 'IT Manager']);

        $this->actingAs($this->managerUser)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('Other Employee')
            ->assertSee('IT Manager')
            ->assertDontSee('Labs Employee');
    }

    /** H-4 guard: an admin still sees the whole trail. */
    public function test_admin_still_sees_whole_audit_log(): void
    {
        AuditLog::record('employee.updated', $this->labsEmployee, ['name' => 'Old'], ['name' => 'Labs Employee']);
        AuditLog::record('employee.updated', $this->otherEmployee, ['name' => 'Old'], ['name' => 'Other Employee']);

        $this->actingAs($this->adminUser)
            ->get(route('audit-logs.index'))
            ->assertOk()
            ->assertSee('Labs Employee')
            ->assertSee('Other Employee');
    }
}
