<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\AutoCheckoutSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\SentAttendanceAlert;
use App\Models\Shift;
use App\Models\User;
use App\Notifications\MissedCheckinNotification;
use App\Notifications\MissedCheckoutNotification;
use App\Services\AutoCheckoutService;
use App\Services\MissedCheckinReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Feature tests for the missed-punch alerts (Haroon, 2026-12-06).
 *
 * Run: php artisan test --filter=MissedPunchAlertsTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 *
 * 2026-12-07 is a Monday, 2026-12-05 a Saturday - the dates below
 * are chosen so weekday/weekend cases are exact, not assumed.
 *
 * Email is MAIL_MAILER=array in phpunit.xml, so AlertMailer reports
 * 'smtp_off' (honest: no real send in tests) - asserted as such.
 */
class MissedPunchAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $staffEmployee;
    protected User $staffUser;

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

        $this->staffUser = User::create([
            'name' => 'Staff User',
            'email' => 'staff7002@uni.local',
            'password' => Hash::make('password123456'),
            'employee_id' => $this->staffEmployee->id,
            'email_notifications' => true,
        ]);
    }

    protected function checkinNotifications(): int
    {
        return $this->staffUser->fresh()->notifications()
            ->where('type', MissedCheckinNotification::class)
            ->count();
    }

    protected function checkoutNotifications(): int
    {
        return $this->staffUser->fresh()->notifications()
            ->where('type', MissedCheckoutNotification::class)
            ->count();
    }

    protected function punchIn(string $code, string $at): AttendancePunch
    {
        $punch = AttendancePunch::create([
            'employee_id' => $code,
            'punch_time' => $at,
            'punch_type' => 'in',
            'source' => 'biometric',
            'device_serial' => null,
        ]);
        $punch->verification_factors = 'fingerprint';
        $punch->verification_status = 'verified';
        $punch->save();

        return $punch;
    }

    /** No In 1 hour after shift start (09:00 -> 10:00) => ONE alert, dedup row + audit. */
    public function test_alerts_employee_with_no_checkin_after_trigger(): void
    {
        $summary = MissedCheckinReminder::run(Carbon::parse('2026-12-07 10:30:00'));

        $this->assertSame(['7002'], $summary['alerted']);
        $this->assertSame(1, $this->checkinNotifications());
        $this->assertSame(1, SentAttendanceAlert::where('employee_id', '7002')->where('alert_type', 'missed_checkin')->count());
        $this->assertSame(1, AuditLog::where('action', 'attendance.missed_checkin_alert')->count());
        // Email is honestly 'smtp_off' in tests (MAIL_MAILER=array) - never faked as sent.
        $data = $this->staffUser->fresh()->notifications()->where('type', MissedCheckinNotification::class)->first()->data;
        $this->assertSame('smtp_off', $data['email_status']);
        // Tech review (2026-12-08): alert text English only, no Roman Urdu.
        $this->assertStringContainsString('have not checked in', $data['message']);
        $this->assertStringNotContainsString('Aapki shift', $data['message']);
    }

    /** Before the trigger (09:30 < 10:00) => no alert yet. */
    public function test_no_alert_before_trigger(): void
    {
        $summary = MissedCheckinReminder::run(Carbon::parse('2026-12-07 09:30:00'));

        $this->assertSame([], $summary['alerted']);
        $this->assertSame(0, $this->checkinNotifications());
    }

    /** Checked in at 09:05 => no alert at 10:30. */
    public function test_no_alert_when_checked_in(): void
    {
        $this->punchIn('7002', '2026-12-07 09:05:00');

        $summary = MissedCheckinReminder::run(Carbon::parse('2026-12-07 10:30:00'));

        $this->assertSame([], $summary['alerted']);
        $this->assertSame(1, $summary['skipped_has_in']);
    }

    /** Approved leave today => NEVER alerted (ghar baitha banda). */
    public function test_no_alert_on_approved_leave(): void
    {
        $leave = Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-07',
            'reason' => 'Test leave',
        ]);
        $leave->status = 'approved';
        $leave->save();

        $summary = MissedCheckinReminder::run(Carbon::parse('2026-12-07 10:30:00'));

        $this->assertSame([], $summary['alerted']);
        $this->assertSame(1, $summary['skipped_on_leave']);
        $this->assertSame(0, $this->checkinNotifications());
    }

    /** Head-approved leave today => also never alerted. */
    public function test_no_alert_on_head_approved_leave(): void
    {
        $leave = Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-07',
            'reason' => 'Test leave',
        ]);
        $leave->status = 'head_approved';
        $leave->save();

        $summary = MissedCheckinReminder::run(Carbon::parse('2026-12-07 10:30:00'));

        $this->assertSame([], $summary['alerted']);
        $this->assertSame(1, $summary['skipped_on_leave']);
    }

    /** Holiday today => no alert, even with no punch. */
    public function test_no_alert_on_holiday(): void
    {
        Holiday::create(['date' => '2026-12-07', 'name' => 'Test Holiday']);

        $summary = MissedCheckinReminder::run(Carbon::parse('2026-12-07 10:30:00'));

        $this->assertSame([], $summary['alerted']);
        $this->assertSame(1, $summary['skipped_not_working_day']);
    }

    /** Saturday (weekly off) => no alert. */
    public function test_no_alert_on_weekly_off(): void
    {
        $summary = MissedCheckinReminder::run(Carbon::parse('2026-12-05 10:30:00'));

        $this->assertSame([], $summary['alerted']);
        $this->assertSame(1, $summary['skipped_not_working_day']);
    }

    /** Second run 15 minutes later => still exactly ONE alert (dedup). */
    public function test_second_run_is_idempotent(): void
    {
        MissedCheckinReminder::run(Carbon::parse('2026-12-07 10:30:00'));
        $summary = MissedCheckinReminder::run(Carbon::parse('2026-12-07 10:45:00'));

        $this->assertSame([], $summary['alerted']);
        $this->assertSame(1, $summary['skipped_already_alerted']);
        $this->assertSame(1, $this->checkinNotifications());
    }

    /** Night shift: 00:30 ka In pichle shift-day ka hai - aaj 21:30 par alert phir bhi jata hai. */
    public function test_night_shift_early_morning_in_does_not_count_for_today(): void
    {
        $nightShift = Shift::create([
            'name' => 'Night Shift',
            'start_time' => '20:00', 'late_time' => '20:30',
            'min_exit_time' => '02:00', 'end_time' => '04:00',
            'is_night_shift' => true,
        ]);
        $this->staffEmployee->update(['shift_id' => $nightShift->id]);
        $this->punchIn('7002', '2026-12-07 00:30:00');

        $summary = MissedCheckinReminder::run(Carbon::parse('2026-12-07 21:30:00'));

        $this->assertSame(['7002'], $summary['alerted']);
        $this->assertSame(1, $this->checkinNotifications());
    }

    /** Auto check-out ke saath missed check-out alert bhi jata hai - punch waisa hi rehta hai. */
    public function test_missed_checkout_alert_sent_on_auto_checkout(): void
    {
        AutoCheckoutSetting::create(['is_enabled' => true, 'grace_minutes' => 0]);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        $summary = AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertSame(['7002'], $summary['checked_out']);
        $this->assertSame(['7002'], $summary['checkout_alerts_sent']);
        // Punch unchanged: 17:00, source auto, honest note.
        $out = AttendancePunch::where('employee_id', '7002')->where('punch_type', 'out')->first();
        $this->assertSame('2026-12-07 17:00:00', Carbon::parse($out->punch_time)->format('Y-m-d H:i:s'));
        $this->assertSame('auto', $out->source);
        // Alert: correction ka rasta, dobara Out ki mana.
        $this->assertSame(1, $this->checkoutNotifications());
        $data = $this->staffUser->fresh()->notifications()->where('type', MissedCheckoutNotification::class)->first()->data;
        $this->assertStringContainsString('punch correction', $data['message']);
        $this->assertStringContainsString('you cannot punch Out again', $data['message']);
        $this->assertSame('smtp_off', $data['email_status']);
        $this->assertSame(1, SentAttendanceAlert::where('employee_id', '7002')->where('alert_type', 'missed_checkout')->count());
    }

    /** Doosri run (idempotent auto check-out) => alert bhi dobara nahi. */
    public function test_checkout_alert_sent_only_once_per_shift_day(): void
    {
        AutoCheckoutSetting::create(['is_enabled' => true, 'grace_minutes' => 0]);
        $this->punchIn('7002', '2026-12-07 09:00:00');

        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));
        AutoCheckoutService::run(Carbon::parse('2026-12-07 18:15:00'));

        $this->assertSame(1, $this->checkoutNotifications());
        $this->assertSame(1, SentAttendanceAlert::where('employee_id', '7002')->where('alert_type', 'missed_checkout')->count());
    }

    /** Manual Out ho gaya ho to na auto check-out, na alert. */
    public function test_no_checkout_alert_when_checked_out_manually(): void
    {
        AutoCheckoutSetting::create(['is_enabled' => true, 'grace_minutes' => 0]);
        $this->punchIn('7002', '2026-12-07 09:00:00');
        AttendancePunch::create([
            'employee_id' => '7002',
            'punch_time' => '2026-12-07 17:00:00',
            'punch_type' => 'out',
            'source' => 'biometric',
            'device_serial' => null,
        ]);

        $summary = AutoCheckoutService::run(Carbon::parse('2026-12-07 18:00:00'));

        $this->assertSame([], $summary['checked_out']);
        $this->assertSame([], $summary['checkout_alerts_sent']);
        $this->assertSame(0, $this->checkoutNotifications());
    }

    /** Dedup claim: pehli dafa true, doosri dafa false, release ke baad phir true. */
    public function test_dedup_claim_release(): void
    {
        $this->assertTrue(SentAttendanceAlert::claim('7002', '2026-12-07', 'missed_checkin'));
        $this->assertFalse(SentAttendanceAlert::claim('7002', '2026-12-07', 'missed_checkin'));
        SentAttendanceAlert::release('7002', '2026-12-07', 'missed_checkin');
        $this->assertTrue(SentAttendanceAlert::claim('7002', '2026-12-07', 'missed_checkin'));
    }
}
