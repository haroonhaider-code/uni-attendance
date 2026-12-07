<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Decision column (2026-12-07, Haroon): Punch Correction Requests
 * ki list mein Decision cell teen cheezein stack karta tha,
 * "Not set", "Head: ..." aur note, aur forwarded row par
 * actions cell mein "awaiting final approval" bhi likha hota tha.
 * Naya layout: Status aur Decision ek hi column hain, upar badge,
 * neeche ek short line (pending par "Awaiting head approval",
 * baaki states par "By ..." kisne, kab). Date aur Claimed bhi ek
 * hi column mein hain. Ye tests chaaron states ki line + date
 * check karte hain.
 *
 * Run: php artisan test --filter=PunchCorrectionDecisionCellTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class PunchCorrectionDecisionCellTest extends TestCase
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

    /** Staff files a correction with both claimed times (dono times hon to "Not set" kahin nahi aata). */
    protected function fileCorrection(): PunchCorrectionRequest
    {
        $this->actingAs($this->staffUser)->post(route('punch-corrections.store'), [
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-06',
            'claimed_in' => '08:40',
            'claimed_out' => '17:14',
            'reason' => 'check in issue',
        ]);

        return PunchCorrectionRequest::where('employee_id', $this->staffEmployee->id)
            ->where('date', '2026-12-06')->firstOrFail();
    }

    /** Pending, head step abhi nahi hua: badge Pending + "Awaiting head approval", "Not set" kahin nahi. */
    public function test_pending_request_shows_awaiting_head_approval(): void
    {
        $this->fileCorrection();

        $response = $this->actingAs($this->adminUser)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSeeText('Awaiting head approval');
        $response->assertDontSeeText('Not set');
        $response->assertDontSeeText('Final:');
    }

    /** Naya layout: Date aur Claimed ek hi column mein hain, alag "Claimed In"/"Claimed Out"/"Status" headers nahi. */
    public function test_table_has_merged_columns(): void
    {
        $this->fileCorrection();

        $response = $this->actingAs($this->adminUser)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSee('>Date &amp; Claimed</th>', false);
        $response->assertSee('>Decision</th>', false);
        $response->assertDontSee('>Date</th>', false);
        $response->assertDontSee('>Claimed In</th>', false);
        $response->assertDontSee('>Claimed Out</th>', false);
        $response->assertDontSee('>Status</th>', false);
        $response->assertSeeText('06 Dec 2026');
        $response->assertSeeText('08:40 AM - 05:14 PM');
    }

    /** Forwarded: badge + "By ..." line, head ki date aur note; "Not set" aur "Final:" nahi. */
    public function test_forwarded_request_shows_forwarder_name_date_and_note(): void
    {
        $manager = $this->makeManager();
        $correction = $this->fileCorrection();

        $this->actingAs($manager)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Checked, looks fine.']);

        $response = $this->actingAs($this->adminUser)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSeeText('Forwarded to HR');
        $response->assertSeeText('By Dept Manager');
        $response->assertSeeText('Checked, looks fine.');
        $response->assertSeeText(now()->format('d M Y'));
        $response->assertDontSeeText('Not set');
        $response->assertDontSeeText('Final:');
    }

    /** Approved: sirf final decider dikhta hai, head step (naam + note) cell mein nahi aata. */
    public function test_approved_request_shows_final_decider_only(): void
    {
        $manager = $this->makeManager();
        $hr = $this->makeHr();
        $correction = $this->fileCorrection();

        $this->actingAs($manager)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Head checked.']);
        $this->actingAs($hr)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Final OK.']);

        $response = $this->actingAs($this->adminUser)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSeeText('Approved');
        $response->assertSeeText('By HR User');
        $response->assertSeeText('Final OK.');
        $response->assertSeeText(now()->format('d M Y'));
        $response->assertDontSeeText('Dept Manager');
        $response->assertDontSeeText('Head checked.');
        $response->assertDontSeeText('Final:');
    }

    /** Rejected: badge + "By ..." line aur reason; "Final:" prefix nahi. */
    public function test_rejected_request_shows_rejecter_and_reason(): void
    {
        $hr = $this->makeHr();
        $correction = $this->fileCorrection();

        $this->actingAs($hr)->post(route('punch-corrections.reject', $correction), ['decision_note' => 'Not accepted.']);

        $response = $this->actingAs($this->adminUser)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSeeText('Rejected');
        $response->assertSeeText('By HR User');
        $response->assertSeeText('Not accepted.');
        $response->assertSeeText(now()->format('d M Y'));
        $response->assertDontSeeText('Final:');
    }

    /** Manager ko forwarded row par "awaiting final approval" wala note nahi dikhta, status badge hi kaafi hai. */
    public function test_manager_sees_no_redundant_note_on_forwarded_row(): void
    {
        $manager = $this->makeManager();
        $correction = $this->fileCorrection();

        $this->actingAs($manager)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Checked, looks fine.']);

        $response = $this->actingAs($manager)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSeeText('By Dept Manager');
        $response->assertDontSeeText('awaiting final approval');
    }

    /** Decide panel (Haroon, 2026-12-07): inline Approve/Reject forms
        table cell se nikal gaye, unki jagah ek Decide button hai;
        faisla panel row mein hota hai, is cell mein nahi. */
    public function test_decide_button_replaces_inline_action_forms(): void
    {
        $hr = $this->makeHr();
        $this->fileCorrection();

        $response = $this->actingAs($hr)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSee('>Decide <svg', false);
        $response->assertDontSee('class="block whitespace-nowrap mb-2"', false);
        $response->assertDontSee('class="block whitespace-nowrap"', false);
        $response->assertSeeText('Decide: Staff User, 06 Dec 2026');
    }
}
