<?php

namespace App\Services;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\AutoCheckoutSetting;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\SentAttendanceAlert;
use App\Notifications\MissedCheckoutNotification;
use App\Services\MissedPunchAlerter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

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
 * - Per-employee choice (Haroon, 2026-12-06): employee ne khud
 *   OFF kiya ho (employees.auto_checkout_enabled = false) to
 *   kabhi auto check-out nahi — shift ON ho tab bhi nahi. NULL
 *   = shift ke peeche chalo (ON jaisa), purani rows ka behaviour
 *   nahi badalta. Event wale din ka hal: OFF wala banda khud
 *   Out karta hai, OT zaya nahi hota.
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
 * - Working days only, per EACH employee's own schedule
 *   (WorkSchedule::isWorkingDay — off days, holidays and the
 *   joining date): a security employee's Saturday IS a working
 *   day, a regular employee's is not. Weekends are skipped only
 *   when the employee's schedule says so. The skip is
 *   UNCONDITIONAL — an In punch on a non-working day does NOT
 *   override it (a holiday/weekend check-in is never auto
 *   checked out; its Out goes through the punch correction
 *   flow, with a human approving it).
 * - Night shifts are handled by SHIFT date: a night shift that
 *   starts on day D ends on the morning of D+1, and an Out before
 *   noon on D+1 belongs to D (same rule as
 *   DashboardController::shiftDayKey()).
 * - Idempotent: a second run (or a concurrent run) creates
 *   nothing — the "no Out after last In" check plus the DB dedup
 *   unique index both guard it.
 * - Every auto check-out is audit-logged (punch.auto_checkout).
 * - Missed check-out alert (Haroon, 2026-12-06): the employee is
 *   ALSO alerted at the same moment (in-app + email via
 *   AlertMailer, one per shift-day) — the message says to file a
 *   punch correction request if they kept working after the
 *   auto check-out, because a second Out punch is refused and
 *   their overtime would otherwise be lost. The alert never
 *   changes the punch itself.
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
            // Per-employee auto check-out (Haroon, 2026-12-06):
            // employee ne khud OFF kiya ho — kabhi auto
            // check-out nahi, shift ON ho tab bhi nahi.
            'skipped_opted_out' => 0,
            // Missed check-out alert (Haroon, 2026-12-06): auto
            // check-out ke saath employee ko alert bhi jata hai —
            // codes jin ko alert gaya (ek shift-day mein ek dafa).
            'checkout_alerts_sent' => [],
            // Master Report 8 P1-11: an employee who checked in
            // AFTER the auto check-out time is never checked out
            // backwards — counted separately, never as checked out.
            'skipped_late_in' => 0,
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
            ->with(['shift', 'user'])
            ->get();

        // Master Report 8 P1-33 (N+1): bulk-load EVERY punch the
        // 2-day sweep can need in ONE query — yesterday 00:00
        // through tomorrow 12:00 (night shifts' early-morning
        // punches belong to the previous shift-day) — grouped by
        // employee in memory, instead of one query per employee
        // per day inside checkOutShiftDay().
        $sweepStart = $now->copy()->subDays(1)->startOfDay();
        $sweepEnd = $now->copy()->addDay()->setTime(12, 0, 0);
        $punchesByEmployee = AttendancePunch::whereIn('employee_id', $employees->pluck('employee_id')->all())
            ->whereBetween('punch_time', [$sweepStart, $sweepEnd])
            ->orderBy('punch_time')
            ->get()
            ->groupBy('employee_id');

        foreach ($employees as $employee) {
            // Per-employee auto check-out (Haroon, 2026-12-06):
            // employee ne khud OFF kiya ho to kabhi auto
            // check-out nahi — shift ON ho tab bhi nahi. NULL =
            // shift ke peeche chalo (ON jaisa). Ye check shift
            // se PEHLE hai, taake bina-shift fallback bhi is par
            // na chale.
            if (! $employee->wantsAutoCheckout()) {
                $summary['skipped_opted_out']++;
                continue;
            }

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
                // Schedule (2026-12-05, fix): non-working day per
                // EACH employee's own schedule (WorkSchedule) — not
                // one global weekend — is skipped UNCONDITIONALLY,
                // even when the employee punched in that day
                // (AutoCheckoutTest: holidays/weekends skipped even
                // with a check-in). The 4ed0eb9e carve-out that let
                // an In punch override the skip ("Weekend Work is
                // still checked out") is removed: it created auto
                // check-outs on holidays and weekends. A 7-day
                // Security employee is NOT skipped — their schedule
                // has no weekly off days, so isWorkingDay() is true.
                if (! \App\Services\WorkSchedule::isWorkingDay($employee, $shiftDay, $sweepHolidays)) {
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

                $result = static::checkOutShiftDay($employee, $effectiveShift, $shiftDay, $cutoff, $grace, $punchesByEmployee->get($employee->employee_id) ?? collect());
                if ($result === 'checked_out') {
                    $summary['checked_out'][] = $employee->employee_id;
                    // Missed check-out alert (Haroon, 2026-12-06):
                    // punch waisa hi banta hai jaisa pehle (end +
                    // grace, note, audit) — alert sirf us ke BAAD
                    // jata hai, punch ko chhede baghair.
                    static::sendMissedCheckoutAlert($employee, $effectiveShift, $shiftDay, $cutoff, $grace, $summary);
                } elseif ($result === 'no_in') {
                    $summary['skipped_no_in']++;
                } elseif ($result === 'already_out') {
                    $summary['skipped_already_out']++;
                } elseif ($result === 'late_in') {
                    $summary['skipped_late_in']++;
                }
            }
        }

        return $summary;
    }

    /**
     * Missed check-out alert (Haroon, 2026-12-06).
     *
     * Auto check-out ho chuka hai (punch + audit pehle hi ban
     * gaye) — yeh sirf employee ko batata hai ke use auto
     * check-out kar diya gaya. Punch ko yahan kuch nahi hota.
     *
     * Message mein SAAR mein likha hai: agar employee is waqt ke
     * baad bhi kaam kar raha tha to PUNCH CORRECTION request
     * bheje — dobara Out punch NAHI lag sakta (controller doosra
     * Out mana karta hai), warna us waqt ka OT zero gina jata
     * (OT aakhri Out se banta hai).
     *
     * Ek shift-day mein ek dafa (dedup table). Alert ki ghalti
     * kabhi auto check-out ko nahi girati — har ghalti pakri
     * jati hai aur log mein likhi jati hai.
     */
    protected static function sendMissedCheckoutAlert(Employee $employee, $shift, Carbon $shiftDay, Carbon $cutoff, int $grace, array &$summary): void
    {
        $date = $shiftDay->toDateString();

        try {
            if (! SentAttendanceAlert::claim($employee->employee_id, $date, 'missed_checkout')) {
                return;
            }

            $when = $cutoff->format('d M Y, h:i A');
            $graceText = $grace > 0 ? "shift end + {$grace} min grace" : 'shift end (no grace)';
            $subject = "Auto check-out: aap bhool gaye thay — system ne {$when} par check-out kar diya";
            $lines = [
                "Aapki shift {$shift->name} ({$shiftDay->format('d M Y')}) khatam hone par aapne check-out nahi lagaya tha, is liye system ne aapko {$when} par auto check-out kar diya ({$graceText}).",
                'Agar aap is waqt ke baad bhi kaam kar rahe thay to punch correction request bhejein taake aapka overtime zaya na ho — dobara Out punch nahi lag sakta (system doosra Out mana karta hai).',
                'Event wale din admin pehle se auto check-out band ya us shift ki grace barha sakta hai — agli dafa event se pehle admin ko bata dein.',
            ];

            $emailStatus = MissedPunchAlerter::send(
                $employee,
                'missed_checkout',
                'attendance.missed_checkout_alert',
                $subject,
                $lines,
                fn ($status) => new MissedCheckoutNotification($employee, $shift, $shiftDay, $cutoff, $grace, $status),
                [
                    'shift' => $shift->name,
                    'shift_day' => $date,
                    'checkout_time' => $cutoff->toDateTimeString(),
                    'grace_minutes' => $grace,
                ],
                route('punch-corrections.create'),
                'File a punch correction'
            );

            if ($emailStatus === null) {
                SentAttendanceAlert::release($employee->employee_id, $date, 'missed_checkout');

                return;
            }

            SentAttendanceAlert::markEmailStatus($employee->employee_id, $date, 'missed_checkout', $emailStatus);
            $summary['checkout_alerts_sent'][] = $employee->employee_id;
        } catch (\Throwable $e) {
            Log::error('AutoCheckoutService — missed check-out alert failed (punch is unaffected)', [
                'employee_id' => $employee->employee_id,
                'shift_day' => $date,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Check one employee out for one shift-day. Returns
     * 'checked_out', 'no_in', 'already_out', 'late_in' or
     * 'duplicate'. $preloaded is the employee's punches for the
     * whole sweep window (bulk-loaded once by run()); when given,
     * no query runs here at all.
     */
    protected static function checkOutShiftDay(Employee $employee, $shift, Carbon $shiftDay, Carbon $cutoff, int $grace, $preloaded = null): string
    {
        $dayStart = $shiftDay->copy()->startOfDay();
        $dayEnd = $shiftDay->copy()->endOfDay();

        if ($preloaded !== null) {
            // Filter the bulk-loaded set in memory: the shift-day
            // itself, plus — for a NIGHT shift — the early morning
            // of D+1 (before noon), which belongs to D. Master
            // Report 8 P1-11: the In window mirrors the Out rule —
            // an early-morning In on D+1 is this shift-day's In,
            // never tomorrow's.
            $nextDayStart = $dayStart->copy()->addDay();
            $nextDayNoon = $nextDayStart->copy()->setTime(12, 0, 0);
            $punches = $preloaded->filter(function ($p) use ($dayStart, $dayEnd, $shift, $nextDayStart, $nextDayNoon) {
                $at = Carbon::parse($p->punch_time);
                if ($at->between($dayStart, $dayEnd)) {
                    return true;
                }

                return $shift->is_night_shift && $at->between($nextDayStart, $nextDayNoon);
            })->sortBy('punch_time')->values();
        } else {
            $punches = AttendancePunch::where('employee_id', $employee->employee_id)
                ->where(function ($q) use ($dayStart, $dayEnd, $shift) {
                    $q->whereBetween('punch_time', [$dayStart, $dayEnd]);
                    if ($shift->is_night_shift) {
                        // Night shift: tomorrow morning's punches
                        // (before noon) belong to this shift-day, like
                        // shiftDayKey() — In punches too, not only
                        // Out (Master Report 8 P1-11: the In window
                        // mirrors the Out rule).
                        $nextDay = $dayStart->copy()->addDay();
                        $q->orWhere(function ($q2) use ($nextDay) {
                            $q2->whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)]);
                        });
                    }
                })
                ->orderBy('punch_time')
                ->get();
        }

        $lastIn = $punches->where('punch_type', 'in')->sortByDesc('punch_time')->first();
        if (! $lastIn) {
            return 'no_in';
        }

        // Master Report 8 P1-11: when the last In is AFTER the
        // auto check-out time, the employee checked in late — an
        // Out stamped at the cutoff would land BEFORE their In.
        // Skip (distinct 'late_in' result), never create an Out
        // before an In.
        if (Carbon::parse($lastIn->punch_time)->gt($cutoff)) {
            return 'late_in';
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
                'note' => mb_substr($note, 0, 255),
            ]);
            // Master Report 10: verification_* are NOT mass-assignable
            // — explicit assignment (an auto punch has no device
            // verification at all, never 'verified').
            $punch->verification_factors = null;
            $punch->verification_status = 'not_applicable';
            $punch->save();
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
