<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\AutoCheckoutSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Shift;
use App\Services\AutoCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Feature tests for Auto Check-Out (Haroon, 2026-12-04).
 *
 * Run: php artisan test --filter=AutoCheckoutTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 *
 * 2026-12-07 is a Monday, 2026-12-05 a Saturday - the dates below
 * are chosen so weekday/weekend cases are exact, not assumed.
 */
class AutoCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $staffEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
            'auto_checkout_enabled' => true,
        ]);

        $this->staffEmployee = Employee::create([
            'employee_id' => '7002',
            'name' => 'Staff User',
            'designation' => 'Assistant',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->staffEmployee->role = 'employee';
        $this->staffEmployee->save();
        $this->staffEmployee = $this->staffEmployee->fresh();
    }

    protected function enableGlobal(int $grace = 0): void
    {
        AutoCheckoutSetting::create(['is_enabled' => true, 'grace_minutes' => $grace]);
    }

    protected function punchIn(string $code, string $at, string $source = 'biometric'): AttendancePunch
    {
        // Master Report 10: verification_* are NOT mass-assignable
        // on AttendancePunch - explicit assignment after create().
        $punch = AttendancePunch::create([
            'employee_id' => $code,
            'punch_time' => $at,
            'punch_type' => 'in',
            'source' => $source,
            'device_serial' => null,
        ]);
        $punch->verification_factors = 'fingerprint';
        $punch->verification_status = 'verified';
        $punch->save();

        return $punch;
    }

    protected function autoOuts(string $code): array
    {
        return AttendancePunch::where('employee_id', $code)
            ->where('punch_type', 'out')
            ->where('source', 'auto')
            ->orderBy('punch_time')
            ->get()
            ->all();
    }

    /** Global switch OFF (default) => nothing runs, even for an opted-in shift. */
    public function test_does_nothing_when_globally_disabled(): void
    {
        $this->punchIn('7002', '2026-12-07 09:00:00');

        $summary = AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertFalse($summary['enabled']);
        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** In at 09:00, no Out, now past end + grace => auto Out at end + grace, marked 'auto'. */
    public function test_checks_out_at_shift_end_plus_grace(): void
    {
        $this->enableGlobal(30);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        $summary = AutoCheckoutService::run(Carbon::parse('2026-12-07 17:31:00'));

        $this->assertTrue($summary['enabled']);
        $this->assertSame(['7002'], $summary['checked_out']);
        $outs = $this->autoOuts('7002');
        $this->assertCount(1, $outs);
        $this->assertSame('2026-12-07 17:30:00', Carbon::parse($outs[0]->punch_time)->format('Y-m-d H:i:s'));
        $this->assertNull($outs[0]->device_serial);
        $this->assertSame('not_applicable', $outs[0]->verification_status);
        $this->assertStringContainsString('Auto check-out', (string) $outs[0]->note);
        $this->assertStringContainsString('Not a biometric punch', (string) $outs[0]->note);
        // Every auto check-out is audit-logged.
        $this->assertSame(1, AuditLog::where('action', 'punch.auto_checkout')->count());
    }

    /** Before the cutoff (end + grace) nothing happens yet. */
    public function test_does_nothing_before_cutoff(): void
    {
        $this->enableGlobal(30);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-07 17:29:00'));

        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** Per-shift opt-in OFF => no punch, even when the global switch is ON. */
    public function test_per_shift_off_blocks_checkout(): void
    {
        $this->enableGlobal(0);
        $this->shift->update(['auto_checkout_enabled' => false]);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** A shift's own grace wins over the global grace. */
    public function test_shift_grace_overrides_global_grace(): void
    {
        $this->enableGlobal(0);
        $this->shift->update(['auto_checkout_grace_minutes' => 60]);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        // 17:30 is past end + global grace (0) but not past end + shift grace (60).
        AutoCheckoutService::run(Carbon::parse('2026-12-07 17:30:00'));
        $this->assertSame([], $this->autoOuts('7002'));

        // 18:01 is past end + 60 - the punch lands exactly at 18:00.
        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:01:00'));
        $outs = $this->autoOuts('7002');
        $this->assertCount(1, $outs);
        $this->assertSame('2026-12-07 18:00:00', Carbon::parse($outs[0]->punch_time)->format('Y-m-d H:i:s'));
    }

    /** Already checked out (real Out after the In) => no auto punch. */
    public function test_no_duplicate_when_already_checked_out(): void
    {
        $this->enableGlobal(0);
        $this->punchIn('7002', '2026-12-07 09:00:00');
        AttendancePunch::create([
            'employee_id' => '7002',
            'punch_time' => '2026-12-07 17:00:00',
            'punch_type' => 'out',
            'source' => 'biometric',
            'device_serial' => null,
        ]);

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertSame([], $this->autoOuts('7002'));
        $this->assertSame(2, AttendancePunch::where('employee_id', '7002')->count());
    }

    /** A second run creates nothing - idempotent. */
    public function test_second_run_is_idempotent(): void
    {
        $this->enableGlobal(0);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));
        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:15:00'));

        $this->assertCount(1, $this->autoOuts('7002'));
    }

    /** No check-in at all => no punch (absence stays absence). */
    public function test_no_punch_without_check_in(): void
    {
        $this->enableGlobal(0);

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertSame(0, AttendancePunch::where('employee_id', '7002')->count());
    }

    /** Holidays are skipped, even with a check-in. */
    public function test_skips_holiday(): void
    {
        $this->enableGlobal(0);
        Holiday::create(['date' => '2026-12-07', 'name' => 'Test Holiday']);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** Weekends are skipped (2026-12-05 is a Saturday). */
    public function test_skips_weekend(): void
    {
        $this->enableGlobal(0);
        $this->punchIn('7002', '2026-12-05 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-05 18:00:00'));

        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** In AFTER the auto check-out time (late_in): no Out is created backwards - the In is later than the cutoff, so stamping an Out at the cutoff would land BEFORE the In. Counted separately, never as checked out, never audit-logged as a check-out. */
    public function test_late_in_is_skipped_not_checked_out_backwards(): void
    {
        $this->enableGlobal(30);
        // Shift ends 17:00, grace 30 => cutoff 17:30. In at 17:45 is after it.
        $this->punchIn('7002', '2026-12-07 17:45:00');

        $summary = AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertTrue($summary['enabled']);
        $this->assertSame(1, $summary['skipped_late_in']);
        $this->assertSame([], $summary['checked_out']);
        $this->assertSame([], $this->autoOuts('7002'));
        $this->assertSame(0, AuditLog::where('action', 'punch.auto_checkout')->count());
    }

    /** Night shift: In on Monday evening, auto Out Tuesday morning at end (04:00). */
    public function test_night_shift_checks_out_next_morning(): void
    {
        $nightShift = Shift::create([
            'name' => 'Night Shift',
            'start_time' => '20:00', 'late_time' => '20:30',
            'min_exit_time' => '02:00', 'end_time' => '04:00',
            'is_night_shift' => true,
            'auto_checkout_enabled' => true,
        ]);
        $this->staffEmployee->update(['shift_id' => $nightShift->id]);
        $this->enableGlobal(0);
        $this->punchIn('7002', '2026-12-07 20:05:00');

        $summary = AutoCheckoutService::run(Carbon::parse('2026-12-08 05:00:00'));

        $this->assertSame(['7002'], $summary['checked_out']);
        $outs = $this->autoOuts('7002');
        $this->assertCount(1, $outs);
        $this->assertSame('2026-12-08 04:00:00', Carbon::parse($outs[0]->punch_time)->format('Y-m-d H:i:s'));
    }
}
