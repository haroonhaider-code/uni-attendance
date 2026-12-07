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
 * Decide panel (Haroon, 2026-12-07): Punch Correction Requests ki
 * list mein Approve/Reject forms table cell mein ghuse hue the,
 * is liye layout professional nahi lagta tha. Leaves page jaisa
 * hal: har decidable row par ek Decide button hai, click par us
 * row ke neeche poori chaudai wali panel row khulti hai jis mein
 * Approve aur Reject forms hain. Panel mein wohi forms hote hain
 * jo us row par us role/state ko milte hain, aur kuch nahi.
 * Bina JavaScript ke panel khula rehta hai, is liye kuch chhupta
 * nahi. Yeh tests har role/state ke liye panel ka hona ya na
 * hona check karte hain.
 *
 * Run: php artisan test --filter=PunchCorrectionDecidePanelTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class PunchCorrectionDecidePanelTest extends TestCase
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

    /** Staff files a correction with both claimed times. */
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

    /** HR, fresh pending: Decide button + panel (Approve note optional, Reject reason required), default band. */
    public function test_hr_sees_decide_button_and_panel_on_fresh_pending(): void
    {
        $hr = $this->makeHr();
        $correction = $this->fileCorrection();

        $response = $this->actingAs($hr)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSee('>Decide <svg', false);
        $response->assertSee(route('punch-corrections.approve', $correction), false);
        $response->assertSee(route('punch-corrections.reject', $correction), false);
        $response->assertSeeText('Approval note');
        $response->assertSeeText('Rejection reason');
        $response->assertSee('placeholder="Note (optional)"', false);
        $response->assertSee('placeholder="Reason (required)"', false);
        $response->assertSee('x-data="{ open: false }"', false);
    }

    /** Head, fresh pending: panel mein "Approve & Forward to HR" wala button, plain Approve nahi. */
    public function test_manager_sees_forward_to_hr_label_in_panel(): void
    {
        $manager = $this->makeManager();
        $this->fileCorrection();

        $response = $this->actingAs($manager)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSee('>Decide <svg', false);
        $response->assertSeeText('Approve & Forward to HR');
    }

    /** HR, forwarded row: final step ka Decide button, plain "Approve" wala, "Forward to HR" wala nahi. */
    public function test_hr_sees_plain_approve_on_forwarded_row(): void
    {
        $manager = $this->makeManager();
        $hr = $this->makeHr();
        $this->fileCorrection();
        $correction = PunchCorrectionRequest::firstOrFail();

        $this->actingAs($manager)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Checked.']);

        $response = $this->actingAs($hr)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSee('>Decide <svg', false);
        $response->assertSee('>Approve</button>', false);
        $response->assertDontSeeText('Approve & Forward to HR');
    }

    /** Head, forwarded row: us ka step ho chuka, is liye na Decide button na panel. */
    public function test_manager_sees_no_decide_button_on_forwarded_row(): void
    {
        $manager = $this->makeManager();
        $this->fileCorrection();
        $correction = PunchCorrectionRequest::firstOrFail();

        $this->actingAs($manager)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Checked.']);

        $response = $this->actingAs($manager)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertDontSee('>Decide <svg', false);
        $response->assertDontSeeText('Decide: Staff User');
    }

    /** Owner, apni pending request: na Decide button, Withdraw dikhta hai. Note sirf decider ko dikhta hai. */
    public function test_owner_sees_no_decide_button_on_own_request(): void
    {
        $this->fileCorrection();

        $response = $this->actingAs($this->staffUser)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertDontSee('>Decide <svg', false);
        $response->assertSeeText('Withdraw');
    }

    /** Decider, apni request: note dikhta hai, Decide button nahi. */
    public function test_decider_sees_note_on_own_request(): void
    {
        $this->actingAs($this->adminUser)->post(route('punch-corrections.store'), [
            'employee_id' => $this->adminEmployee->id,
            'date' => '2026-12-06',
            'claimed_in' => '08:40',
            'claimed_out' => '17:14',
            'reason' => 'check in issue',
        ]);

        $response = $this->actingAs($this->adminUser)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertDontSee('>Decide <svg', false);
        $response->assertSeeText('Your own request - another approver decides it.');
        $response->assertSeeText('Withdraw');
    }

    /** Decided row (approved): Decide button nahi banta. */
    public function test_decided_row_shows_no_decide_button(): void
    {
        $hr = $this->makeHr();
        $correction = $this->fileCorrection();

        $this->actingAs($hr)->post(route('punch-corrections.approve', $correction), ['decision_note' => 'Final OK.']);

        $response = $this->actingAs($this->adminUser)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertDontSee('>Decide <svg', false);
    }

    /** ?decide=<id> us row ka panel khula lata hai. */
    public function test_decide_param_opens_the_panel(): void
    {
        $hr = $this->makeHr();
        $correction = $this->fileCorrection();

        $response = $this->actingAs($hr)->get(route('punch-corrections.index', ['decide' => $correction->id]));

        $response->assertOk();
        $response->assertSee('x-data="{ open: true }"', false);
    }

    /** Ghalat ?decide id kuch nahi kholta, sab panels band rehte hain. */
    public function test_bogus_decide_param_opens_nothing(): void
    {
        $hr = $this->makeHr();
        $this->fileCorrection();

        $response = $this->actingAs($hr)->get(route('punch-corrections.index', ['decide' => 999999]));

        $response->assertOk();
        $response->assertDontSee('x-data="{ open: true }"', false);
        $response->assertSee('x-data="{ open: false }"', false);
    }
}
