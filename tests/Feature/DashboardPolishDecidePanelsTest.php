<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\OvertimeApproval;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dashboard polish + Decide panels (Haroon, 2026-12-08): dashboard ki
 * neeche wali lambi lines chhoti hui, koi card ya feature hataya nahi;
 * Leaves, Corrections, Shift Changes aur Overtime ki Decide panels mein
 * Approve/Reject asal buttons hain, har maloomat pehli nazar mein dikhti
 * hai. Ye tests purani lambi lines ke gayab hone aur chaaron panels ke
 * buttons ka hona check karte hain. Sirf dikhane ka layout hai, route
 * aur validation wahi hain.
 *
 * Run: php artisan test --filter=DashboardPolishDecidePanelsTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class DashboardPolishDecidePanelsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Shift $altShift;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $hrUser;
    protected User $managerUser;
    protected User $itUser;
    protected User $staffUser;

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
            'name' => 'Night Shift',
            'start_time' => '20:00', 'late_time' => '21:00',
            'min_exit_time' => '04:00', 'end_time' => '05:00',
            'is_night_shift' => true,
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $managerEmployee = $this->makeEmployee('7010', 'Manager User');
        $hrEmployee = $this->makeEmployee('7011', 'HR User');
        $itEmployee = $this->makeEmployee('7012', 'IT User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'super_admin');
        $this->managerUser = $this->makeUser('head@uni.local', $managerEmployee, 'department_manager');
        $this->hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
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
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    protected function makeLeave(): Leave
    {
        $leave = Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Family function.',
            'half_day' => false,
        ]);

        return $leave->fresh();
    }

    /** Admin dashboard: Exceptions wali lambi line chhoti hui. */
    public function test_admin_dashboard_short_exceptions_line(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('dashboard'));

        $response->assertOk();
        $response->assertDontSee('no punch, late, missing check-out, or waiting on a decision');
        $response->assertSee('Figures are for today');
    }

    /** Admin dashboard: chart aur First-In wali subtitles chhoti hui, devices strip chhota hua. */
    public function test_admin_dashboard_short_chart_and_device_lines(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Punches per day');
        $response->assertDontSee('In (emerald), Out (amber)');
        $response->assertSee('Per employee, today');
        $response->assertDontSee('from today&rsquo;s punches only');
        $response->assertDontSee('ZKTeco K40 Pro (TCP 4370) and other brands');
        $response->assertSee('Live status: see the Devices page.');
        $response->assertSee('Queue:');
        $response->assertDontSee('Scheduled jobs and queue:');
    }

    /** HR dashboard: "You cannot approve your own leave" wali dohraai gayab, Exceptions line chhoti. */
    public function test_hr_dashboard_no_repeated_self_approval_line(): void
    {
        $response = $this->actingAs($this->hrUser)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Pending approvals');
        $response->assertDontSee('You cannot approve your own leave.');
        $response->assertDontSee('no punch, late, missing check-out, or waiting on a decision');
    }

    /** Department Manager dashboard: scope banner ek line, dohraai gayab. */
    public function test_manager_dashboard_short_scope_banner(): void
    {
        $response = $this->actingAs($this->managerUser)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Showing Computing Labs only.');
        $response->assertDontSee('other departments are never shown here');
        $response->assertDontSee('You cannot approve your own leave.');
    }

    /** IT dashboard: By connection aur backup wali lambi lines chhoti hui. */
    public function test_it_dashboard_short_device_and_backup_lines(): void
    {
        $response = $this->actingAs($this->itUser)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Live sync is not connected yet.');
        $response->assertDontSee('Offline = no contact for longer than');
        $response->assertDontSee('Stale = no sync in 7 days');
        $response->assertSee('A backup counts only after a tested restore.');
        $response->assertDontSee('Off-server copies');
        $response->assertDontSee('in Recent backups below to take one now');
        $response->assertDontSee('Scheduled jobs and queue:');
    }

    /** Employee dashboard: My Record aur My Today waise hi hain, Gross wali tafseel chhoti hui. */
    public function test_employee_dashboard_keeps_record_and_short_gross_note(): void
    {
        $response = $this->actingAs($this->staffUser)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('My Record');
        $response->assertSee('My Today');
        $response->assertSee('Gross = full span, Effective = without breaks.');
        $response->assertDontSee('Gross: first In to last Out. Effective: excludes breaks.');
    }

    /** Leaves: Decide panel row 5 columns ki hai, Approve/Reject asal buttons hain. */
    public function test_leaves_decide_panel_has_real_buttons_and_five_columns(): void
    {
        $leave = $this->makeLeave();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertSee('Decide');
        $response->assertSee('>Approve</button>', false);
        $response->assertSee('>Reject</button>', false);
        $response->assertSee(route('leaves.approve', $leave), false);
        $response->assertSee(route('leaves.reject', $leave), false);
        // UX review 2026-12-12 should-fix 17: cell padding har table mein
        // standard px-4 hai, decide panel bhi px-6 se px-4 ho gaya.
        $response->assertSee('<td colspan="5" class="bg-slate-50 px-3 py-4 sm:px-4">', false);
        $response->assertDontSee('<td colspan="8" class="bg-slate-50 px-3 py-4 sm:px-4">', false);
        $response->assertDontSee('<p class="text-xs text-slate-500">', false);
    }

    /** Corrections: Decide panel mein Approve/Reject asal buttons hain. */
    public function test_corrections_decide_panel_has_real_buttons(): void
    {
        $this->actingAs($this->staffUser)->post(route('punch-corrections.store'), [
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-06',
            'claimed_in' => '08:40',
            'claimed_out' => '17:14',
            'reason' => 'check in issue',
        ]);
        $correction = PunchCorrectionRequest::where('employee_id', $this->staffEmployee->id)
            ->where('date', '2026-12-06')->firstOrFail();

        $response = $this->actingAs($this->hrUser)->get(route('punch-corrections.index'));

        $response->assertOk();
        $response->assertSee('Decide');
        $response->assertSee('>Approve</button>', false);
        $response->assertSee('>Reject</button>', false);
        $response->assertSee(route('punch-corrections.approve', $correction), false);
        $response->assertSee(route('punch-corrections.reject', $correction), false);
        $response->assertDontSee('<p class="text-xs text-slate-500">', false);
    }

    /** Shift Changes: Approve form mein optional note hai, Shift Change cell nowrap nahi. */
    public function test_shift_changes_decide_panel_has_approval_note_and_wrapping_cell(): void
    {
        $change = ShiftChangeRequest::create([
            'employee_id' => $this->staffEmployee->id,
            'from_shift_id' => $this->shift->id,
            'to_shift_id' => $this->altShift->id,
            'effective_from' => '2026-12-08',
            'reason' => 'Need evening shift.',
        ]);
        $change->status = 'pending';
        $change->save();

        $response = $this->actingAs($this->hrUser)->get(route('shift-changes.index'));

        $response->assertOk();
        $response->assertSee('Decide');
        $response->assertSee(route('shift-changes.approve', $change), false);
        $response->assertSee(route('shift-changes.reject', $change), false);
        $response->assertSee('id="approve-note-'.$change->id.'"', false);
        $response->assertSee('>Approve (Final - skips Head step)</button>', false);
        $response->assertSee('>Reject</button>', false);
        $response->assertSee('<td class="px-4 py-3 text-slate-600">', false);
        $response->assertDontSee('<td class="whitespace-nowrap px-4 py-3 text-slate-600">', false);
        $response->assertDontSee('<p class="text-xs text-slate-500">', false);
    }

    /** Shift Changes: Approve button note ke saath bhi approve karta hai. */
    public function test_shift_change_approve_accepts_optional_note(): void
    {
        $change = ShiftChangeRequest::create([
            'employee_id' => $this->staffEmployee->id,
            'from_shift_id' => $this->shift->id,
            'to_shift_id' => $this->altShift->id,
            'effective_from' => '2026-12-08',
            'reason' => 'Need evening shift.',
        ]);
        $change->status = 'pending';
        $change->save();

        $response = $this->actingAs($this->hrUser)
            ->post(route('shift-changes.approve', $change), ['decision_note' => 'OK, noted.']);

        $response->assertRedirect(route('shift-changes.index'));
        $this->assertSame('approved', $change->fresh()->status);
    }

    /** Overtime: Decide panel mein Approve/Reject asal buttons hain, subtitle chhota hua. */
    public function test_overtime_decide_panel_has_real_buttons(): void
    {
        $ot = OvertimeApproval::create([
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-07',
            'minutes' => 90,
            'note' => 'Month-end closing.',
        ]);
        $ot->status = 'pending';
        $ot->save();

        $response = $this->actingAs($this->adminUser)->get(route('overtime-approvals.index'));

        $response->assertOk();
        $response->assertSee('Decide');
        $response->assertSee('>Approve</button>', false);
        $response->assertSee('>Reject</button>', false);
        $response->assertSee(route('overtime-approvals.approve', $ot), false);
        $response->assertSee(route('overtime-approvals.reject', $ot), false);
        $response->assertSee('New entries start as Pending.');
        $response->assertDontSee('Pending. Only approved hours count in payroll.');
        $response->assertDontSee('<p class="text-xs text-slate-500">', false);
    }

    /** Overtime: decision note Note cell mein nahi, Decision column mein dikhta hai. */
    public function test_overtime_decision_note_lives_in_decision_column(): void
    {
        $ot = OvertimeApproval::create([
            'employee_id' => $this->staffEmployee->id,
            'date' => '2026-12-07',
            'minutes' => 90,
            'note' => 'Month-end closing.',
        ]);
        $ot->status = 'rejected';
        $ot->decision_note = 'Not this month.';
        $ot->decided_by = $this->adminUser->id;
        $ot->decided_at = now();
        $ot->save();

        $response = $this->actingAs($this->adminUser)->get(route('overtime-approvals.index'));

        $response->assertOk();
        $response->assertSee('Month-end closing.');
        $response->assertSee('Not this month.');
        $response->assertDontSee('Decision: Not this month.');
        $response->assertSee('By Admin User');
    }

    /** Leave request page: Decide card mein Approve/Reject asal buttons hain. */
    public function test_leave_show_decide_card_has_real_buttons(): void
    {
        $leave = $this->makeLeave();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.show', $leave));

        $response->assertOk();
        $response->assertSee('Decide this leave');
        $response->assertSee('>Approve</button>', false);
        $response->assertSee('>Reject</button>', false);
        $response->assertSee(route('leaves.approve', $leave), false);
        $response->assertSee(route('leaves.reject', $leave), false);
    }
}
