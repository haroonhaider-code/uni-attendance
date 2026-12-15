<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Decision column (2026-12-07, Haroon): Leaves list mein Status aur
 * Decided By do alag columns the, aur Type/From/To teen alag columns,
 * is liye table card se bahar nikal jata tha aur inputs kat jate the.
 * Naya layout: Status aur Decided By ek hi Decision column hain (upar
 * badge, neeche ek short line), Type aur dates ek hi Leave column mein
 * hain. Ye tests paanchon states ki line + merged columns check karte
 * hain. Reason/note ka masking waisa hi hai jaisa pehle tha (Item 17),
 * yahan sirf layout badla hai.
 *
 * Run: php artisan test --filter=LeaveDecisionCellTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class LeaveDecisionCellTest extends TestCase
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
        // Role is not mass-assignable, explicit assignment only.
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    protected function makeManager(): User
    {
        $managerEmployee = $this->makeEmployee('7004', 'Dept Manager');

        return $this->makeUser('manager@uni.local', $managerEmployee, 'department_manager');
    }

    protected function makeHr(): User
    {
        $hrEmployee = $this->makeEmployee('7005', 'HR User');

        return $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
    }

    protected function pendingLeave(): Leave
    {
        return Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Family function.',
            'status' => 'pending',
            'half_day' => false,
        ]);
    }

    /** Pending: badge Pending + "Awaiting decision", dates merged ek line mein. */
    public function test_pending_leave_shows_awaiting_decision(): void
    {
        $this->pendingLeave();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertSeeText('Pending');
        $response->assertSeeText('Awaiting decision');
        $response->assertSeeText('Casual');
        $response->assertSeeText('07 Dec 2026 - 08 Dec 2026');
    }

    /** Naya layout: Type/From/To ek "Leave" column mein, Status/Decided By ek "Decision" column mein. */
    public function test_table_has_merged_columns(): void
    {
        $this->pendingLeave();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertSee('>Leave</th>', false);
        $response->assertSee('>Decision</th>', false);
        $response->assertDontSee('>Type</th>', false);
        $response->assertDontSee('>From</th>', false);
        $response->assertDontSee('>To</th>', false);
        $response->assertDontSee('>Status</th>', false);
        $response->assertDontSee('>Decided By</th>', false);
    }

    /** Tech review (2026-12-08): Decide panel 5-column table par colspan 5 hota hai, 8 nahi. */
    public function test_decide_panel_spans_five_columns_not_eight(): void
    {
        $this->pendingLeave();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        // UX review 2026-12-12 should-fix 17: padding standard px-4 hai.
        $response->assertSee('<td colspan="5" class="bg-slate-50 px-3 py-4 sm:px-4">', false);
        $response->assertDontSee('colspan="8"', false);
    }

    /** Head-approved (legacy): badge + head ka naam, HR ka intezaar saaf dikhta hai. */
    public function test_head_approved_leave_shows_head_and_awaits_hr(): void
    {
        $manager = $this->makeManager();
        $leave = $this->pendingLeave();
        // 'status' / head_decided_* are NOT mass-assignable, explicit
        // assignment only, same as the other tests.
        $leave->status = 'head_approved';
        $leave->head_decided_by = $manager->id;
        $leave->head_decided_at = now();
        $leave->save();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertSeeText('Head approved');
        $response->assertSeeText('Awaiting HR');
        $response->assertSeeText('By Dept Manager');
    }

    /** Approved: badge + final decider ka naam aur date. */
    public function test_approved_leave_shows_decider(): void
    {
        $hr = $this->makeHr();
        $leave = $this->pendingLeave();

        $this->actingAs($hr)->post(route('leaves.approve', $leave), ['decision_note' => 'OK.']);

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertSeeText('Approved');
        $response->assertSeeText('By HR User');
        $response->assertSeeText('OK.');
        $response->assertSeeText(now()->format('d M Y'));
    }

    /** Rejected: badge + reject karne wala aur reason. */
    public function test_rejected_leave_shows_rejecter_and_reason(): void
    {
        $hr = $this->makeHr();
        $leave = $this->pendingLeave();

        $this->actingAs($hr)->post(route('leaves.reject', $leave), ['decision_note' => 'Not accepted.']);

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertSeeText('Rejected');
        $response->assertSeeText('By HR User');
        $response->assertSeeText('Not accepted.');
    }

    /** Cancelled: badge + cancel karne wala (owner). */
    public function test_cancelled_leave_shows_canceller(): void
    {
        $leave = $this->pendingLeave();
        // 'status' / decided_* are NOT mass-assignable, explicit
        // assignment only, same as the other tests.
        $leave->status = 'cancelled';
        $leave->decided_by = $this->staffUser->id;
        $leave->decided_at = now();
        $leave->decision_note = 'No longer needed.';
        $leave->save();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertSeeText('Cancelled');
        $response->assertSeeText('By Staff User');
        $response->assertSeeText('No longer needed.');
    }

    /** Half day: badge + sirf ek date, range dohrai nahi jati. */
    public function test_half_day_leave_shows_single_date(): void
    {
        Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-07',
            'reason' => 'Half day.',
            'status' => 'pending',
            'half_day' => true,
            'half_period' => 'first_half',
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertSeeText('Half Day (First half)');
        $response->assertDontSeeText('07 Dec 2026 - 07 Dec 2026');
    }
}
