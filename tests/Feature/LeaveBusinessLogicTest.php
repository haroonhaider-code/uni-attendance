<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature tests for the core leave / admin / report business logic
 * (Technical P1-9 fix, 2026-12-03). These are the first automated tests
 * for app logic — tests/ previously held only the stock Breeze tests.
 *
 * Run: php artisan test --filter=LeaveBusinessLogicTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class LeaveBusinessLogicTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $adminEmployee;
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

        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'super_admin');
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
        // Role is not mass-assignable — explicit assignment only.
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

    /** Approving a pending leave consumes the balance (once) and sets the decision. */
    public function test_approve_consumes_balance_once(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Approved for test.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        // 2026-12-07 (Mon) + 2026-12-08 (Tue) = 2 working days.
        $this->assertSame(2.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2026)->where('type', 'casual')->first()->used);
        // The owner got an in-app notification (database channel, no email).
        $this->assertSame(1, $this->staffUser->fresh()->notifications()->count());
        $this->assertSame('approved', $this->staffUser->fresh()->notifications()->first()->data['action']);
    }

    /** Nobody approves their own leave — not even a super_admin. */
    public function test_self_approval_is_forbidden(): void
    {
        $ownLeave = $this->pendingLeave($this->adminEmployee);

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $ownLeave), ['decision_note' => 'Self approve.']);

        $response->assertForbidden();
        $this->assertSame('pending', $ownLeave->fresh()->status);
    }

    /** The last super_admin login cannot be deleted. */
    public function test_last_super_admin_cannot_be_deleted(): void
    {
        $secondAdmin = $this->makeUser('second@uni.local', $this->makeEmployee('7003', 'Second Admin'), 'admin');

        $response = $this->actingAs($secondAdmin)
            ->delete(route('users.destroy', $this->adminUser));

        $response->assertRedirect();
        $response->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $this->adminUser->id]);
    }

    /** A bad ?month= on the monthly report redirects with an error, never a 500. */
    public function test_monthly_report_rejects_bad_month(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->get(route('reports.monthly', ['month' => 'not-a-month']));

        $response->assertRedirect();
        $response->assertSessionHasErrors('month');
    }

    /** HR cannot delete another employee's pending leave (only owner or admin can). */
    public function test_hr_cannot_delete_another_employees_pending_leave(): void
    {
        $hrEmployee = $this->makeEmployee('7004', 'HR User');
        $hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($hrUser)->delete(route('leaves.destroy', $leave));

        $response->assertForbidden();
        $this->assertDatabaseHas('leaves', ['id' => $leave->id]);
    }

    /** The owner CAN delete their own pending leave; an admin can delete any pending leave. */
    public function test_owner_can_delete_own_pending_leave(): void
    {
        $leave = $this->pendingLeave($this->staffEmployee);

        $response = $this->actingAs($this->staffUser)->delete(route('leaves.destroy', $leave));

        $response->assertRedirect(route('leaves.index'));
        $this->assertDatabaseMissing('leaves', ['id' => $leave->id]);
    }

    /** Entitled days cannot be lowered below days already used. */
    public function test_entitled_cannot_drop_below_used(): void
    {
        $balance = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $balance->update(['used' => 10]);

        $response = $this->actingAs($this->adminUser)
            ->patch(route('leave-balances.update', $balance), ['entitled' => 5]);

        $response->assertSessionHasErrors('entitled');
        $this->assertSame(15.0, (float) $balance->fresh()->entitled);
    }

    /** A manual punch in the future is refused. */
    public function test_manual_punch_in_future_is_refused(): void
    {
        $response = $this->actingAs($this->adminUser)->post(route('punches.store'), [
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => now()->addDay()->format('Y-m-d H:i:s'),
            'punch_type' => 'in',
        ]);

        $response->assertSessionHasErrors('punch_time');
        $this->assertDatabaseCount('attendance_punches', 0);
    }

    /** Year-end rule: earned carries max 5, casual lapses (LeaveBalance::rolloverYear). */
    public function test_year_end_rollover_carries_earned_up_to_five_only(): void
    {
        $casual = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $casual->update(['entitled' => 15, 'used' => 5]); // 10 unused -> lapses
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // 8 unused -> carry 5

        $summary = LeaveBalance::rolloverYear(2026, 2027);

        $this->assertSame(5.0, (float) $summary['earned_carried']);
        $this->assertSame(10.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'casual')->first()->entitled);
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'earned')->first()->entitled);
    }
}
