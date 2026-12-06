<?php

namespace App\Services;

use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\SentAttendanceAlert;
use App\Notifications\MissedCheckinNotification;
use Illuminate\Support\Carbon;

/**
 * Missed check-in reminder (Haroon, 2026-12-06).
 *
 * Shift start ke 1 ghante baad bhi jis employee ne In punch nahi
 * lagaya, use ONE alert jata hai (us din mein ek dafa) — in-app +
 * email (AlertMailer; SMTP OFF ho to email pending, kabhi fake
 * send nahi). Scheduler se har 15 minute chalta hai
 * (routes/console.php), taake alert trigger ke foran baad jaye.
 *
 * KIS KO NAHI (yeh faisle yahan, ek jagah — WorkSchedule ka
 * single-logic usool):
 * - Aaj working day NAHI (weekly off / rotating off / holiday /
 *   joining se pehle) — WorkSchedule::isWorkingDay() hi faisla
 *   karta hai, yahan apna weekend rule nahi.
 * - Aaj leave par hai (status 'approved' YA 'head_approved' —
 *   dono hi "chhutti manzoor" hain; 'pending' leave wala abhi
 *   kaam par aane wala hai, use alert jata hai).
 * - Shift hi nahi, ya shift ka start_time nahi — trigger ka
 *   waqt hi nahi banta, to guess karke alert nahi bheja jata.
 * - Trigger waqt abhi nahi aaya (shift start + 60 min).
 * - In punch maujood hai. Night shift par aadhi raat ke baad ka
 *   In (subah 12 se pehle) PICHLE shift-day ka hai (wahi rule jo
 *   WorkSchedule::shiftDayKey() mein hai), is liye night shift
 *   ki In window dopahar 12:00 se shuru hoti hai; day shift ki
 *   window din ke shuru se.
 * - Aaj is type ka alert pehle hi bhej diya gaya (dedup table).
 * - Na linked login, na email address — kisi ko kuch nahi ja
 *   sakta (dedup claim wapas liya jata hai, agli run phir try
 *   kare).
 *
 * Har run ka hisaab summary mein wapas — command use chhapta hai,
 * aur test use assert karte hain.
 */
class MissedCheckinReminder
{
    public static function run(?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy();
        $today = $now->toDateString();
        $summary = [
            'checked' => 0,
            'alerted' => [],
            'skipped_no_shift' => 0,
            'skipped_not_working_day' => 0,
            'skipped_on_leave' => 0,
            'skipped_not_due' => 0,
            'skipped_has_in' => 0,
            'skipped_already_alerted' => 0,
            'skipped_no_recipient' => 0,
        ];

        $holidays = Holiday::datesBetween($today, $today);

        $employees = Employee::where('is_active', true)
            ->with(['shift', 'user'])
            ->get();

        // Aaj leave par hain (approved ya head_approved — dono
        // manzoor; pending wale ko alert jata hai, woh kaam par
        // aane wala hai). Leave.employee_id integer FK hai
        // (employees.id), code nahi.
        $onLeaveIds = Leave::whereIn('status', ['approved', 'head_approved'])
            ->whereDate('from_date', '<=', $today)
            ->whereDate('to_date', '>=', $today)
            ->pluck('employee_id')
            ->all();

        // Aaj ke In punch, ek query mein (AutoCheckoutService ki
        // tarah bulk-load) — employee code se grouped.
        $inPunches = AttendancePunch::where('punch_type', 'in')
            ->whereIn('employee_id', $employees->pluck('employee_id')->all())
            ->whereBetween('punch_time', [$now->copy()->startOfDay(), $now])
            ->orderBy('punch_time')
            ->get()
            ->groupBy('employee_id');

        foreach ($employees as $employee) {
            $summary['checked']++;

            $shift = $employee->shift;
            if (! $shift || empty($shift->start_time)) {
                $summary['skipped_no_shift']++;
                continue;
            }

            if (! WorkSchedule::isWorkingDay($employee, $today, $holidays)) {
                $summary['skipped_not_working_day']++;
                continue;
            }

            if (in_array($employee->id, $onLeaveIds, false)) {
                $summary['skipped_on_leave']++;
                continue;
            }

            $triggerAt = $now->copy()->startOfDay()->setTimeFromTimeString($shift->start_time)->addHour();
            if ($now->lt($triggerAt)) {
                $summary['skipped_not_due']++;
                continue;
            }

            // In window: night shift par subah 12 se pehle ka In
            // pichle shift-day ka hai — use aaj ka In na gino.
            $windowStart = $shift->is_night_shift
                ? $now->copy()->startOfDay()->setTime(12, 0, 0)
                : $now->copy()->startOfDay();
            $hasIn = $inPunches->get($employee->employee_id, collect())
                ->contains(fn ($p) => Carbon::parse($p->punch_time)->gte($windowStart));
            if ($hasIn) {
                $summary['skipped_has_in']++;
                continue;
            }

            if (! SentAttendanceAlert::claim($employee->employee_id, $today, 'missed_checkin')) {
                $summary['skipped_already_alerted']++;
                continue;
            }

            $startText = $now->copy()->startOfDay()->setTimeFromTimeString($shift->start_time)->format('h:i A');
            $subject = "Missed check-in: aapne aaj attendance nahi lagayi ({$shift->name}, {$startText})";
            $lines = [
                "Aapki shift aaj {$startText} par shuru hui thi ({$shift->name}) aur aapne abhi tak check-in (In punch) nahi lagaya.",
                'Agar aap kaam par aaye hain to foran machine par attendance lagayein.',
                'Agar aap bhool gaye hon to punch correction (missed-punch) request bhejein — Head phir HR approve karte hain.',
            ];

            $emailStatus = MissedPunchAlerter::send(
                $employee,
                'missed_checkin',
                'attendance.missed_checkin_alert',
                $subject,
                $lines,
                fn ($status) => new MissedCheckinNotification($employee, $shift, $triggerAt, $status),
                [
                    'shift' => $shift->name,
                    'shift_date' => $today,
                    'trigger_at' => $triggerAt->toDateTimeString(),
                ],
                route('punch-corrections.create'),
                'File a punch correction'
            );

            if ($emailStatus === null) {
                SentAttendanceAlert::release($employee->employee_id, $today, 'missed_checkin');
                $summary['skipped_no_recipient']++;
                continue;
            }

            SentAttendanceAlert::markEmailStatus($employee->employee_id, $today, 'missed_checkin', $emailStatus);
            $summary['alerted'][] = $employee->employee_id;
        }

        return $summary;
    }
}
