<?php

namespace Tests\Feature;

use App\Models\Delegation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\RolePermission;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Department Directory (Haroon, 2026-12-06): expandable department
 * rows with employee photo cards (photo, name, employee ID; click
 * opens the record). Read-only — no Edit/Delete anywhere.
 *
 * Access (Haroon, 2026-12-06 17:45): Head (own department only),
 * HR (all), admin/super_admin (all), plus a per-user tick from
 * super_admin for anyone (all departments). New permission
 * `view-department-cards`: role-level toggle for department_manager
 * (default ON) on the Role Rights page, per-user checklist for
 * employee / it. Management (create/edit/delete) stays admin-only
 * on the Departments page.
 */
class DepartmentDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected Department $labs;
    protected Department $it;
    protected Department $empty;
    protected Shift $shift;
    protected Employee $labsEmployee;
    protected Employee $itEmployee;
    protected Employee $managerEmployee;
    protected Employee $hrEmployee;
    protected Employee $itEmployee2;
    protected User $adminUser;
    protected User $managerUser;
    protected User $hrUser;
    protected User $itUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->labs = Department::create(['name' => 'Computing Labs']);
        $this->it = Department::create(['name' => 'IT Services']);
        $this->empty = Department::create(['name' => 'Empty Department']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->labsEmployee = $this->makeEmployee('7002', 'Labs Person', $this->labs);
        $this->itEmployee = $this->makeEmployee('7003', 'IT Person', $this->it);
        $this->managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->it);
        $this->managerEmployee->role = 'department_manager';
        $this->managerEmployee->save();
        $this->hrEmployee = $this->makeEmployee('7005', 'HR User', $this->labs);
        $this->itEmployee2 = $this->makeEmployee('7006', 'IT User', $this->labs);

        $this->adminUser = $this->makeUser('admin@uni.local', null, 'admin');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
        $this->hrUser = $this->makeUser('hr@uni.local', $this->hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $this->itEmployee2, 'it');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->labsEmployee, 'employee');
    }

    protected function makeEmployee(string $code, string $name, Department $dept): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'email' => strtolower(str_replace(' ', '.', $name)).'@uni.local',
            'department_id' => $dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        return $employee->fresh();
    }

    protected function makeUser(string $email, ?Employee $employee, string $role): User
    {
        $user = User::factory()->create([
            'name' => $employee?->name ?? 'Admin User',
            'email' => $email,
            'employee_id' => $employee?->id,
        ]);
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    public function test_admin_and_hr_see_all_departments_with_cards(): void
    {
        foreach ([$this->adminUser, $this->hrUser] as $user) {
            $this->actingAs($user)->get(route('departments.directory'))
                ->assertOk()
                ->assertSee('Computing Labs')
                ->assertSee('IT Services')
                ->assertSee('Labs Person')
                ->assertSee('7002')
                ->assertSee('IT Person')
                ->assertSee('7003')
                ->assertSee('No employees in this department yet')
                ->assertSee(route('employees.show', $this->labsEmployee), false)
                // Read-only: no management buttons anywhere.
                ->assertDontSee('Edit', false)
                ->assertDontSee('Delete', false);
        }
    }

    public function test_head_sees_only_their_own_department(): void
    {
        $this->actingAs($this->managerUser)->get(route('departments.directory'))
            ->assertOk()
            ->assertSee('IT Services')
            ->assertSee('IT Person')
            ->assertDontSee('Computing Labs')
            ->assertDontSee('Labs Person')
            ->assertDontSee('No employees in this department yet');
    }

    public function test_employee_without_grant_gets_403(): void
    {
        $this->actingAs($this->staffUser)->get(route('departments.directory'))->assertForbidden();
        $this->actingAs($this->itUser)->get(route('departments.directory'))->assertForbidden();
    }

    public function test_per_user_grant_opens_all_departments_and_untick_removes_it(): void
    {
        UserPermission::setGrants($this->staffUser->id, 'employee', ['view-department-cards' => true]);

        $this->actingAs($this->staffUser)->get(route('departments.directory'))
            ->assertOk()
            ->assertSee('Computing Labs')
            ->assertSee('IT Services')
            ->assertSee('Labs Person')
            ->assertSee('IT Person');

        UserPermission::setGrants($this->staffUser->id, 'employee', ['view-department-cards' => false]);
        $this->actingAs($this->staffUser)->get(route('departments.directory'))->assertForbidden();
    }

    public function test_it_user_with_grant_sees_all_departments(): void
    {
        UserPermission::setGrants($this->itUser->id, 'it', ['view-department-cards' => true]);

        $this->actingAs($this->itUser)->get(route('departments.directory'))
            ->assertOk()
            ->assertSee('Computing Labs')
            ->assertSee('IT Services');
    }

    public function test_role_toggle_off_removes_head_access(): void
    {
        RolePermission::setGrants('department_manager', ['view-department-cards' => false]);

        $this->actingAs($this->managerUser)->get(route('departments.directory'))->assertForbidden();
    }

    public function test_acting_head_sees_only_the_delegated_department(): void
    {
        Delegation::grant($this->staffUser, $this->it, now()->addWeek()->toDateString(), $this->adminUser);

        // (The acting head's own name, 'Labs Person', still shows in
        // the nav profile dropdown — that is their own login name, not
        // a Labs card. Check the card link instead.)
        $this->actingAs($this->staffUser)->get(route('departments.directory'))
            ->assertOk()
            ->assertSee('IT Services')
            ->assertSee('IT Person')
            ->assertDontSee('Computing Labs')
            ->assertDontSee(route('employees.show', $this->labsEmployee), false);
    }

    public function test_directory_link_shows_only_to_those_with_access(): void
    {
        $this->actingAs($this->managerUser)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Department Directory');

        $this->actingAs($this->staffUser)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Department Directory');
    }

    public function test_department_row_shows_the_employee_count(): void
    {
        $this->actingAs($this->adminUser)->get(route('departments.directory'))
            ->assertOk()
            ->assertSee('2 employees')
            ->assertSee('0 employees');
    }
}
