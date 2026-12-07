<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Merge-time fixes (2026-12-07, coordinator merge of the three fix
 * branches). Ye tests sirf merge waale hisse check karte hain - har
 * branch ke apne tests uski apni file mein hain.
 *
 * - M-21: head_approved leave bhi on-leave hai (Daily Report,
 *   employee dashboard My Today, My Month). Sirf 'approved' ginne
 *   se Head-approved chhutti wala din Absent dikhta tha.
 * - H-9 (mySummary half): kal subah ka 'In' bhi isi shift-day ka
 *   hai - guard 00:30 In kare to My Today mein Late dikhe.
 *
 * Ye file balance/approval flow NAHI check karti - head_approved
 * ka balance ya overlap hisaab yahan NAHI hai (woh LeaveController
 * ka kaam hai, aur review ne usko flag bhi nahi kiya).
 */
class MergeFixesTest extends TestCase
{
    use RefreshDatabase;

    protected Shift $dayShift;

    protected Shift $nightShift;

    protected Employee $employee;

    protected Employee $guard;

    protected User $adminUser;

    protected User $employeeUser;

    protected User $guardUser;

    protected function setUp(): void
    {
        parent::setUp();

        // 2026-11-30 Monday hai (shift-day), 2026-12-07 bhi Monday hai.
        Carbon::setTestNow('2026-11-30 10:00:00');

        $dept = Department::create(['name' => 'Computing Labs']);
        $security = Department::create(['name' => 'Security']);

        $this->dayShift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
            'grace_minutes' => 0, 'is_night_shift' => false,
        ]);
        $this->nightShift = Shift::create([
            'name' => 'Night Guard Shift',
            'start_time' => '20:00', 'late_time' => '20:30',
            'min_exit_time' => '03:00', 'end_time' => '04:00',
            'grace_minutes' => 0, 'is_night_shift' => true,
        ]);

        $this->employee = Employee::create([
            'employee_id' => '7001', 'name' => 'Day Employee',
            'designation' => 'Assistant', 'department_id' => $dept->id,
            'shift_id' => $this->dayShift->id, 'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->employee->role = 'employee';
        $this->employee->save();

        $this->guard = Employee::create([
            'employee_id' => '7002', 'name' => 'Night Guard',
            'designation' => 'Security Guard', 'department_id' => $security->id,
            'shift_id' => $this->nightShift->id, 'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->guard->role = 'employee';
        $this->guard->save();

        // Admin standalone hai (kisi employee se linked nahi) - ek
        // employee_id sirf ek login se link ho sakta hai (UNIQUE),
        // is liye admin aur employee dono ko 7001 se link nahi kar
        // sakte. Daily Report ke liye admin ko link ki zaroorat bhi
        // nahi.
        $this->adminUser = User::factory()->create([
            'name' => 'Admin User', 'email' => 'admin@uni.local',
            'employee_id' => null,
        ]);
        $this->adminUser->role = 'admin';
        $this->adminUser->save();

        $this->employeeUser = User::factory()->create([
            'name' => 'Day Employee', 'email' => 'emp@uni.local',
            'employee_id' => $this->employee->id,
        ]);
        $this->employeeUser->role = 'employee';
        $this->employeeUser->save();

        $this->guardUser = User::factory()->create([
            'name' => 'Night Guard', 'email' => 'guard@uni.local',
            'employee_id' => $this->guard->id,
        ]);
        $this->guardUser->role = 'employee';
        $this->guardUser->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** M-21: Daily Report par head_approved leave 'On leave' dikhe. */
    public function test_daily_report_shows_on_leave_for_head_approved_leave(): void
    {
        $leave = Leave::create([
            'employee_id' => $this->employee->id, 'type' => 'casual',
            'from_date' => '2026-11-30', 'to_date' => '2026-11-30',
            'reason' => 'Head approved test leave',
        ]);
        $leave->status = 'head_approved';
        $leave->save();

        $response = $this->actingAs($this->adminUser)
            ->get(route('reports.daily', ['date' => '2026-11-30']));
        $response->assertOk();

        $rows = $response->original->getData()['rows'];
        $row = collect($rows)->firstWhere('employee_id', '7001');

        $this->assertNotNull($row, 'Employee ki row report mein honi chahiye.');
        $this->assertSame('On leave', $row['status'], 'Head-approved leave On leave dikhni chahiye, Absent nahi.');
        $this->assertSame(1, $response->original->getData()['summary']['on_leave']);
    }

    /** M-21: employee dashboard My Today mein head_approved 'On leave' dikhe. */
    public function test_employee_dashboard_shows_on_leave_for_head_approved_leave(): void
    {
        $leave = Leave::create([
            'employee_id' => $this->employee->id, 'type' => 'casual',
            'from_date' => '2026-11-30', 'to_date' => '2026-11-30',
            'reason' => 'Head approved test leave',
        ]);
        $leave->status = 'head_approved';
        $leave->save();

        $response = $this->actingAs($this->employeeUser)->get(route('dashboard'));
        $response->assertOk();

        $myToday = $response->original->getData()['myToday'];
        $this->assertSame('On leave', $myToday['status'], 'Head-approved leave par My Today On leave hona chahiye, Absent nahi.');
        $this->assertGreaterThanOrEqual(1, $response->original->getData()['myMonth']['leave_days']);
    }

    /** H-9 (mySummary half): kal subah 00:30 wala In isi shift-day ka hai. */
    public function test_my_today_counts_post_midnight_in_for_night_shift(): void
    {
        \App\Models\AttendancePunch::create([
            'employee_id' => '7002', 'punch_time' => '2026-12-01 00:30:00',
            'punch_type' => 'in', 'source' => 'biometric',
        ]);
        \App\Models\AttendancePunch::create([
            'employee_id' => '7002', 'punch_time' => '2026-12-01 04:00:00',
            'punch_type' => 'out', 'source' => 'biometric',
        ]);

        $response = $this->actingAs($this->guardUser)->get(route('dashboard'));
        $response->assertOk();

        $myToday = $response->original->getData()['myToday'];
        $this->assertSame('2026-12-01 00:30:00', (string) $myToday['first_in'], 'Kal subah wala In aaj ki shift ka first In hona chahiye.');
        $this->assertSame('Late', $myToday['status'], '00:30 In 20:00 shift ke liye Late hai, OnTime nahi.');
    }
}
