<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Acting Head / temporary delegation (Haroon, 2026-12-06, Phase 3):
 * super_admin grants one user a Department Head's rights for one
 * department until an expiry date. Rights stop at the gate the day
 * after expiry, or when revoked - never by display alone.
 *
 * Conventions copied from RoleRightsTest: RefreshDatabase (phpunit.xml
 * SQLite in-memory), actingAs() per role, makeEmployee() / makeUser()
 * helpers (role is NOT mass-assignable - explicit assignment only).
 */
class DelegationTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Department $deptSecurity;
    protected Shift $shift;
    protected Shift $secDayShift;
    protected Employee $staffEmployee;
    protected Employee $labsColleagueEmployee;
    protected Employee $otherStaffEmployee;
    protected Employee $managerEmployee;
    protected Employee $securityHeadEmployee;
    protected Employee $guardEmployee;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $staffUser;
    protected User $otherStaffUser;
    protected User $managerUser;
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
        $this->secDayShift = Shift::create([
            'name' => 'Security Day Shift',
            'start_time' => '08:00', 'late_time' => '08:30',
            'min_exit_time' => '12:00', 'end_time' => '16:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User', $this->deptLabs);
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);
        // A second Labs employee with NO login: the acting head's
        // test leaves belong to them, never to the acting head
        // themself - approving your OWN leave is a 403 by the
        // self-decision rule, delegation or not.
        $this->labsColleagueEmployee = $this->makeEmployee('7009', 'Labs Colleague', $this->deptLabs);
        $this->otherStaffEmployee = $this->makeEmployee('7003', 'Other Staff User', $this->deptIt);
        $this->managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->deptIt);
        $this->securityHeadEmployee = $this->makeEmployee('7010', 'Security Head', $this->deptSecurity);
        $this->securityHeadEmployee->role = 'department_manager';
        $this->securityHeadEmployee->save();
        $this->guardEmployee = $this->makeEmployee('7011', 'Guard One', $this->deptSecurity);
        $this->guardEmployee->shift_id = $this->secDayShift->id;
        $this->guardEmployee->save();

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superAdminEmployee, 'super_admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
        $this->otherStaffUser = $this->makeUser('otherstaff@uni.local', $this->otherStaffEmployee, 'employee');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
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
        ]);
    }

    /** Grant a delegation to the staff user for Computing Labs. */
    protected function grantLabsDelegation(?string $expiresAt = null): Delegation
    {
        $expiresAt ??= Carbon::today()->addDays(5)->toDateString();

        return Delegation::grant($this->staffUser, $this->deptLabs, $expiresAt, $this->superAdminUser);
    }

    public function test_super_admin_can_grant_a_delegation_and_it_is_audited(): void
    {
        $this->actingAs($this->superAdminUser)
            ->post(route('users.delegations.store', $this->staffUser), [
                'department_id' => $this->deptLabs->id,
                'expires_at' => Carbon::today()->addDays(5)->toDateString(),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('delegations', [
            'user_id' => $this->staffUser->id,
            'department_id' => $this->deptLabs->id,
            'revoked_at' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delegation.granted',
            'user_id' => $this->superAdminUser->id,
        ]);
    }

    /**
     * Tech review (2026-12-08): audit sirf EK dafa likhni hai.
     * Delegation::grant() khud 'delegation.granted' record karta
     * hai - controller mein dobara AuditLog::record() lagana
     * duplicate entry banata, is liye controller mein kuch nahi
     * hai. Yeh test woh duplicate pakarta hai.
     */
    public function test_granting_a_delegation_writes_exactly_one_audit_entry(): void
    {
        $this->actingAs($this->superAdminUser)
            ->post(route('users.delegations.store', $this->staffUser), [
                'department_id' => $this->deptLabs->id,
                'expires_at' => Carbon::today()->addDays(5)->toDateString(),
            ])
            ->assertRedirect();

        $this->assertSame(1, AuditLog::where('action', 'delegation.granted')->count());
    }

    public function test_acting_head_approves_a_leave_in_the_delegated_department(): void
    {
        $this->grantLabsDelegation();
        $leave = $this->pendingLeave($this->labsColleagueEmployee, Carbon::today()->addDays(5)->toDateString(), Carbon::today()->addDays(6)->toDateString());

        // The staff user is NOT a Head by role - the delegation is
        // what lets them decide, and the decision is FINAL now
        // (Haroon, 2026-12-07): approved outright, no HR step.
        $this->actingAs($this->staffUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Acting head approved.'])
            ->assertRedirect();

        $this->assertSame('approved', $leave->fresh()->status);
    }

    public function test_acting_head_sees_delegated_department_employees_only(): void
    {
        $this->grantLabsDelegation();

        $response = $this->actingAs($this->staffUser)->get(route('employees.index'));
        $response->assertOk();
        $response->assertSee('Staff User');
        $response->assertDontSee('Other Staff User');
    }

    public function test_acting_head_cannot_approve_a_leave_in_another_department(): void
    {
        $this->grantLabsDelegation();
        $leave = $this->pendingLeave($this->otherStaffEmployee, Carbon::today()->addDays(5)->toDateString(), Carbon::today()->addDays(6)->toDateString());

        $this->actingAs($this->staffUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Should not work.'])
            ->assertForbidden();

        $this->assertSame('pending', $leave->fresh()->status);
    }

    public function test_delegation_stops_working_after_expiry(): void
    {
        $this->grantLabsDelegation(Carbon::today()->addDays(3)->toDateString());
        $leave = $this->pendingLeave($this->labsColleagueEmployee, Carbon::today()->addDays(5)->toDateString(), Carbon::today()->addDays(6)->toDateString());

        // Travel past the expiry date (the leave dates are still in
        // the future, so only the delegation has lapsed).
        Carbon::setTestNow(Carbon::today()->addDays(4));

        $this->actingAs($this->staffUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Too late.'])
            ->assertForbidden();

        $this->assertSame('pending', $leave->fresh()->status);
    }

    public function test_revoking_a_delegation_removes_the_rights_immediately(): void
    {
        $delegation = $this->grantLabsDelegation();
        $leave = $this->pendingLeave($this->labsColleagueEmployee, Carbon::today()->addDays(5)->toDateString(), Carbon::today()->addDays(6)->toDateString());

        $this->actingAs($this->superAdminUser)
            ->post(route('delegations.revoke', $delegation))
            ->assertRedirect();

        $this->assertNotNull($delegation->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delegation.revoked',
            'user_id' => $this->superAdminUser->id,
        ]);

        $this->actingAs($this->staffUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Revoked.'])
            ->assertForbidden();
    }

    /**
     * Tech review (2026-12-08): revoke ki audit bhi sirf EK dafa.
     * Delegation::revoke() khud 'delegation.revoked' record karta
     * hai - controller mein dobara AuditLog::record() lagana
     * duplicate entry banata, is liye controller mein kuch nahi hai.
     */
    public function test_revoking_a_delegation_writes_exactly_one_audit_entry(): void
    {
        $delegation = $this->grantLabsDelegation();

        $this->actingAs($this->superAdminUser)
            ->post(route('delegations.revoke', $delegation))
            ->assertRedirect();

        $this->assertSame(1, AuditLog::where('action', 'delegation.revoked')->count());
    }

    public function test_plain_admin_cannot_grant_or_revoke_a_delegation(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('users.delegations.store', $this->staffUser), [
                'department_id' => $this->deptLabs->id,
                'expires_at' => Carbon::today()->addDays(5)->toDateString(),
            ])
            ->assertForbidden();

        $delegation = $this->grantLabsDelegation();

        $this->actingAs($this->adminUser)
            ->post(route('delegations.revoke', $delegation))
            ->assertForbidden();

        $this->assertNull($delegation->fresh()->revoked_at);
    }

    public function test_security_department_delegation_gives_the_guard_roster(): void
    {
        Delegation::grant($this->staffUser, $this->deptSecurity, Carbon::today()->addDays(5)->toDateString(), $this->superAdminUser);

        $this->actingAs($this->staffUser)
            ->get(route('security-roster.index'))
            ->assertOk()
            ->assertSee('Guard One');
    }

    public function test_duplicate_active_delegation_for_same_user_and_department_is_refused(): void
    {
        $this->grantLabsDelegation();

        $this->actingAs($this->superAdminUser)
            ->post(route('users.delegations.store', $this->staffUser), [
                'department_id' => $this->deptLabs->id,
                'expires_at' => Carbon::today()->addDays(9)->toDateString(),
            ])
            ->assertSessionHasErrors('delegation');

        $this->assertSame(1, Delegation::query()->where('user_id', $this->staffUser->id)->count());
    }
}
