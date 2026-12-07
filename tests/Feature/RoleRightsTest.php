<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\RolePermission;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Role Rights page (Haroon, 2026-12-06, Phase 1 + Phase 2):
 * role-level toggles for department_manager / hr / it / employee.
 *
 * Conventions copied from RouteGateCoverageTest: RefreshDatabase
 * (phpunit.xml SQLite in-memory), actingAs() per role, makeEmployee()
 * / makeUser() helpers (role is NOT mass-assignable - explicit
 * assignment only).
 *
 * The page's form posts EVERY toggle for the role (hidden 0 +
 * checkbox 1, like the email-settings toggles) - so these tests
 * post full grant sets via roleGrants(), never a single key, or
 * the missing keys would flip OFF.
 */
class RoleRightsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Department $deptSecurity;
    protected Shift $shift;
    protected Shift $altShift;
    protected Shift $secDayShift;
    protected Employee $managerEmployee;
    protected Employee $staffEmployee;
    protected Employee $otherStaffEmployee;
    protected Employee $securityHeadEmployee;
    protected Employee $guardEmployee;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $hrUser;
    protected User $itUser;
    protected User $managerUser;
    protected User $staffUser;
    protected User $otherStaffUser;
    protected User $securityHeadUser;
    protected User $guardUser;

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
        $this->altShift = Shift::create([
            'name' => 'Evening Shift',
            'start_time' => '14:00', 'late_time' => '15:00',
            'min_exit_time' => '18:00', 'end_time' => '22:00',
        ]);
        $this->secDayShift = Shift::create([
            'name' => 'Security Day Shift',
            'start_time' => '08:00', 'late_time' => '08:30',
            'min_exit_time' => '12:00', 'end_time' => '16:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User', $this->deptLabs);
        $hrEmployee = $this->makeEmployee('7005', 'HR User', $this->deptLabs);
        $itEmployee = $this->makeEmployee('7006', 'IT User', $this->deptLabs);
        $this->managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->deptIt);
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);
        $this->otherStaffEmployee = $this->makeEmployee('7003', 'Other Staff User', $this->deptIt);
        $this->securityHeadEmployee = $this->makeEmployee('7010', 'Security Head', $this->deptSecurity);
        $this->securityHeadEmployee->role = 'department_manager';
        $this->securityHeadEmployee->save();
        $this->guardEmployee = $this->makeEmployee('7011', 'Guard One', $this->deptSecurity);
        $this->guardEmployee->shift_id = $this->secDayShift->id;
        $this->guardEmployee->save();

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superAdminEmployee, 'super_admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
        $this->otherStaffUser = $this->makeUser('otherstaff@uni.local', $this->otherStaffEmployee, 'employee');
        $this->securityHeadUser = $this->makeUser('sechead@uni.local', $this->securityHeadEmployee, 'department_manager');
        $this->guardUser = $this->makeUser('guard@uni.local', $this->guardEmployee, 'employee');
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

    protected function pendingLeave(Employee $employee, string $from, string $to): Leave
    {
        return Leave::create([
            'employee_id' => $employee->id,
            'type' => 'casual',
            'from_date' => $from,
            'to_date' => $to,
            'reason' => 'Test leave',
            'status' => 'pending',
            'half_day' => false,
        ]);
    }

    protected function fileCorrection(User $filer, Employee $target, string $date): \App\Models\PunchCorrectionRequest
    {
        $this->actingAs($filer)->post(route('punch-corrections.store'), [
            'employee_id' => $target->id,
            'date' => $date,
            'claimed_in' => '09:00',
            'reason' => 'Missed punch.',
        ]);

        return \App\Models\PunchCorrectionRequest::where('employee_id', $target->id)
            ->where('date', $date)->firstOrFail();
    }

    protected function fileShiftChange(User $filer, Employee $target, string $effectiveFrom): \App\Models\ShiftChangeRequest
    {
        $this->actingAs($filer)->post(route('shift-changes.store'), [
            'employee_id' => $target->id,
            'to_shift_id' => $this->altShift->id,
            'effective_from' => $effectiveFrom,
            'reason' => 'Test shift change.',
        ]);

        return \App\Models\ShiftChangeRequest::where('employee_id', $target->id)
            ->where('effective_from', $effectiveFrom)->firstOrFail();
    }

    /** Full grant set for a role: defaults, with $overrides applied. */
    protected function roleGrants(string $role, array $overrides = []): array
    {
        $grants = [];
        foreach (RolePermission::toggleDefinitions($role) as $key => $meta) {
            $grants[$key] = ($meta['default'] ?? false) ? '1' : '0';
        }

        return array_merge($grants, $overrides);
    }

    protected function saveRoleRights(string $role, array $overrides = []): void
    {
        $this->actingAs($this->superAdminUser)
            ->put(route('role-rights.update', ['role' => $role]), [
                'role' => $role,
                'permissions' => $this->roleGrants($role, $overrides),
            ])->assertRedirect();
    }

    protected function leaveDates(int $offsetDays): array
    {
        return [
            Carbon::today()->addDays($offsetDays)->toDateString(),
            Carbon::today()->addDays($offsetDays + 1)->toDateString(),
        ];
    }

    // -----------------------------------------------------------------
    // Page access
    // -----------------------------------------------------------------

    public function test_super_admin_can_view_role_rights_page(): void
    {
        $this->actingAs($this->superAdminUser)
            ->get(route('role-rights.index'))
            ->assertOk()
            ->assertSee('Department Head')
            ->assertSee('Employees directory');
    }

    public function test_non_super_admin_cannot_view_role_rights_page(): void
    {
        foreach ([$this->adminUser, $this->hrUser, $this->itUser, $this->managerUser, $this->staffUser] as $user) {
            $this->actingAs($user)->get(route('role-rights.index'))->assertForbidden();
            $this->actingAs($user)->put(route('role-rights.update'), [
                'role' => 'department_manager',
                'permissions' => $this->roleGrants('department_manager'),
            ])->assertForbidden();
        }
        $this->assertDatabaseCount('role_permissions', 0);
    }

    public function test_super_admin_update_writes_rows_and_audit_log(): void
    {
        $this->actingAs($this->superAdminUser)
            ->put(route('role-rights.update', ['role' => 'department_manager']), [
                'role' => 'department_manager',
                'permissions' => $this->roleGrants('department_manager', ['view-reports' => '1']),
            ])->assertRedirect();

        $this->assertDatabaseHas('role_permissions', [
            'role' => 'department_manager', 'permission' => 'view-reports', 'granted' => true,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role_permissions.updated']);
        $entry = AuditLog::where('action', 'role_permissions.updated')->firstOrFail();
        $this->assertSame($this->superAdminUser->id, (int) $entry->user_id);
        $this->assertSame('department_manager', $entry->new_values['role']);
    }

    public function test_hr_section_shows_add_remove_toggle(): void
    {
        // HR full responsibilities (Haroon, 2026-12-07): the HR tab
        // opens now - super_admin can turn HR's add / remove OFF.
        $this->actingAs($this->superAdminUser)
            ->get(route('role-rights.index', ['role' => 'hr']))
            ->assertOk()
            ->assertSee('HR rights')
            ->assertSee('Add / remove employees')
            ->assertDontSee('no role-level toggles');
    }

    public function test_turning_off_hr_add_remove_blocks_create_and_import(): void
    {
        $this->saveRoleRights('hr', ['manage-employee-records' => '0']);

        $this->actingAs($this->hrUser)->get(route('employees.create'))->assertForbidden();
        $this->actingAs($this->hrUser)->post(route('employees.store'), [])->assertForbidden();
        $this->actingAs($this->hrUser)->get(route('employees.import'))->assertForbidden();
        // HR still edits existing records - only add / remove is gone.
        $this->actingAs($this->hrUser)->get(route('employees.edit', $this->staffEmployee))->assertOk();

        $this->saveRoleRights('hr', ['manage-employee-records' => '1']);
        $this->actingAs($this->hrUser)->get(route('employees.create'))->assertOk();
    }

    public function test_unknown_role_falls_back_to_department_head(): void
    {
        $this->actingAs($this->superAdminUser)
            ->get(route('role-rights.index', ['role' => 'admin']))
            ->assertOk()
            ->assertSee('Department Head rights');
    }

    // -----------------------------------------------------------------
    // Defaults: nothing changes with no rows
    // -----------------------------------------------------------------

    public function test_defaults_unchanged_with_no_override_rows(): void
    {
        [$from, $to] = $this->leaveDates(2);
        $leave = $this->pendingLeave($this->otherStaffEmployee, $from, $to);

        $this->actingAs($this->managerUser)->get(route('employees.index'))->assertOk();
        $this->actingAs($this->managerUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Head approved.'])
            ->assertRedirect();
        // Manager approval is final by default (Haroon, 2026-12-07).
        $this->assertSame('approved', $leave->fresh()->status);
        $this->actingAs($this->managerUser)->get(route('reports.daily'))->assertForbidden();
        $this->actingAs($this->managerUser)->get(route('reports.monthly'))->assertForbidden();
        $this->actingAs($this->managerUser)->get(route('overtime-approvals.index'))->assertOk();
        $this->actingAs($this->managerUser)->get(route('year-end-encashment.index'))->assertOk();
        $this->actingAs($this->managerUser)->get(route('leave-balances.index'))->assertForbidden();
        $this->actingAs($this->managerUser)->get(route('audit-logs.index'))->assertForbidden();
    }

    // -----------------------------------------------------------------
    // Department Head toggles
    // -----------------------------------------------------------------

    public function test_turning_off_employees_menu_removes_list_for_dm(): void
    {
        $this->saveRoleRights('department_manager', ['view-department-employees' => '0']);

        $this->actingAs($this->managerUser)->get(route('employees.index'))->assertForbidden();
        // HR is untouched by a Head toggle.
        $this->actingAs($this->hrUser)->get(route('employees.index'))->assertOk();
    }

    public function test_turning_off_approve_leaves_removes_dm_decisions_but_not_the_link(): void
    {
        [$from, $to] = $this->leaveDates(2);
        $leave = $this->pendingLeave($this->otherStaffEmployee, $from, $to);

        $this->saveRoleRights('department_manager', ['approve-leaves' => '0']);

        $this->actingAs($this->managerUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Nope.'])
            ->assertForbidden();
        // The Leaves menu link itself is unconditional - the list
        // still opens; only the decision is gone.
        $this->actingAs($this->managerUser)->get(route('leaves.index'))->assertOk();
    }

    public function test_turning_off_correction_and_shift_change_decisions(): void
    {
        $past = Carbon::today()->subDays(2)->toDateString();
        [$from] = $this->leaveDates(9);
        $correction = $this->fileCorrection($this->otherStaffUser, $this->otherStaffEmployee, $past);
        $shiftChange = $this->fileShiftChange($this->otherStaffUser, $this->otherStaffEmployee, $from);

        $this->saveRoleRights('department_manager', [
            'manage-punch-corrections' => '0',
            'manage-shift-changes' => '0',
        ]);

        $this->actingAs($this->managerUser)
            ->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Nope.'])
            ->assertForbidden();
        $this->actingAs($this->managerUser)
            ->post(route('shift-changes.approve', $shiftChange), ['decision_note' => 'Nope.'])
            ->assertForbidden();
    }

    public function test_turning_off_security_roster_removes_manage_but_keeps_own_row(): void
    {
        $this->saveRoleRights('department_manager', ['security-roster' => '0']);

        $this->actingAs($this->securityHeadUser)
            ->patch(route('security-roster.update', $this->guardEmployee), ['shift_id' => $this->secDayShift->id])
            ->assertForbidden();
        // The Head still opens the page - own row only, like a guard.
        $this->actingAs($this->securityHeadUser)->get(route('security-roster.index'))->assertOk();

        $this->saveRoleRights('department_manager', ['security-roster' => '1']);
        $this->actingAs($this->securityHeadUser)
            ->patch(route('security-roster.update', $this->guardEmployee), ['shift_id' => $this->secDayShift->id])
            ->assertRedirect();
    }

    public function test_granting_reports_to_dm_opens_daily_only(): void
    {
        $this->saveRoleRights('department_manager', ['view-reports' => '1']);

        $this->actingAs($this->managerUser)->get(route('reports.daily'))->assertOk();
        // The monthly payroll report stays Admin/HR only - the hard
        // abort in ReportController::monthly() still fires.
        $this->actingAs($this->managerUser)->get(route('reports.monthly'))->assertForbidden();
        // F28: the Reports (monthly) menu link is hidden for a Department
        // Head - it would only 403. Daily stays reachable from the More
        // menu instead.
        $this->actingAs($this->managerUser)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('reports.monthly'))
            ->assertSee(route('reports.daily'));
    }

    public function test_turning_off_overtime_and_encashment_for_dm(): void
    {
        $this->saveRoleRights('department_manager', [
            'file-overtime' => '0',
            'view-leave-encashment' => '0',
        ]);

        $this->actingAs($this->managerUser)->get(route('overtime-approvals.index'))->assertForbidden();
        $this->actingAs($this->managerUser)->get(route('year-end-encashment.index'))->assertForbidden();
    }

    public function test_leave_balances_and_audit_log_grants_for_dm(): void
    {
        $this->saveRoleRights('department_manager', [
            'view-leave-balances' => '1',
            'view-audit-log' => '1',
        ]);

        $this->actingAs($this->managerUser)->get(route('leave-balances.index'))->assertOk();
        $this->actingAs($this->managerUser)->get(route('audit-logs.index'))->assertOk();
    }

    // -----------------------------------------------------------------
    // IT + employee role toggles (Phase 2)
    // -----------------------------------------------------------------

    public function test_it_role_toggles(): void
    {
        $this->saveRoleRights('it', [
            'view-reports' => '1',
            'view-department-employees' => '1',
            'view-leave-balances' => '1',
        ]);

        // Daily opens; monthly stays 403 (view-payroll excludes IT).
        $this->actingAs($this->itUser)->get(route('reports.daily'))->assertOk();
        $this->actingAs($this->itUser)->get(route('reports.monthly'))->assertForbidden();
        // Employees list loads, but the Add button is admin-only
        // and creating still 403s.
        $this->actingAs($this->itUser)->get(route('employees.index'))
            ->assertOk()
            ->assertDontSee('Add Employee');
        $this->actingAs($this->itUser)->post(route('employees.store'), [])->assertForbidden();
        $this->actingAs($this->itUser)->get(route('leave-balances.index'))->assertOk();
    }

    public function test_it_role_toggles_off_by_default(): void
    {
        $this->actingAs($this->itUser)->get(route('reports.daily'))->assertForbidden();
        $this->actingAs($this->itUser)->get(route('employees.index'))->assertForbidden();
        $this->actingAs($this->itUser)->get(route('leave-balances.index'))->assertForbidden();
    }

    public function test_employee_role_toggles(): void
    {
        $this->saveRoleRights('employee', [
            'view-reports' => '1',
            'view-audit-log' => '1',
        ]);

        // Daily opens (it names everyone - the label says so); the
        // monthly report opens too, but only their own row.
        $this->actingAs($this->staffUser)->get(route('reports.daily'))->assertOk();
        $this->actingAs($this->staffUser)->get(route('reports.monthly'))->assertOk();
        $this->actingAs($this->staffUser)->get(route('audit-logs.index'))->assertOk();
    }

    public function test_employee_role_toggles_off_by_default(): void
    {
        $this->actingAs($this->staffUser)->get(route('reports.daily'))->assertForbidden();
        $this->actingAs($this->staffUser)->get(route('employees.index'))->assertForbidden();
        $this->actingAs($this->staffUser)->get(route('audit-logs.index'))->assertForbidden();
    }

    // -----------------------------------------------------------------
    // Layer 1 + Layer 2 combine
    // -----------------------------------------------------------------

    public function test_layer1_off_beats_layer2_grant(): void
    {
        // Per-user grant alone opens the daily report for the Head.
        UserPermission::setGrants((int) $this->managerUser->id, 'department_manager', ['view-reports' => true]);
        $this->actingAs($this->managerUser)->get(route('reports.daily'))->assertOk();

        // An explicit role-level OFF beats the per-user grant.
        $this->saveRoleRights('department_manager', ['view-reports' => '0']);
        $this->actingAs($this->managerUser)->get(route('reports.daily'))->assertForbidden();

        // Turning the role toggle back ON restores it.
        $this->saveRoleRights('department_manager', ['view-reports' => '1']);
        $this->actingAs($this->managerUser)->get(route('reports.daily'))->assertOk();
    }

    public function test_role_toggle_does_not_leak_to_other_roles(): void
    {
        $this->saveRoleRights('department_manager', ['view-reports' => '1']);

        $this->actingAs($this->itUser)->get(route('reports.daily'))->assertForbidden();
        $this->actingAs($this->staffUser)->get(route('reports.daily'))->assertForbidden();
        $this->actingAs($this->hrUser)->get(route('reports.daily'))->assertOk();
    }
}
