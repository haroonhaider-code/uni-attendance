<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Night-shift correctness (H-9, review 2026-12-07).
 *
 * Raat ki shift (20:00-04:00) aadhi raat se guzarti hai, is liye
 * do hisaab galat hote the:
 * - Late: guard 00:30 In kare to late_time usi subah ki date par
 *   lagta tha (00:30 < 20:30, to 'OnTime'), jabke uska shift-day
 *   pichli shaam 20:00 se shuru hua tha - sahi jawab 'Late' hai.
 * - Day key: post-midnight 'In' apni calendar date mein girta tha,
 *   to woh pichle shift-day se pair nahi hota tha.
 *
 * Ye tests sirf night-shift ka hisaab check karte hain - day shift
 * ka Late/Present yahan NAHI check hota (woh purane tests mein hai),
 * aur My Record ka hissa yahan NAHI hai (woh doosre agent ka kaam hai).
 */
class NightShiftTest extends TestCase
{
    use RefreshDatabase;

    protected Shift $nightShift;
    protected Shift $dayShift;
    protected Employee $guard;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'Security']);
        $labs = Department::create(['name' => 'Computing Labs']);

        $this->nightShift = Shift::create([
            'name' => 'Night Guard Shift',
            'start_time' => '20:00', 'late_time' => '20:30',
            'min_exit_time' => '03:00', 'end_time' => '04:00',
            'grace_minutes' => 0, 'is_night_shift' => true,
        ]);
        $this->dayShift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
            'grace_minutes' => 0, 'is_night_shift' => false,
        ]);

        $this->guard = Employee::create([
            'employee_id' => '7002',
            'name' => 'Night Guard',
            'designation' => 'Security Guard',
            'department_id' => $dept->id,
            'shift_id' => $this->nightShift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->guard->role = 'employee';
        $this->guard->save();

        $adminEmployee = Employee::create([
            'employee_id' => '7001',
            'name' => 'Admin User',
            'designation' => 'Assistant',
            'department_id' => $labs->id,
            'shift_id' => $this->dayShift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $adminEmployee->role = 'employee';
        $adminEmployee->save();

        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
            'employee_id' => $adminEmployee->id,
        ]);
        $this->adminUser->role = 'admin';
        $this->adminUser->save();
    }

    /** H-9: 00:30 wala In pichli shaam 20:00 shift ke liye Late hai. */
    public function test_is_late_anchors_on_shift_day_for_night_shift(): void
    {
        // 2026-11-30 Monday hai (shift-day), In 2026-12-01 00:30 hai.
        $this->assertTrue(
            WorkSchedule::isLate('2026-12-01 00:30:00', $this->nightShift, '2026-11-30'),
            'Guard 00:30 aaya, shift-day 20:00 se shuru - Late hona chahiye.'
        );
        // Shift-day na diya jaye to purana hisaab rehta hai (punch ki
        // apni date) - ye purane callers ke liye backward compatible hai.
        $this->assertFalse(WorkSchedule::isLate('2026-12-01 00:30:00', $this->nightShift));
    }

    /** H-9: waqt par aane wala guard Late nahi, der se aane wala Late hai. */
    public function test_is_late_on_time_and_late_evening_arrivals(): void
    {
        $this->assertFalse(WorkSchedule::isLate('2026-11-30 20:15:00', $this->nightShift, '2026-11-30'));
        $this->assertTrue(WorkSchedule::isLate('2026-11-30 20:45:00', $this->nightShift, '2026-11-30'));
        // Day shift par shift-day ka koi farq nahi parta.
        $this->assertFalse(WorkSchedule::isLate('2026-11-30 09:30:00', $this->dayShift, '2026-11-30'));
        $this->assertTrue(WorkSchedule::isLate('2026-11-30 10:30:00', $this->dayShift, '2026-11-30'));
    }

    /** H-9: post-midnight 'In' pichle shift-day ka hai, naye din ka nahi. */
    public function test_shift_day_key_rekeys_post_midnight_in_to_previous_day(): void
    {
        $in = new AttendancePunch(['punch_time' => '2026-12-01 00:30:00', 'punch_type' => 'in']);
        $out = new AttendancePunch(['punch_time' => '2026-12-01 04:00:00', 'punch_type' => 'out']);
        $eveningIn = new AttendancePunch(['punch_time' => '2026-11-30 20:15:00', 'punch_type' => 'in']);

        $this->assertSame('2026-11-30', WorkSchedule::shiftDayKey($in, $this->nightShift));
        $this->assertSame('2026-11-30', WorkSchedule::shiftDayKey($out, $this->nightShift));
        $this->assertSame('2026-11-30', WorkSchedule::shiftDayKey($eveningIn, $this->nightShift));

        // Day shift par punch ki apni calendar date hi rehti hai.
        $this->assertSame('2026-12-01', WorkSchedule::shiftDayKey($in, $this->dayShift));
    }

    /** H-9: Daily Report par 00:30 wala guard Late dikhe, OnTime nahi. */
    public function test_daily_report_shows_late_for_post_midnight_arrival(): void
    {
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => '2026-12-01 00:30:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => '2026-12-01 04:00:00', 'punch_type' => 'out', 'source' => 'biometric']);

        $response = $this->actingAs($this->adminUser)->get(route('reports.daily', ['date' => '2026-11-30']));
        $response->assertOk();
        $rows = $response->original->getData()['rows'];
        $guardRow = collect($rows)->firstWhere('employee_id', '7002');

        $this->assertNotNull($guardRow, 'Guard ki row report mein honi chahiye.');
        $this->assertSame('Late', $guardRow['status']);
        $this->assertSame('12:30 AM', $guardRow['first_in']);
    }

    /**
     * H-9: wahi 00:30 wala 'In' agle din (2026-12-01) ki row mein
     * Present NAHI banana chahiye - har punch exactly ek shift-day
     * mein gina jata hai. 2026-12-01 ko guard ki apni shift ke liye
     * koi punch nahi, to woh din 'Absent' hai.
     */
    public function test_daily_report_does_not_double_count_next_day(): void
    {
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => '2026-12-01 00:30:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => '2026-12-01 04:00:00', 'punch_type' => 'out', 'source' => 'biometric']);

        $response = $this->actingAs($this->adminUser)->get(route('reports.daily', ['date' => '2026-12-01']));
        $response->assertOk();
        $rows = $response->original->getData()['rows'];
        $guardRow = collect($rows)->firstWhere('employee_id', '7002');

        $this->assertNotNull($guardRow, 'Guard ki row report mein honi chahiye.');
        $this->assertSame('Absent', $guardRow['status']);
        $this->assertNull($guardRow['first_in']);
    }

    /** H-9: waqt par aane wala guard Daily Report par Present dikhe. */
    public function test_daily_report_shows_present_for_on_time_night_arrival(): void
    {
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => '2026-12-02 20:15:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => '2026-12-03 04:00:00', 'punch_type' => 'out', 'source' => 'biometric']);

        $response = $this->actingAs($this->adminUser)->get(route('reports.daily', ['date' => '2026-12-02']));
        $response->assertOk();
        $rows = $response->original->getData()['rows'];
        $guardRow = collect($rows)->firstWhere('employee_id', '7002');

        $this->assertNotNull($guardRow, 'Guard ki row report mein honi chahiye.');
        $this->assertSame('Present', $guardRow['status']);
        $this->assertSame('08:15 PM', $guardRow['first_in']);
    }

    /** H-9: monthly payroll mein 00:30 wala din Late gina jaye (late_days = 1). */
    public function test_monthly_report_counts_post_midnight_arrival_as_late(): void
    {
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => '2026-12-01 00:30:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => '2026-12-01 04:00:00', 'punch_type' => 'out', 'source' => 'biometric']);

        $response = $this->actingAs($this->adminUser)->get(route('reports.monthly', ['month' => '2026-11']));
        $response->assertOk();
        $rows = $response->original->getData()['rows'];
        $guardRow = collect($rows)->firstWhere('employee_id', '7002');

        $this->assertNotNull($guardRow, 'Guard ki row report mein honi chahiye.');
        $this->assertSame(1, (int) $guardRow['late_days']);
        $this->assertSame(1.0, (float) $guardRow['present_days']);
    }
}
