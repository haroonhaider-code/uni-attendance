<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Legacy head-approved leave semantics (Haroon, 2026-12-07): a
 * head_approved leave is now a LEGACY state - manager approval is
 * final, so no new leave reaches it through the controller. The
 * leaves still sitting in it count exactly like an approved one -
 * they block overlapping approvals, their days count toward taken
 * days, and they block holiday deletion on their dates. HR
 * rejecting one releases everything, because the taken count is a
 * live query on leave statuses and the head step never touched the
 * stored balance counter. HR can still final-approve them.
 *
 * Run: php artisan test --filter=HeadApprovedLeaveSemanticsTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class HeadApprovedLeaveSemanticsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'super_admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
    }

    protected function makeEmployee(string $code, string $name): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $this->dept->id,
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
        // Role is not mass-assignable - explicit assignment only.
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    protected function pendingLeave(Employee $employee, string $from = '2026-12-07', string $to = '2026-12-08'): Leave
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

    /**
     * A Department Head (Computing Labs, same department as the staff
     * employee) + an HR user.
     */
    protected function managerAndHr(): array
    {
        $managerEmployee = $this->makeEmployee('7010', 'Manager User');
        $managerUser = $this->makeUser('dept-head@uni.local', $managerEmployee, 'department_manager');
        $hrEmployee = $this->makeEmployee('7011', 'HR User');
        $hrUser = $this->makeUser('hr-main@uni.local', $hrEmployee, 'hr');

        return [$managerUser, $hrUser];
    }

    protected function casualUsed(Employee $employee): float
    {
        return (float) (LeaveBalance::where('employee_id', $employee->id)
            ->where('year', 2026)->where('type', 'casual')->first()?->used ?? 0);
    }

    /** Taken casual days as the leave create form shows them. */
    protected function takenCasual(Employee $employee): float
    {
        $response = $this->actingAs($this->adminUser)
            ->get(route('leaves.create', ['employee_id' => $employee->id]));
        $response->assertOk();

        return (float) ($response->original->getData()['takenByType']['casual'] ?? 0);
    }

    /**
     * A head_approved leave as the old two-step design left it: set
     * directly in the database, never through approve() (manager
     * approval is final now, so no new leave reaches this state
     * through the controller).
     */
    protected function legacyHeadApproved(Leave $leave, User $manager): Leave
    {
        // 'status' / head_decided_* are NOT mass-assignable - explicit
        // assignment, like the old controller did.
        $leave->status = 'head_approved';
        $leave->head_decided_by = $manager->id;
        $leave->head_decided_at = now();
        $leave->save();

        return $leave->fresh();
    }

    /** (a) A head-approved leave blocks approving an overlapping pending leave. */
    public function test_head_approved_leave_blocks_approving_overlapping_pending_leave(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $first = $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-08');
        $second = $this->pendingLeave($this->staffEmployee, '2026-12-08', '2026-12-09'); // overlaps on 2026-12-08
        $this->legacyHeadApproved($first, $managerUser);

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $second), ['decision_note' => 'Approved.']);

        $response->assertSessionHasErrors('leave');
        $this->assertSame('pending', $second->fresh()->status);
    }

    /** (a) A head-approved leave also blocks final-approving an overlapping head-approved leave. */
    public function test_head_approved_leave_blocks_final_approving_overlapping_head_approved_leave(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $first = $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-08');
        $second = $this->pendingLeave($this->staffEmployee, '2026-12-08', '2026-12-09');
        // Mark the first leave legacy head-approved (the second is
        // only pending, and pending never blocks an approval), then
        // mark the second head-approved directly - filing it through
        // the controller after the first is head-approved would
        // already be refused.
        $this->legacyHeadApproved($first, $managerUser);
        // 'status' / head_decided_* are NOT mass-assignable - explicit
        // assignment, like the controller does.
        $second->status = 'head_approved';
        $second->head_decided_by = $managerUser->id;
        $second->head_decided_at = now();
        $second->save();

        $response = $this->actingAs($hrUser)
            ->post(route('leaves.final-approve', $second), ['decision_note' => 'Final OK.']);

        $response->assertSessionHasErrors('leave');
        $this->assertSame('head_approved', $second->fresh()->status);
    }

    /** (b) Head-approved days appear in taken days; the stored counter stays untouched. */
    public function test_head_approved_days_count_toward_taken_days(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-08');
        $this->legacyHeadApproved($leave, $managerUser);

        // 2026-12-07 (Mon) + 2026-12-08 (Tue) = 2 working days.
        $this->assertSame(2.0, $this->takenCasual($this->staffEmployee));
        // Head step consumed nothing from the stored counter.
        $this->assertSame(0.0, $this->casualUsed($this->staffEmployee));
    }

    /** (c) Holiday delete is refused (confirm step) when a head-approved leave covers that date. */
    public function test_holiday_delete_is_blocked_by_head_approved_leave(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        // Future date, so the past-date rule cannot trigger this on
        // its own - only the head-approved leave may block the delete.
        $holiday = Holiday::create(['date' => '2026-12-09', 'name' => 'Test Holiday']);
        $leave = $this->pendingLeave($this->staffEmployee, '2026-12-09', '2026-12-10');
        $this->legacyHeadApproved($leave, $managerUser);

        $response = $this->actingAs($this->adminUser)
            ->delete(route('holidays.destroy', $holiday));

        $response->assertSessionHasErrors('holiday');
        $response->assertSessionHas('holiday_delete_confirm');
        $this->assertDatabaseHas('holidays', ['id' => $holiday->id]);

        // Same-as-approved behaviour: with explicit confirmation it deletes.
        $response = $this->actingAs($this->adminUser)
            ->delete(route('holidays.destroy', $holiday), ['confirm_delete' => '1']);
        $response->assertRedirect();
        $this->assertDatabaseMissing('holidays', ['id' => $holiday->id]);
    }

    /** (d) HR rejecting a head-approved leave releases the taken days and the overlap block. */
    public function test_hr_rejecting_head_approved_leave_releases_taken_days_and_overlap_block(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-08');
        $this->legacyHeadApproved($leave, $managerUser);
        $this->assertSame(2.0, $this->takenCasual($this->staffEmployee));

        $response = $this->actingAs($hrUser)
            ->post(route('leaves.reject', $leave), ['decision_note' => 'Not allowed this week.']);
        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('rejected', $leave->fresh()->status);

        // Taken days are released: the live count drops to zero, and
        // the stored counter was never touched (head step consumed nothing).
        $this->assertSame(0.0, $this->takenCasual($this->staffEmployee));
        $this->assertSame(0.0, $this->casualUsed($this->staffEmployee));

        // The overlap block is released too: the same dates can be filed again.
        $response = $this->actingAs($hrUser)->post(route('leaves.store'), [
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Re-filed after rejection.',
        ]);
        $response->assertRedirect(route('leaves.index'));
        $this->assertSame(1, Leave::where('employee_id', $this->staffEmployee->id)
            ->where('status', 'pending')->where('from_date', '2026-12-07')->count());
    }

    /** Regression guard: final-approving a head-approved leave must not be blocked by itself. */
    public function test_final_approve_of_head_approved_leave_still_works_without_other_overlap(): void
    {
        [$managerUser, $hrUser] = $this->managerAndHr();
        $leave = $this->pendingLeave($this->staffEmployee, '2026-12-07', '2026-12-08');
        $this->legacyHeadApproved($leave, $managerUser);

        $response = $this->actingAs($hrUser)
            ->post(route('leaves.final-approve', $leave), ['decision_note' => 'Final OK.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
        $this->assertSame(2.0, $this->takenCasual($this->staffEmployee));
    }
}
