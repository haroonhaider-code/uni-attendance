<?php

namespace App\Services;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\AutoCheckoutSetting;
use App\Models\Employee;
use App\Models\Holiday;
use Illuminate\Support\Carbon;

/**
 * Auto check-out (Haroon, 2026-12-04).
 *
 * If an employee forgets to check out, the system checks them out
 * automatically at shift end (+ grace). Runs from the scheduler
 * every 15 minutes (routes/console.php) via the
 * `attendance:auto-checkout` command.
 *
 * HONEST MARKING — an auto check-out punch is NEVER a biometric
 * punch: source = 'auto', device_serial NULL, verification_status
 * 'not_applicable', and the note says in plain words that the
 * system checked the employee out. The employee sees "Auto
 * check-out" next to that day's check-out on My Record and on the
 * Punches list — never a fake fingerprint time.
 *
 * Rules (all of them, no silent exceptions):
 * - Global switch OFF (default) => nothing runs, anywhere.
 * - A shift must ALSO opt in (shifts.auto_checkout_enabled);
 *   a shift that never opted in is never touched.
 * - An employee with NO shift assigned is NOT skipped (Master
 *   Report 8 P2): if they checked in and the global switch is ON,
 *   they are checked out at the LATEST end_time among shifts that
 *   opted in (+ global grace). When no shift opted in at all there
 *   is no honest default end, so they are skipped instead of
 *   inventing a time.
 * - Grace: the shift's own grace wins; NULL falls back to the
 *   global grace (default 0 = at shift end itself). The recorded
 *   punch time IS end + grace — the moment the system checked
 *   the employee out — and the note states the grace used.
 * - Only employees who checked IN that shift-day and have no Out
 *   after their last In. No In => no punch (an absent employee is
 *   never "checked out" into existence).
 * - Working days only: weekends and holidays are skipped.
 * - Night shifts are handled by SHIFT date: a night shift that
 *   starts on day D ends on the morning of D+1, and an Out before
 *   noon on D+1 belongs to D (same rule as
 *   DashboardController::shiftDayKey()).
 * - Idempotent: a second run (or a concurrent run) creates
 *   nothing — the "no Out after last In" check plus the DB dedup
 *   unique index both guard it.
 * - Every auto check-out is audit-logged (punch.auto_checkout).
 * - Only the last 2 shift-days are swept (today + yesterday):
 *   this covers a missed sweep (server was off overnight) but an
 *   auto check-out is for a shift that JUST ended, never history
 *   repair — old missing check-outs go through the punch
 *   correction flow, with a human approving them.
 */
class AutoCheckoutService
{
    public static function run(?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy();
        $summary = [
            'enabled' => false,
            'checked_out' => [],
            'skipped_no_in' => 0,
            'skipped_already_out' => 0,
            'skipped_not_due' => 0,
            'skipped_not_working_day' => 0,
        ];

        $settings = AutoCheckoutSetting::effective();
        if (! $settings['is_enabled']) {
            return $summary;
        }
        $summary['enabled'] = true;
        $globalGrace = (int) $settings['grace_minutes'];

        // Master Report 8 P2: holidays for the whole sweep window
        // (today + yesterday), queried ONCE — the old code called
        // Holiday::isHoliday() per employee per day.
        $sweepHolidays = Holiday::datesBetween(
            $now->copy()->subDays(1)->toDateString(),
            $now->toDateString()
        );

        // Master Report 8 P2: the fallback end for an employee with
        // NO shift assigned — the latest end_time among shifts that
        // opted into auto check-out. No opted-in shift at all means
        // there is no honest default end to use, so those employees
        // are skipped (counted below) instead of inventing a time.
        $fallbackEnd = \App\Models\Shift::where('auto_checkout_enabled', true)
            ->whereNotNull('end_time')
            ->orderByDesc('end_time')
            ->value('end_time');

        $employees = Employee::where('is_active', true)
            ->with('shift')
            ->get();

        foreach ($employees as $employee) {
            $shift = $employee->shift;
            if ($shift && $shift->auto_checkout_enabled && $shift->end_time) {
                $grace = $shift->auto_checkout_grace_minutes ?? $globalGrace;
                $effectiveShift = $shift;
            } elseif ($shift === null && $fallbackEnd !== null) {
                // No shift assigned: the employee still gets checked
                // out when they checked in — at the latest opted-in
                // shift end (+ global grace), never skipped for
                // having no shift. Night-shift rules do not apply
                // (no shift to be a night shift); the note says so.
                $grace = $globalGrace;
                $effectiveShift = new \App\Models\Shift([
                    'name' => 'No shift assigned (latest shift end)',
                    'end_time' => $fallbackEnd,
                    'is_night_shift' => false,
                    'auto_checkout_enabled' => true,
                ]);
            } else {
                // A shift that never opted in (or has no end_time),
                // or a shift-less employee with no opted-in shift to
                // fall back to, is never touched.
                continue;
            }

            foreach ([0, 1] as $daysAgo) {
                $shiftDay = $now->copy()->subDays($daysAgo);
                if ($shiftDay->dayOfWeekIso >= 6 || $sweepHolidays->contains($shiftDay->toDateString())) {
                    $summary['skipped_not_working_day']++;
                    continue;
                }

                $endAt = $shiftDay->copy()->setTimeFromTimeString($effectiveShift->end_time);
                if ($effectiveShift->is_night_shift) {
                    // A night shift starting on D ends on the morning of D+1.
                    $endAt->addDay();
                }
                $cutoff = $endAt->copy()->addMinutes($grace);
                if ($now->lte($cutoff)) {
                    $summary['skipped_not_due']++;
                    continue;
                }

                $result = static::checkOutShiftDay($employee, $effectiveShift, $shiftDay, $cutoff, $grace);
                if ($result === 'checked_out') {
                    $summary['checked_out'][] = $employee->employee_id;
                } elseif ($result === 'no_in') {
                    $summary['skipped_no_in']++;
                } elseif ($result === 'already_out') {
                    $summary['skipped_already_out']++;
                }
            }
        }

        return $summary;
    }

    /**
     * Check one employee out for one shift-day. Returns
     * 'checked_out', 'no_in', 'already_out' or 'duplicate'.
     */
    protected static function checkOutShiftDay(Employee $employee, $shift, Carbon $shiftDay, Carbon $cutoff, int $grace): string
    {
        $dayStart = $shiftDay->copy()->startOfDay();
        $dayEnd = $shiftDay->copy()->endOfDay();

        $punches = AttendancePunch::where('employee_id', $employee->employee_id)
            ->where(function ($q) use ($dayStart, $dayEnd, $shift) {
                $q->whereBetween('punch_time', [$dayStart, $dayEnd]);
                if ($shift->is_night_shift) {
                    // Night shift: tomorrow morning's Out (before noon)
                    // belongs to this shift-day, like shiftDayKey().
                    $nextDay = $dayStart->copy()->addDay();
                    $q->orWhere(function ($q2) use ($nextDay) {
                        $q2->whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
                            ->where('punch_type', 'out');
                    });
                }
            })
            ->orderBy('punch_time')
            ->get();

        $lastIn = $punches->where('punch_type', 'in')->sortByDesc('punch_time')->first();
        if (! $lastIn) {
            return 'no_in';
        }

        $outAfterLastIn = $punches
            ->where('punch_type', 'out')
            ->filter(fn ($p) => Carbon::parse($p->punch_time)->gt(Carbon::parse($lastIn->punch_time)))
            ->isNotEmpty();
        if ($outAfterLastIn) {
            return 'already_out';
        }

        $note = 'Auto check-out: no check-out recorded; system checked out at shift end'
            .($grace > 0 ? " + {$grace} min grace" : ' (no grace)')
            .'. Not a biometric punch.';

        try {
            $punch = AttendancePunch::create([
                'employee_id' => $employee->employee_id,
                'punch_time' => $cutoff->format('Y-m-d H:i:s'),
                'punch_type' => 'out',
                'source' => 'auto',
                'device_serial' => null,
                'verification_factors' => null,
                'verification_status' => 'not_applicable',
                'note' => mb_substr($note, 0, 255),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Check-then-act race: the DB dedup unique index caught a
            // concurrent auto check-out for the same time — that is the
            // second run finding the first run's punch, not an error.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return 'duplicate';
            }
            throw $e;
        }

        AuditLog::record('punch.auto_checkout', $punch, null, [
            'employee_id' => $employee->employee_id,
            'shift_day' => $shiftDay->toDateString(),
            'shift' => $shift->name,
            'punch_time' => $cutoff->format('Y-m-d H:i:s'),
            'grace_minutes' => $grace,
            'source' => 'auto',
        ]);

        return 'checked_out';
    }
}
