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
 * Auto Check-Out ke feature tests (Haroon, 2026-12-04) — jo employee In kar ke Out karna
 * bhool jaye, system shift end + grace ke baad khud Out laga de.
 *
 * Run: php artisan test --filter=AutoCheckoutTest
 * (phpunit.xml wali SQLite in-memory database use hoti hai; live database par kabhi nahi chalana.)
 *
 * 2026-12-07 Monday hai, 2026-12-05 Saturday — neeche wali tareekhein is liye chuni gayi hain
 * taake weekday/weekend wale cases bilkul durust hon, andaze par nahi.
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
        // Master Report 10: verification_* fields AttendancePunch par mass-assignable NAHI hain
        // — is liye create() ke baad alag se (explicitly) set karte hain.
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

    /** Global switch OFF ho (default) to kuch nahi chalta — chahe shift ne opt-in kiya ho. */
    public function test_does_nothing_when_globally_disabled(): void
    {
        $this->punchIn('7002', '2026-12-07 09:00:00');

        $summary = AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertFalse($summary['enabled']);
        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** In 09:00 par, Out nahi, waqt end + grace se guzar gaya to end + grace par auto Out lagta hai, source 'auto'. */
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
        // Har auto check-out audit log mein likha jata hai.
        $this->assertSame(1, AuditLog::where('action', 'punch.auto_checkout')->count());
    }

    /** Cutoff (end + grace) se pehle abhi kuch nahi hota. */
    public function test_does_nothing_before_cutoff(): void
    {
        $this->enableGlobal(30);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-07 17:29:00'));

        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** Shift ka opt-in OFF ho to koi punch nahi lagta — chahe global switch ON ho. */
    public function test_per_shift_off_blocks_checkout(): void
    {
        $this->enableGlobal(0);
        $this->shift->update(['auto_checkout_enabled' => false]);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** Shift ki apni grace global grace par jeet ti hai. */
    public function test_shift_grace_overrides_global_grace(): void
    {
        $this->enableGlobal(0);
        $this->shift->update(['auto_checkout_grace_minutes' => 60]);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        // 17:30 end + global grace (0) se guzar gaya hai, lekin end + shift grace (60) se nahi.
        AutoCheckoutService::run(Carbon::parse('2026-12-07 17:30:00'));
        $this->assertSame([], $this->autoOuts('7002'));

        // 18:01 end + 60 se guzar gaya — punch bilkul 18:00 par lagta hai.
        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:01:00'));
        $outs = $this->autoOuts('7002');
        $this->assertCount(1, $outs);
        $this->assertSame('2026-12-07 18:00:00', Carbon::parse($outs[0]->punch_time)->format('Y-m-d H:i:s'));
    }

    /** Pehle se checked out ho (In ke baad asli Out) to auto punch nahi lagta. */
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

    /** Doosri dafa chalane par kuch naya nahi banta — idempotent (dohrane se farq nahi parta). */
    public function test_second_run_is_idempotent(): void
    {
        $this->enableGlobal(0);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));
        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:15:00'));

        $this->assertCount(1, $this->autoOuts('7002'));
    }

    /** Check-in hi nahi to koi punch nahi — ghair-hazri ghair-hazri hi rehti hai. */
    public function test_no_punch_without_check_in(): void
    {
        $this->enableGlobal(0);

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertSame(0, AttendancePunch::where('employee_id', '7002')->count());
    }

    /** Chhutti (holiday) wale din skip — chahe check-in hua ho. */
    public function test_skips_holiday(): void
    {
        $this->enableGlobal(0);
        Holiday::create(['date' => '2026-12-07', 'name' => 'Test Holiday']);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** Weekend skip hota hai (2026-12-05 Saturday hai). */
    public function test_skips_weekend(): void
    {
        $this->enableGlobal(0);
        $this->punchIn('7002', '2026-12-05 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-05 18:00:00'));

        $this->assertSame([], $this->autoOuts('7002'));
    }

    /** In auto check-out time ke BAAD ho (late_in) to ulta Out nahi lagta — cutoff par Out lagana In se PEHLE par jata; alag se gina jata hai, checked out nahi, aur check-out ke tor par audit log bhi nahi hota. */
    public function test_late_in_is_skipped_not_checked_out_backwards(): void
    {
        $this->enableGlobal(30);
        // Shift 17:00 par khatam, grace 30 => cutoff 17:30. In 17:45 par hai — cutoff ke baad.
        $this->punchIn('7002', '2026-12-07 17:45:00');

        $summary = AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertTrue($summary['enabled']);
        $this->assertSame(1, $summary['skipped_late_in']);
        $this->assertSame([], $summary['checked_out']);
        $this->assertSame([], $this->autoOuts('7002'));
        $this->assertSame(0, AuditLog::where('action', 'punch.auto_checkout')->count());
    }

    /** Night shift: Monday shaam In, Tuesday subah end (04:00) par auto Out. */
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
