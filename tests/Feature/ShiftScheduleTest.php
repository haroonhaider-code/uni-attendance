<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\OvertimeApproval;
use App\Models\Shift;
use App\Models\User;
use App\Services\DayHours;
use App\Services\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Shift schedule tests (2026-12-05, Haroon ki clarification:
 * Sat/Sun sirf REGULAR staff ke liye off hain — Security aur
 * Maintenance staff weekend par bhi aate hain).
 *
 * Har test apna data khud banata hai; dates FIXED hain taake
 * weekday assertions deterministic rahein (aaj ki date par
 * depend nahi karte):
 *   2026-12-04 = Friday, 2026-12-05 = Saturday,
 *   2026-12-06 = Sunday, 2026-12-07 = Monday,
 *   2026-12-08 = Tuesday, 2026-12-10 = Thursday,
 *   2026-12-11 = Friday, 2026-12-12 = Saturday,
 *   2026-12-13 = Sunday, 2026-12-14 = Monday.
 * (Carbon se verify kiya gaya hai — neeche pehle test mein
 * dayOfWeekIso assertions bhi hain taake ghalat weekday
 * kabhi chup kar pass na ho.)
 *
 * Run: php artisan test --filter=ShiftScheduleTest
 * (Uses the phpunit.xml SQLite in-memory database; never run
 * against the live database.)
 */
class ShiftScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $regularShift;
    protected Employee $adminEmployee;
    protected Employee $secondAdminEmployee;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $secondAdminUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        // Regular Mon-Fri shift: Sat (6) + Sun (7) off.
        $this->regularShift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
            'off_days' => [6, 7],
        ]);

        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->secondAdminEmployee = $this->makeEmployee('7008', 'Second Admin');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'super_admin');
        $this->secondAdminUser = $this->makeUser('admin2@uni.local', $this->secondAdminEmployee, 'admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function makeEmployee(string $code, string $name, ?Shift $shift = null, array $extra = []): Employee
    {
        $employee = Employee::create(array_merge([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $this->dept->id,
            'shift_id' => ($shift ?? $this->regularShift)->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ], $extra));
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

    protected function makeShift(string $name, array $attrs = []): Shift
    {
        return Shift::create(array_merge([
            'name' => $name,
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ], $attrs));
    }

    protected function punch(string $code, string $at, string $type): AttendancePunch
    {
        return AttendancePunch::create([
            'employee_id' => $code,
            'punch_time' => $at,
            'punch_type' => $type,
            'source' => 'biometric',
        ]);
    }

    protected function casualUsed(Employee $employee): float
    {
        return (float) (LeaveBalance::where('employee_id', $employee->id)
            ->where('year', 2026)->where('type', 'casual')->first()?->used ?? 0);
    }

    /** Dates pehle verify karo — ghalat weekday par baaki assertions ka koi matlab nahi. */
    public function test_mon_fri_saturday_sunday_are_off_and_fri_mon_leave_costs_two_days(): void
    {
        // Calendar guard: 2026-12-05 Saturday (6), 2026-12-06 Sunday (7), 2026-12-07 Monday (1).
        $this->assertSame(6, Carbon::parse('2026-12-05')->dayOfWeekIso);
        $this->assertSame(7, Carbon::parse('2026-12-06')->dayOfWeekIso);
        $this->assertSame(1, Carbon::parse('2026-12-07')->dayOfWeekIso);
        $this->assertSame(5, Carbon::parse('2026-12-04')->dayOfWeekIso);

        $staff = $this->staffEmployee->fresh();

        $this->assertTrue(WorkSchedule::isOffDay($staff, '2026-12-05'));
        $this->assertTrue(WorkSchedule::isOffDay($staff, '2026-12-06'));
        $this->assertFalse(WorkSchedule::isWorkingDay($staff, '2026-12-05'));
        $this->assertFalse(WorkSchedule::isWorkingDay($staff, '2026-12-06'));
        $this->assertTrue(WorkSchedule::isWorkingDay($staff, '2026-12-04')); // Friday kaam ka din
        $this->assertTrue(WorkSchedule::isWorkingDay($staff, '2026-12-07')); // Monday kaam ka din

        // Leave Fri 2026-12-04 -> Mon 2026-12-07 = Fri + Mon = 2 din, 4 nahi.
        $this->assertSame(2.0, WorkSchedule::workingDaysInRange($staff, '2026-12-04', '2026-12-07'));
    }

    /** 7 din kaam wali shift (off_days=[]): Saturday bhi working day hai. */
    public function test_seven_day_shift_saturday_is_working_and_sat_sun_leave_costs_two_days(): void
    {
        $sevenDayShift = $this->makeShift('Security Shift', ['off_days' => []]);
        $guard = $this->makeEmployee('7010', 'Guard User', $sevenDayShift);

        $this->assertFalse(WorkSchedule::isOffDay($guard, '2026-12-05'));
        $this->assertFalse(WorkSchedule::isOffDay($guard, '2026-12-06'));
        $this->assertTrue(WorkSchedule::isWorkingDay($guard, '2026-12-05'));
        $this->assertTrue(WorkSchedule::isWorkingDay($guard, '2026-12-06'));

        // Leave Sat 2026-12-05 -> Sun 2026-12-06 = 2 din (donon working).
        $this->assertSame(2.0, WorkSchedule::workingDaysInRange($guard, '2026-12-05', '2026-12-06'));
    }

    /** Employee override jeetta hai: Friday off, Saturday working — shift ka Sat off override nahi karta. */
    public function test_employee_friday_override_makes_friday_off_and_saturday_working(): void
    {
        $employee = $this->makeEmployee('7011', 'Friday Off User', null, ['off_days' => [5]]);

        $this->assertSame([5], WorkSchedule::offDaysFor($employee));
        $this->assertTrue(WorkSchedule::isOffDay($employee, '2026-12-04')); // Friday off
        $this->assertFalse(WorkSchedule::isOffDay($employee, '2026-12-05')); // Saturday kaam
        $this->assertTrue(WorkSchedule::isWorkingDay($employee, '2026-12-05'));
        $this->assertFalse(WorkSchedule::isWorkingDay($employee, '2026-12-04'));

        // Fri -> Sat range mein sirf Saturday gina jata hai = 1 din.
        $this->assertSame(1.0, WorkSchedule::workingDaysInRange($employee, '2026-12-04', '2026-12-05'));
    }

    /** Holiday working day nahi hota — us din ki leave 0 din kharch karti hai. */
    public function test_holiday_is_not_a_working_day_and_leave_over_holiday_skips_it(): void
    {
        Holiday::create(['date' => '2026-12-07', 'name' => 'Test Holiday']); // Monday, warna working day hota

        $staff = $this->staffEmployee->fresh();

        $this->assertTrue(WorkSchedule::isHoliday('2026-12-07'));
        $this->assertFalse(WorkSchedule::isWorkingDay($staff, '2026-12-07'));
        $this->assertSame('holiday', WorkSchedule::dayKind($staff, '2026-12-07'));

        // Sirf holiday wale din ki leave = 0 din.
        $this->assertSame(0.0, WorkSchedule::workingDaysInRange($staff, '2026-12-07', '2026-12-07'));
        // Holiday (Mon) + Tuesday = sirf Tuesday gina jata hai = 1 din.
        $this->assertSame(1.0, WorkSchedule::workingDaysInRange($staff, '2026-12-07', '2026-12-08'));
    }

    /** Night shift: subah 12 se pehle ka Out pichle din ki shift ka hai; DayHours usay pair karta hai. */
    public function test_night_shift_out_before_noon_belongs_to_previous_shift_day(): void
    {
        $nightShift = $this->makeShift('Night Shift', [
            'start_time' => '20:00', 'late_time' => '20:30',
            'min_exit_time' => '02:00', 'end_time' => '04:00',
            'is_night_shift' => true,
        ]);
        $this->staffEmployee->update(['shift_id' => $nightShift->id]);

        $in = $this->punch('7002', '2026-12-07 20:00:00', 'in');
        $out = $this->punch('7002', '2026-12-08 03:00:00', 'out');

        // Out agle din subah 03:00 ka hai, lekin shift-day 2026-12-07 hai.
        $this->assertSame('2026-12-07', WorkSchedule::shiftDayKey($out, $nightShift));
        $this->assertSame('2026-12-07', WorkSchedule::shiftDayKey($in, $nightShift));

        // Day shift mein wahi Out apni calendar date par rehta.
        // NOTE: $out row hi reuse karo — dobara punch() NAHI: wahi
        // (employee 7002, 2026-12-08 03:00:00, 'out', biometric,
        // device_serial NULL) dobara insert karne par
        // punches_dedup_unique UNIQUE constraint fail hota hai.
        // shiftDayKey() sirf $punch + $shift dekhta hai, is liye
        // wahi row day shift ke liye bhi sahi jawab deti hai.
        $this->assertSame('2026-12-08', WorkSchedule::shiftDayKey($out, $this->regularShift));

        // DayHours: shift-day key se group karo to In+Out pair hote hain — 20:00 -> 03:00 = 7 ghante.
        $punches = AttendancePunch::where('employee_id', '7002')
            ->whereIn('id', [$in->id, $out->id])
            ->orderBy('punch_time')->get();
        $grouped = $punches->groupBy(fn ($p) => WorkSchedule::shiftDayKey($p, $nightShift));
        $this->assertArrayHasKey('2026-12-07', $grouped->all());
        $hours = DayHours::calculate($grouped['2026-12-07']);
        $this->assertSame(7.0, (float) $hours['effective']);
        $this->assertSame(7.0, (float) $hours['gross']);
    }

    /**
     * Weekend punch -> 'Weekend Work', effective minutes OT flow mein,
     * sync command ek PENDING row banata hai (dobara run par doosri
     * nahi), approve karne par payroll CSV mein approved OT 8 ghante.
     */
    public function test_weekend_punch_syncs_pending_overtime_once_and_approved_ot_counts_in_payroll(): void
    {
        Carbon::setTestNow('2026-12-07 09:00:00'); // Monday — December report ka scope yahin tak hai
        $staff = $this->staffEmployee->fresh();

        // Saturday 2026-12-05, 09:00 -> 17:00 = 8 ghante kaam (off day par).
        $this->punch('7002', '2026-12-05 09:00:00', 'in');
        $this->punch('7002', '2026-12-05 17:00:00', 'out');

        $this->assertSame('Weekend Work', WorkSchedule::dayStatus($staff, '2026-12-05', ['has_punch' => true]));
        $this->assertSame(480, WorkSchedule::weekendWorkMinutes($staff, '2026-12-05'));

        $exitCode = Artisan::call('overtime:sync-weekend-work', ['--date' => '2026-12-05']);
        $this->assertSame(0, $exitCode);
        $this->assertDatabaseHas('overtime_approvals', [
            'employee_id' => $staff->id, 'date' => '2026-12-05', 'minutes' => 480, 'status' => 'pending',
        ]);

        // Dobara run — doosri row nahi banti (idempotent).
        Artisan::call('overtime:sync-weekend-work', ['--date' => '2026-12-05']);
        $this->assertSame(1, OvertimeApproval::where('employee_id', $staff->id)->where('date', '2026-12-05')->count());

        // Approve (admin, apni entry nahi — self-decision block nahi
        // lagta). Maker-checker (Haroon, 2026-12-06, Phase 3): the
        // first admin's approve only FILES the request — the entry
        // stays pending until a SECOND admin approves it in the
        // queue.
        $approval = OvertimeApproval::where('employee_id', $staff->id)->where('date', '2026-12-05')->firstOrFail();
        $response = $this->actingAs($this->adminUser)
            ->post(route('overtime-approvals.approve', $approval));
        $response->assertRedirect(route('approvals.index'));
        $this->assertSame('pending', $approval->fresh()->status);

        $request = \App\Models\ApprovalRequest::query()->where('action', 'overtime.approve')->firstOrFail();
        $response = $this->actingAs($this->secondAdminUser)
            ->post(route('approvals.approve', $request));
        $response->assertRedirect(route('approvals.index'));
        $this->assertSame('approved', $approval->fresh()->status);

        // Payroll CSV (December): approved OT 480 min = 8 ghante; unapproved 0.
        $response = $this->actingAs($this->adminUser)->get(route('reports.payroll.csv', ['month' => '2026-12']));
        $response->assertOk();
        $lines = array_values(array_filter(array_map('trim', explode("\n", trim($response->streamedContent())))));
        $header = str_getcsv(array_shift($lines));
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = array_combine($header, str_getcsv($line));
        }
        $row = collect($rows)->firstWhere('Employee ID', '7002');
        $this->assertNotNull($row);
        $this->assertSame('8', $row['OT Hours (Approved)']);
        $this->assertSame('0', $row['OT Hours (Unapproved - Not Counted)']);
    }

    /** Sirf off days (Sat-Sun) par leave file nahi hoti — 0 working days, reject. */
    public function test_leave_only_on_off_days_is_rejected(): void
    {
        Carbon::setTestNow('2026-12-03 09:00:00'); // Thursday — leave ki dates aane wali hain

        $response = $this->actingAs($this->staffUser)->post(route('leaves.store'), [
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-05', // Saturday
            'to_date' => '2026-12-06',   // Sunday
            'reason' => 'Weekend-only leave.',
        ]);

        $response->assertSessionHasErrors('from_date');
        $this->assertDatabaseCount('leaves', 0);
    }

    /** Fri-Mon leave approve ho to balance se sirf Fri+Mon = 2 din kat te hain, 4 nahi. */
    public function test_fri_mon_leave_approved_consumes_only_two_days(): void
    {
        Carbon::setTestNow('2026-12-03 09:00:00'); // Thursday — leave ki dates aane wali hain

        $response = $this->actingAs($this->staffUser)->post(route('leaves.store'), [
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-04', // Friday
            'to_date' => '2026-12-07',   // Monday
            'reason' => 'Fri-Mon leave.',
        ]);
        $response->assertRedirect(route('leaves.index'));
        $leave = Leave::where('employee_id', $this->staffEmployee->id)->where('status', 'pending')->firstOrFail();

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Approved for test.']);
        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(2.0, $this->casualUsed($this->staffEmployee));
    }

    /** Joining date se pehle ka din kabhi working nahi — is liye kabhi Absent bhi nahi. */
    public function test_employee_is_never_absent_before_joining_date(): void
    {
        // Joining Thursday 2026-12-10; us se pehle ke din check karo.
        $joiner = $this->makeEmployee('7012', 'New Joiner', null, ['joining_date' => '2026-12-10']);

        $this->assertTrue(WorkSchedule::isBeforeJoining($joiner, '2026-12-07'));
        $this->assertFalse(WorkSchedule::isWorkingDay($joiner, '2026-12-07'));
        $this->assertSame('before_joining', WorkSchedule::dayKind($joiner, '2026-12-07'));
        $this->assertTrue(WorkSchedule::isWorkingDay($joiner, '2026-12-10')); // joining wale din se kaam shuru

        // Monthly report (asliyat ka rasta): 2026-12-14 tak joining ke
        // baad sirf 3 working days hain (Thu 10, Fri 11, Mon 14) —
        // Dec 1-9 ke 7 working days absent mein gine hi nahi.
        Carbon::setTestNow('2026-12-14 09:00:00');
        $response = $this->actingAs($this->adminUser)->get(route('reports.monthly', ['month' => '2026-12']));
        $response->assertOk();
        $rows = $response->original->getData()['rows'];
        $row = collect($rows)->firstWhere('employee_id', '7012');
        $this->assertNotNull($row);
        $this->assertSame(3, (int) $row['working_days']);
        $this->assertSame(3, (int) $row['absent_days']); // 10 nahi — joining se pehle absent nahi
    }

    /** Approved leave wala din 'On leave', holiday 'Holiday' — donon kabhi 'Absent' nahi. */
    public function test_approved_leave_day_is_on_leave_and_holiday_is_holiday_never_absent(): void
    {
        $staff = $this->staffEmployee->fresh();

        $this->assertSame('On leave', WorkSchedule::dayStatus($staff, '2026-12-07', ['on_leave' => true]));
        $this->assertSame('On leave', WorkSchedule::dayStatus($staff, '2026-12-07', ['on_leave' => true, 'has_punch' => false, 'day_ended' => true]));

        Holiday::create(['date' => '2026-12-08', 'name' => 'Test Holiday']);
        $this->assertSame('Holiday', WorkSchedule::dayStatus($staff, '2026-12-08', ['has_punch' => false, 'day_ended' => true]));

        // Monthly report: Monday 2026-12-07 ki approved leave absent
        // mein nahi gini — Dec 1-7 mein 5 working days, 1 leave,
        // to absent 4 (5 nahi).
        $leave = Leave::create([
            'employee_id' => $staff->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-07',
            'reason' => 'Approved leave test',
            'half_day' => false,
        ]);
        // 'status' is NOT mass-assignable — explicit assignment only.
        $leave->status = 'approved';
        $leave->save();

        Carbon::setTestNow('2026-12-07 18:00:00');
        $response = $this->actingAs($this->adminUser)->get(route('reports.monthly', ['month' => '2026-12']));
        $response->assertOk();
        $rows = $response->original->getData()['rows'];
        $row = collect($rows)->firstWhere('employee_id', '7002');
        $this->assertNotNull($row);
        $this->assertSame(1.0, (float) $row['leave_casual']);
        $this->assertSame(4, (int) $row['absent_days']);
    }

    /** Rotating pattern: anchor Mon 2026-12-07, cycle 6, off positions [5,6] — off anchor+4 aur anchor+5 par, anchor+6 working. */
    public function test_rotating_maintenance_pattern_off_days_fall_on_anchor_plus_four_and_five(): void
    {
        $rotating = $this->makeShift('Maintenance Shift', [
            'pattern_type' => 'rotating',
            'rotation_cycle_days' => 6,
            'rotation_anchor_date' => '2026-12-07',
            'rotation_off_positions' => [5, 6],
        ]);
        $worker = $this->makeEmployee('7013', 'Maintenance User', $rotating);

        $this->assertTrue($rotating->isRotating());
        $this->assertFalse(WorkSchedule::isOffDay($worker, '2026-12-07')); // anchor, position 1 — kaam
        $this->assertFalse(WorkSchedule::isOffDay($worker, '2026-12-08')); // position 2 — kaam
        $this->assertFalse(WorkSchedule::isOffDay($worker, '2026-12-10')); // position 4 — kaam
        $this->assertTrue(WorkSchedule::isOffDay($worker, '2026-12-11'));  // anchor+4, position 5 — off
        $this->assertTrue(WorkSchedule::isOffDay($worker, '2026-12-12'));  // anchor+5, position 6 — off
        $this->assertFalse(WorkSchedule::isOffDay($worker, '2026-12-13')); // anchor+6, position 1 — kaam
    }

    /**
     * Seeded Security + Maintenance shifts — seeder source se verify.
     *
     * $this->seed() yahan NAHI chalaya: DatabaseSeeder ko fresh
     * install par ADMIN_PASSWORD chahiye hota hai (warna
     * RuntimeException), aur phpunit.xml mein ADMIN_PASSWORD set
     * nahi hai — is liye seeding test mein toot jati. Is ke bajaye
     * shifts seeder wali values se haath se banayi gayi hain, aur
     * seeder file mein wohi definitions maujood hain ye assert
     * kiya gaya hai.
     */
    public function test_seeded_security_and_maintenance_shifts_exist_with_correct_schedule_fields(): void
    {
        $security = $this->makeShift('Security Shift', [
            'start_time' => '20:00', 'late_time' => '20:30',
            'min_exit_time' => '02:00', 'end_time' => '04:00',
            'is_night_shift' => true, 'off_days' => [],
        ]);
        $maintenance = $this->makeShift('Maintenance Shift', [
            'start_time' => '08:00', 'late_time' => '08:30',
            'min_exit_time' => '12:00', 'end_time' => '16:00',
            'pattern_type' => 'rotating',
            'rotation_cycle_days' => 6,
            'rotation_anchor_date' => '2026-12-07',
            'rotation_off_positions' => [5, 6],
        ]);

        $this->assertSame([], $security->fresh()->off_days);
        $this->assertTrue((bool) $security->fresh()->is_night_shift);
        $this->assertSame('rotating', $maintenance->fresh()->pattern_type);
        $this->assertSame(6, (int) $maintenance->fresh()->rotation_cycle_days);
        $this->assertSame('2026-12-07', Carbon::parse($maintenance->fresh()->rotation_anchor_date)->toDateString());
        $this->assertSame([5, 6], $maintenance->fresh()->rotation_off_positions);

        // Seeder mein yahi dono shifts yahi values ke saath likhi hain.
        $seeder = file_get_contents(database_path('seeders/DatabaseSeeder.php'));
        $this->assertStringContainsString("'name' => 'Security Shift'", $seeder);
        $this->assertStringContainsString("'is_night_shift' => true, 'off_days' => []", $seeder);
        $this->assertStringContainsString("'name' => 'Maintenance Shift'", $seeder);
        $this->assertStringContainsString("'pattern_type' => 'rotating'", $seeder);
        $this->assertStringContainsString("'rotation_cycle_days' => 6", $seeder);
        $this->assertStringContainsString("'rotation_anchor_date' => '2026-12-07'", $seeder);
        $this->assertStringContainsString("'rotation_off_positions' => [5, 6]", $seeder);
    }

    /** Mon-Fri employee: Saturday bina punch ke 'Weekend', past Monday bina punch ke 'Absent'. */
    public function test_no_punch_on_saturday_is_weekend_and_on_past_monday_is_absent(): void
    {
        $staff = $this->staffEmployee->fresh();

        $this->assertSame('Weekend', WorkSchedule::dayStatus($staff, '2026-12-05', ['has_punch' => false, 'day_ended' => true]));
        $this->assertSame('Absent', WorkSchedule::dayStatus($staff, '2026-12-07', ['has_punch' => false, 'day_ended' => true]));
        // Din abhi khatam nahi hua to Monday bhi 'Absent' nahi — 'Not yet'.
        $this->assertSame('Not yet', WorkSchedule::dayStatus($staff, '2026-12-07', ['has_punch' => false, 'day_ended' => false]));
    }

    /**
     * Guard roster (2026-12-06): alternate_shift_id par koi DB FK
     * nahi hai (SQLite rebuild trap, migration 000001) — shift
     * delete par Shift model khud alternate NULL karta hai. Guard
     * ki base shift waisi hi rehti hai, woh kabhi orphan nahi hota.
     */
    public function test_deleting_alternate_shift_nulls_alternate_shift_id_and_keeps_base_shift(): void
    {
        $dayShift = $this->makeShift('Guard Day Shift', ['off_days' => []]);

        $nightShift = $this->makeShift('Guard Night Shift', [
            'start_time' => '20:00', 'late_time' => '20:30',
            'min_exit_time' => '02:00', 'end_time' => '04:00',
            'is_night_shift' => true, 'off_days' => [],
        ]);

        $guard = $this->makeEmployee('7014', 'Guard Rotation User', $dayShift, [
            'alternate_shift_id' => $nightShift->id,
            'rotation_anchor_date' => '2026-12-07',
        ]);

        $this->assertSame($nightShift->id, (int) $guard->fresh()->alternate_shift_id);

        $response = $this->actingAs($this->adminUser)->delete(route('shifts.destroy', $nightShift));

        $response->assertRedirect(route('shifts.index'));
        $this->assertDatabaseMissing('shifts', ['id' => $nightShift->id]);
        $this->assertNull($guard->fresh()->alternate_shift_id);
        $this->assertSame($dayShift->id, (int) $guard->fresh()->shift_id);
    }
}
