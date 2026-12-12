<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Models\User;
use App\Services\EmployeeCsvService;
use App\Services\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// Edge-case tests (Team 2, 2026-12-12): pehle failing probe se
// reproduce kiye gaye bugs ke regression tests. Isolated test
// data only, asal employee kabhi istemal nahi hota.
class FunctionalEdgeCases20261212Test extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 10:00:00'); // Monday
        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
            'off_days' => [6, 7],
        ]);
        $adminEmployee = $this->makeEmployee('7001', 'Admin User', true);
        $this->adminUser = User::factory()->create([
            'name' => 'Admin User', 'email' => 'admin@uni.local',
            'employee_id' => $adminEmployee->id,
        ]);
        $this->adminUser->role = 'admin';
        $this->adminUser->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function makeEmployee(string $code, string $name, bool $consent = false): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code, 'name' => $name,
            'designation' => 'Assistant', 'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id, 'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->biometric_consent = $consent;
        $employee->biometric_consent_at = $consent ? now() : null;
        $employee->save();

        return $employee->fresh();
    }

    protected function makeCorrection(Employee $employee, string $date, ?string $in, ?string $out): PunchCorrectionRequest
    {
        $correction = PunchCorrectionRequest::create([
            'employee_id' => $employee->id, 'date' => $date,
            'claimed_in' => $in, 'claimed_out' => $out,
            'punch_type' => $in && $out ? 'both' : ($in ? 'in' : 'out'),
            'reason' => 'Missed punch',
        ]);
        $correction->status = 'pending';
        $correction->save();

        return $correction->fresh();
    }

    // Consent ke saath correction approval punch banaye (positive control).
    public function test_correction_approval_with_consent_creates_punches(): void
    {
        $employee = $this->makeEmployee('7002', 'Consent', true);
        $correction = $this->makeCorrection($employee, '2026-12-11', '09:00', '17:00');

        $this->actingAs($this->adminUser)
            ->post(route('punch-corrections.approve', $correction))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('attendance_punches', 2);
        $this->assertSame('approved', $correction->fresh()->status);
    }

    // Aaj ka future claimed time: punch future mein nahi banna chahiye.
    public function test_correction_future_claimed_time_today_creates_no_future_punch(): void
    {
        $employee = $this->makeEmployee('7002', 'Consent', true);
        $correction = $this->makeCorrection($employee, '2026-12-14', '11:00', null);

        $this->actingAs($this->adminUser)
            ->post(route('punch-corrections.approve', $correction))
            ->assertSessionHasErrors('correction');

        $this->assertDatabaseCount('attendance_punches', 0);
        $this->assertSame('pending', $correction->fresh()->status);
    }

    // Roster rotation: alternate week mein alternate shift ke off days lagne chahiye.
    public function test_alternate_shift_off_days_apply_in_alternate_week(): void
    {
        $alternate = Shift::create([
            'name' => 'Alternate Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
            'off_days' => [5, 6], // Friday + Saturday off in alternate week
        ]);
        $guard = $this->makeEmployee('7002', 'Guard', true);
        $guard->alternate_shift_id = $alternate->id;
        $guard->rotation_anchor_date = '2026-12-07'; // Monday, Week A
        $guard->save();
        $guard = $guard->fresh()->load(['shift', 'alternateShift']);

        // Week A Friday 2026-12-11: base shift, working.
        $this->assertTrue(WorkSchedule::isWorkingDay($guard, '2026-12-11', []));
        // Week B Friday 2026-12-18: alternate shift, off.
        $this->assertFalse(WorkSchedule::isWorkingDay($guard, '2026-12-18', []));
        // Week B Sunday 2026-12-20: alternate shift, working.
        $this->assertTrue(WorkSchedule::isWorkingDay($guard, '2026-12-20', []));
    }

    // Approved half-day leave ka half_period badalna re-pend kare.
    public function test_half_period_change_on_approved_leave_repends(): void
    {
        $employee = $this->makeEmployee('7002', 'Staff', true);
        $leave = Leave::create([
            'employee_id' => $employee->id, 'type' => 'casual',
            'from_date' => '2026-12-15', 'to_date' => '2026-12-15',
            'reason' => 'Half day', 'half_day' => true, 'half_period' => 'first_half',
        ]);
        $leave->status = 'approved';
        $leave->save();

        $this->actingAs($this->adminUser)
            ->put(route('leaves.update', $leave), [
                'employee_id' => $employee->id, 'type' => 'casual',
                'from_date' => '2026-12-15', 'to_date' => '2026-12-15',
                'reason' => 'Half day', 'half_day' => 1, 'half_period' => 'second_half',
            ])->assertSessionHasNoErrors();

        $this->assertSame('pending', $leave->fresh()->status);
        $this->assertSame('second_half', $leave->fresh()->half_period);
    }

    // Holiday date move approved leave par: delete jaisa confirm guard lage.
    public function test_holiday_date_move_onto_approved_leave_is_blocked(): void
    {
        $employee = $this->makeEmployee('7002', 'Staff', true);
        $leave = Leave::create([
            'employee_id' => $employee->id, 'type' => 'casual',
            'from_date' => '2026-12-21', 'to_date' => '2026-12-21',
            'reason' => 'Leave', 'half_day' => false,
        ]);
        $leave->status = 'approved';
        $leave->save();
        $holiday = Holiday::create(['date' => '2026-12-22', 'name' => 'Some Holiday']);

        $this->actingAs($this->adminUser)
            ->patch(route('holidays.update', $holiday), [
                'date' => '2026-12-21', 'name' => 'Some Holiday',
            ])->assertSessionHasErrors('holiday');

        $this->assertSame('2026-12-22', Carbon::parse($holiday->fresh()->date)->toDateString());
    }

    // Confirm ke saath wahi holiday move ho jati hai (delete wala rasta).
    public function test_holiday_date_move_with_confirmation_succeeds(): void
    {
        $employee = $this->makeEmployee('7002', 'Staff', true);
        $leave = Leave::create([
            'employee_id' => $employee->id, 'type' => 'casual',
            'from_date' => '2026-12-21', 'to_date' => '2026-12-21',
            'reason' => 'Leave', 'half_day' => false,
        ]);
        $leave->status = 'approved';
        $leave->save();
        $holiday = Holiday::create(['date' => '2026-12-22', 'name' => 'Some Holiday']);

        $this->actingAs($this->adminUser)
            ->patch(route('holidays.update', $holiday), [
                'date' => '2026-12-21', 'name' => 'Some Holiday', 'confirm_update' => '1',
            ])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-21', Carbon::parse($holiday->fresh()->date)->toDateString());
    }

    // CSV quoted field mein newline: ek row hi rehni chahiye.
    public function test_csv_quoted_newline_field_parses_as_one_row(): void
    {
        $header = implode(',', EmployeeCsvService::COLUMNS);
        $csv = $header."\n"
            .'7002,"Line One'."\n".'Line Two",a@uni.local,Assistant,,,,,,,CFD Campus,,yes'."\n";
        $parsed = EmployeeCsvService::parse($csv);

        $this->assertArrayNotHasKey('error', $parsed);
        $this->assertCount(1, $parsed['rows']);
        $this->assertSame([], $parsed['rows'][0]['errors']);
        $this->assertStringContainsString('Line Two', $parsed['rows'][0]['data']['name']);
    }

    // Correction sirf Out, us din koi In hi nahi: akela Out nahi banna chahiye.
    public function test_correction_out_only_without_any_in_creates_no_punch(): void
    {
        $employee = $this->makeEmployee('7002', 'Consent', true);
        $correction = $this->makeCorrection($employee, '2026-12-11', null, '17:00');

        $this->actingAs($this->adminUser)
            ->post(route('punch-corrections.approve', $correction))
            ->assertSessionHasErrors('correction');

        $this->assertDatabaseCount('attendance_punches', 0);
    }
}
