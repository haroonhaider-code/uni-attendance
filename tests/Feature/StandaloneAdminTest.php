<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Standalone admin / super_admin logins (Haroon, 2026-12-06).
 *
 * Admin and super_admin accounts are standalone — never linked to
 * an employee, so they never get a My Record. Only Haroon's own
 * login is linked (employee 7044) — that is the one exception and
 * must stay untouched. Login is EMAIL-based (there is no username
 * column); "username" here means the login email.
 *
 * - users/create: role admin/super_admin + a link = validation error.
 * - employees/create + edit: admin/super_admin are not offered as
 *   roles and cannot be set server-side either (a record that
 *   already holds one, e.g. 7044, keeps it — its value round-trips
 *   unchanged, it is never demoted by an edit).
 * - DM rule unchanged: DM still needs link + department, fail-closed.
 */
class StandaloneAdminTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $haroon;
    protected Employee $staff;
    protected User $superAdminUser;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        // Haroon's own record — the ONE linked super_admin. Must
        // stay exactly as-is through every test here.
        $this->haroon = Employee::create([
            'employee_id' => '7044',
            'name' => 'Haroon Haider',
            'designation' => 'Assistant, Computing Labs',
            'email' => 'haroon.haider@nu.edu.pk',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->haroon->role = 'super_admin';
        $this->haroon->save();

        $this->staff = Employee::create([
            'employee_id' => '7002',
            'name' => 'Staff User',
            'designation' => 'Assistant',
            'email' => 'staff@uni.local',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->staff->role = 'employee';
        $this->staff->save();

        $this->superAdminUser = User::factory()->create([
            'name' => 'Haroon Haider',
            'email' => 'haroon.haider@nu.edu.pk',
            'employee_id' => $this->haroon->id,
        ]);
        $this->superAdminUser->role = 'super_admin';
        $this->superAdminUser->save();

        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
        ]);
        $this->adminUser->role = 'admin';
        $this->adminUser->save();
    }

    protected function createUserPayload(string $role, ?int $employeeId = null): array
    {
        return [
            'name' => 'New Login',
            'email' => 'new.login@uni.local',
            'password' => 'TempPassword123',
            'password_confirmation' => 'TempPassword123',
            'employee_id' => $employeeId,
            'role' => $role,
        ];
    }

    public function test_super_admin_can_create_standalone_admin_without_link(): void
    {
        $this->actingAs($this->superAdminUser)
            ->post(route('users.store'), $this->createUserPayload('admin'))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'new.login@uni.local',
            'role' => 'admin',
            'employee_id' => null,
        ]);
    }

    public function test_super_admin_can_create_standalone_super_admin_without_link(): void
    {
        $this->actingAs($this->superAdminUser)
            ->post(route('users.store'), $this->createUserPayload('super_admin'))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'new.login@uni.local',
            'role' => 'super_admin',
            'employee_id' => null,
        ]);
    }

    public function test_admin_or_super_admin_with_link_is_rejected(): void
    {
        foreach (['admin', 'super_admin'] as $role) {
            $this->actingAs($this->superAdminUser)
                ->post(route('users.store'), $this->createUserPayload($role, $this->staff->id))
                ->assertSessionHasErrors('employee_id');
        }

        $this->assertDatabaseMissing('users', ['email' => 'new.login@uni.local']);
    }

    public function test_plain_admin_still_cannot_assign_admin_super_admin_or_dm(): void
    {
        foreach (['admin', 'super_admin', 'department_manager'] as $role) {
            $this->actingAs($this->adminUser)
                ->post(route('users.store'), $this->createUserPayload($role))
                ->assertSessionHasErrors('role');
        }

        $this->assertDatabaseMissing('users', ['email' => 'new.login@uni.local']);
    }

    public function test_employee_form_cannot_set_admin_or_super_admin(): void
    {
        $payload = [
            'employee_id' => '7101',
            'name' => 'Sneaky User',
            'email' => 'sneaky@uni.local',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'role' => 'admin',
            'is_active' => true,
        ];

        // Even a super_admin cannot set admin via the employee form.
        $this->actingAs($this->superAdminUser)
            ->post(route('employees.store'), $payload)
            ->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('employees', ['employee_id' => '7101']);

        $payload['role'] = 'super_admin';
        $this->actingAs($this->superAdminUser)
            ->post(route('employees.store'), $payload)
            ->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('employees', ['employee_id' => '7101']);

        // And not by editing an existing record either.
        $this->actingAs($this->superAdminUser)
            ->put(route('employees.update', $this->staff), array_merge($payload, [
                'employee_id' => '7002',
                'name' => 'Staff User',
                'role' => 'admin',
            ]))
            ->assertSessionHasErrors('role');
        $this->assertSame('employee', $this->staff->fresh()->role);
    }

    public function test_employee_create_form_offers_no_admin_or_super_admin_option(): void
    {
        $this->actingAs($this->superAdminUser)->get(route('employees.create'))
            ->assertOk()
            ->assertDontSee('value="admin"', false)
            ->assertDontSee('value="super_admin"', false)
            ->assertSee('value="department_manager"', false);
    }

    public function test_haroon_record_7044_stays_super_admin_through_an_edit(): void
    {
        // Super_admin opens 7044's edit page: the role shows as a
        // disabled note, not as a selectable option — exactly one
        // super_admin <option> exists and it is the disabled one;
        // no admin option exists at all.
        $response = $this->actingAs($this->superAdminUser)->get(route('employees.edit', $this->haroon));
        $response->assertOk();
        $content = $response->getContent();
        $this->assertSame(1, substr_count($content, '<option value="super_admin"'));
        $this->assertStringContainsString('<option value="super_admin" selected disabled>', $content);
        $this->assertStringNotContainsString('value="admin"', $content);
        $this->assertStringContainsString('Super Admin (standalone admin account', $content);

        // …and saving an ordinary change keeps the role exactly.
        $this->actingAs($this->superAdminUser)
            ->put(route('employees.update', $this->haroon), [
                'employee_id' => '7044',
                'name' => 'Haroon Haider',
                'designation' => 'Assistant, Computing Labs',
                'email' => 'haroon.haider@nu.edu.pk',
                'department_id' => $this->dept->id,
                'shift_id' => $this->shift->id,
                'role' => 'super_admin',
                'is_active' => true,
            ])
            ->assertRedirect(route('employees.index'));

        $this->assertSame('super_admin', $this->haroon->fresh()->role);
        $this->assertSame('super_admin', $this->superAdminUser->fresh()->role);
    }

    public function test_dm_still_requires_link_and_department(): void
    {
        // No link at all.
        $this->actingAs($this->superAdminUser)
            ->post(route('users.store'), $this->createUserPayload('department_manager'))
            ->assertSessionHasErrors('employee_id');
        $this->assertDatabaseMissing('users', ['email' => 'new.login@uni.local']);

        // Linked to an employee with no department.
        $noDept = Employee::create([
            'employee_id' => '7100',
            'name' => 'No Dept',
            'email' => 'nodept@uni.local',
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $noDept->role = 'employee';
        $noDept->save();

        $this->actingAs($this->superAdminUser)
            ->post(route('users.store'), $this->createUserPayload('department_manager', $noDept->id))
            ->assertSessionHasErrors('employee_id');
        $this->assertDatabaseMissing('users', ['email' => 'new.login@uni.local']);
    }
}
