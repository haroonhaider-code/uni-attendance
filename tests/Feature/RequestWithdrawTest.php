<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * D21: Withdraw - the owner takes back their own PENDING
 * punch-correction / shift-change request. Owner-only (a
 * colleague gets 403), pending-only (a decided request stays),
 * and the withdrawal is audit-logged before the delete.
 *
 * Setup conventions copied from RoleRightsTest (RefreshDatabase,
 * makeEmployee() / makeUser() helpers; role is NOT mass-assignable
 * - explicit assignment only).
 */
class RequestWithdrawTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Shift $altShift;
    protected Employee $staffEmployee;
    protected Employee $otherEmployee;
    protected User $staffUser;
    protected User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
        $this->altShift = Shift::create([
            'name' => 'Evening Shift',
            'start_time' => '14:00', 'late_time' => '15:00',
            'min_exit_time' => '18:00', 'end_time' => '22:00',
        ]);

        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');
        $this->otherEmployee = $this->makeEmployee('7003', 'Other Staff User');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
        $this->otherUser = $this->makeUser('otherstaff@uni.local', $this->otherEmployee, 'employee');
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
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    protected function pendingCorrection(Employee $employee, string $date = '2026-12-03'): PunchCorrectionRequest
    {
        $correction = PunchCorrectionRequest::create([
            'employee_id' => $employee->id,
            'date' => $date,
            'claimed_in' => '09:00',
            'claimed_out' => null,
            'reason' => 'Missed punch.',
        ]);
        $correction->status = 'pending';
        $correction->save();

        return $correction->fresh();
    }

    protected function pendingShiftChange(Employee $employee): ShiftChangeRequest
    {
        $change = ShiftChangeRequest::create([
            'employee_id' => $employee->id,
            'from_shift_id' => $this->shift->id,
            'to_shift_id' => $this->altShift->id,
            'effective_from' => now()->addDay()->toDateString(),
            'reason' => 'Need evening shift.',
        ]);
        $change->status = 'pending';
        $change->save();

        return $change->fresh();
    }

    public function test_owner_withdraws_own_pending_correction(): void
    {
        $correction = $this->pendingCorrection($this->staffEmployee);

        $response = $this->actingAs($this->staffUser)
            ->delete(route('punch-corrections.destroy', $correction));

        $response->assertRedirect(route('punch-corrections.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('punch_correction_requests', ['id' => $correction->id]);
        $this->assertSame(1, AuditLog::where('action', 'punch-correction.withdrawn')->where('auditable_id', $correction->id)->count());
    }

    public function test_non_owner_cannot_withdraw_correction(): void
    {
        $correction = $this->pendingCorrection($this->staffEmployee);

        $this->actingAs($this->otherUser)
            ->delete(route('punch-corrections.destroy', $correction))
            ->assertForbidden();

        $this->assertDatabaseHas('punch_correction_requests', ['id' => $correction->id, 'status' => 'pending']);
    }

    public function test_approved_correction_cannot_be_withdrawn(): void
    {
        $correction = $this->pendingCorrection($this->staffEmployee);
        $correction->status = 'approved';
        $correction->save();

        $response = $this->actingAs($this->staffUser)
            ->delete(route('punch-corrections.destroy', $correction));

        $response->assertSessionHasErrors('correction');
        $this->assertDatabaseHas('punch_correction_requests', ['id' => $correction->id, 'status' => 'approved']);
    }

    public function test_owner_withdraws_own_pending_shift_change(): void
    {
        $change = $this->pendingShiftChange($this->staffEmployee);

        $response = $this->actingAs($this->staffUser)
            ->delete(route('shift-changes.destroy', $change));

        $response->assertRedirect(route('shift-changes.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('shift_change_requests', ['id' => $change->id]);
        $this->assertSame(1, AuditLog::where('action', 'shift-change.withdrawn')->where('auditable_id', $change->id)->count());
    }

    public function test_head_approved_shift_change_cannot_be_withdrawn(): void
    {
        $change = $this->pendingShiftChange($this->staffEmployee);
        $change->status = 'head_approved';
        $change->save();

        $response = $this->actingAs($this->staffUser)
            ->delete(route('shift-changes.destroy', $change));

        $response->assertSessionHasErrors('shift-change');
        $this->assertDatabaseHas('shift_change_requests', ['id' => $change->id, 'status' => 'head_approved']);
    }

    public function test_non_owner_cannot_withdraw_shift_change(): void
    {
        $change = $this->pendingShiftChange($this->staffEmployee);

        $this->actingAs($this->otherUser)
            ->delete(route('shift-changes.destroy', $change))
            ->assertForbidden();

        $this->assertDatabaseHas('shift_change_requests', ['id' => $change->id, 'status' => 'pending']);
    }
}
