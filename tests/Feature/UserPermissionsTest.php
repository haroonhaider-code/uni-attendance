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
 * Per-user rights checklist (Haroon, 2026-12-06): extra rights for
 * ONE user, on the user edit page, super_admin only.
 *
 * Conventions copied from RouteGateCoverageTest: RefreshDatabase
 * (phpunit.xml SQLite in-memory), actingAs() per role, makeEmployee()
 * / makeUser() helpers (role is NOT mass-assignable — explicit
 * assignment only). The checklist form posts EVERY key for the
 * target's role (hidden 0 + checkbox 1) — tests post full sets via
 * checklistGrants(), never a single key.
 */
class UserPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Department $deptSecurity;
    protected Shift $shift;
    protected Employee $managerEmployee;
    protected Employee $staffEmployee;
    protected Employee $otherStaffEmployee;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $hrUser;
    protected User $itUser;
    protected User $itUser2;
    protected User $managerUser;
    protected User $staffUser;
    protected User $otherStaffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptIt = Department::create(['name' => 'IT Services']);
        $this->deptSecurity = Department::create(['name' => 'Security']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User', $this->deptLabs);
        $hrEmployee = $this->makeEmployee('7005', 'HR User', $this->deptLabs);
        $itEmployee = $this->makeEmployee('7006', 'IT User', $this->deptLabs);
        $itEmployee2 = $this->makeEmployee('7008', 'IT User Two', $this->deptLabs);
        $this->managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->deptIt);
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);
        $this->otherStaffEmployee = $this->makeEmployee('7003', 'Other Staff User', $this->deptIt);

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superAdminEmployee, 'super_admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
        $this->itUser2 = $this->makeUser('it2@uni.local', $itEmployee2, 'it');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
        $this->otherStaffUser = $this->makeUser('otherstaff@uni.local', $this->otherStaffEmployee, 'employee');
    }

    protected function makeEmployee(string $code, string $name, Department $dept): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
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

    /** Full checklist set for a user: all keys false, overrides applied. */
    protected function checklistGrants(User $user, array $overrides = []): array
    {
        $grants = [];
        foreach (UserPermission::checklistFor($user->effectiveRole()) as $permission => $meta) {
            $grants[$permission] = '0';
        }

        return array_merge($grants, $overrides);
    }

    protected function saveChecklist(User $target, array $overrides = []): void
    {
        $this->actingAs($this->superAdminUser)
            ->post(route('users.permissions.update', $target), [
                'permissions' => $this->checklistGrants($target, $overrides),
            ])->assertRedirect();
    }

    // -----------------------------------------------------------------
    // Checklist visibility
    // -----------------------------------------------------------------

    public function test_super_admin_sees_checklist_on_it_edit_page(): void
    {
        $this->actingAs($this->superAdminUser)
            ->get(route('users.edit', $this->itUser))
            ->assertOk()
            ->assertSee('Extra Rights (per user)')
            ->assertSee('Reset passwords');
    }

    public function test_super_admin_sees_empty_checklist_note_on_hr_edit_page(): void
    {
        // HR already holds every grantable right — UX finding C24
        // collapses the section to a single line for HR targets
        // (no heading, no checklist) by design.
        $this->actingAs($this->superAdminUser)
            ->get(route('users.edit', $this->hrUser))
            ->assertOk()
            ->assertDontSee('Extra Rights (per user)')
            ->assertSee('No extra rights available — HR already holds them all.');
    }

    public function test_admin_and_super_admin_targets_show_no_checklist(): void
    {
        $this->actingAs($this->superAdminUser)
            ->get(route('users.edit', $this->adminUser))
            ->assertOk()
            ->assertDontSee('Extra Rights (per user)');
        $this->actingAs($this->superAdminUser)
            ->get(route('users.edit', $this->superAdminUser))
            ->assertOk()
            ->assertDontSee('Extra Rights (per user)');
    }

    public function test_plain_admin_never_sees_the_checklist(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('users.edit', $this->itUser))
            ->assertOk()
            ->assertDontSee('Extra Rights (per user)');
    }

    // -----------------------------------------------------------------
    // Grants work per user, and only for that user
    // -----------------------------------------------------------------

    public function test_it_user_with_reports_grant_can_open_daily_report(): void
    {
        $this->saveChecklist($this->itUser, ['view-reports' => '1']);

        $this->actingAs($this->itUser)->get(route('reports.daily'))->assertOk();
        // Monthly stays 403 — view-payroll excludes IT.
        $this->actingAs($this->itUser)->get(route('reports.monthly'))->assertForbidden();
    }

    public function test_it_user_without_grant_gets_403_on_daily_report(): void
    {
        $this->actingAs($this->itUser)->get(route('reports.daily'))->assertForbidden();
    }

    public function test_grant_does_not_leak_to_other_it_users(): void
    {
        $this->saveChecklist($this->itUser, ['view-reports' => '1']);

        $this->actingAs($this->itUser)->get(route('reports.daily'))->assertOk();
        $this->actingAs($this->itUser2)->get(route('reports.daily'))->assertForbidden();
    }

    public function test_revoking_a_grant_removes_the_right_immediately(): void
    {
        $this->saveChecklist($this->itUser, ['view-reports' => '1']);
        $this->actingAs($this->itUser)->get(route('reports.daily'))->assertOk();

        $this->saveChecklist($this->itUser, ['view-reports' => '0']);
        $this->actingAs($this->itUser)->get(route('reports.daily'))->assertForbidden();
        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $this->itUser->id, 'permission' => 'view-reports', 'granted' => false,
        ]);
    }

    public function test_employee_user_grant_works(): void
    {
        $this->saveChecklist($this->staffUser, ['view-reports' => '1']);

        $this->actingAs($this->staffUser)->get(route('reports.daily'))->assertOk();
        // The other employee is unaffected.
        $this->actingAs($this->otherStaffUser)->get(route('reports.daily'))->assertForbidden();
    }

    public function test_hr_user_grant_changes_nothing_they_already_hold(): void
    {
        // HR already opens the daily report with no grant at all.
        $this->actingAs($this->hrUser)->get(route('reports.daily'))->assertOk();
        $this->actingAs($this->hrUser)->get(route('employees.index'))->assertOk();
        $this->actingAs($this->hrUser)->get(route('leave-balances.index'))->assertOk();
        $this->actingAs($this->hrUser)->get(route('audit-logs.index'))->assertOk();
    }

    public function test_employees_list_grant_is_read_only(): void
    {
        $this->saveChecklist($this->itUser, ['view-department-employees' => '1']);

        $this->actingAs($this->itUser)->get(route('employees.index'))
            ->assertOk()
            ->assertDontSee('Add Employee');
        $this->actingAs($this->itUser)->post(route('employees.store'), [])->assertForbidden();
    }

    public function test_dm_holidays_link_grant(): void
    {
        // Without the grant the DM sees no Holidays link.
        $this->actingAs($this->managerUser)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('holidays.index'));

        $this->saveChecklist($this->managerUser, ['view-holidays-nav' => '1']);

        $this->actingAs($this->managerUser)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('holidays.index'));
    }

    public function test_dm_leave_balances_and_audit_log_grants(): void
    {
        $this->saveChecklist($this->managerUser, [
            'view-leave-balances' => '1',
            'view-audit-log' => '1',
        ]);

        $this->actingAs($this->managerUser)->get(route('leave-balances.index'))->assertOk();
        $this->actingAs($this->managerUser)->get(route('audit-logs.index'))->assertOk();
    }

    // -----------------------------------------------------------------
    // Saving is super_admin only + audited
    // -----------------------------------------------------------------

    public function test_non_super_admin_cannot_change_grants(): void
    {
        foreach ([$this->adminUser, $this->itUser, $this->managerUser] as $actor) {
            $this->actingAs($actor)
                ->post(route('users.permissions.update', $this->itUser), [
                    'permissions' => $this->checklistGrants($this->itUser, ['view-reports' => '1']),
                ])->assertForbidden();
        }
        $this->assertDatabaseCount('user_permissions', 0);
    }

    public function test_grant_save_writes_rows_and_audit_log(): void
    {
        $this->saveChecklist($this->itUser, ['view-reports' => '1']);

        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $this->itUser->id, 'permission' => 'view-reports', 'granted' => true,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user_permissions.updated']);
        $entry = AuditLog::where('action', 'user_permissions.updated')->firstOrFail();
        $this->assertSame($this->superAdminUser->id, (int) $entry->user_id);
        $this->assertSame((int) $this->itUser->id, (int) $entry->auditable_id);
    }

    public function test_tampered_permission_key_is_ignored(): void
    {
        $this->actingAs($this->superAdminUser)
            ->post(route('users.permissions.update', $this->itUser), [
                'permissions' => array_merge(
                    $this->checklistGrants($this->itUser),
                    ['manage-employees' => '1', 'approve-leaves' => '1']
                ),
            ])->assertRedirect();

        $this->assertDatabaseMissing('user_permissions', [
            'user_id' => $this->itUser->id, 'permission' => 'manage-employees',
        ]);
        $this->assertDatabaseMissing('user_permissions', [
            'user_id' => $this->itUser->id, 'permission' => 'approve-leaves',
        ]);
    }

    public function test_users_list_shows_extra_rights_tag(): void
    {
        $this->saveChecklist($this->itUser, ['view-reports' => '1']);

        $this->actingAs($this->superAdminUser)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('extra rights');
    }
}
