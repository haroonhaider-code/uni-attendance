<?php

namespace App\Services;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\AutoCheckoutSetting;
use App\Models\Employee;
use App\Models\Holiday;
use Illuminate\Support\Carbon;

/**
 * Auto check-out (Haroon, 2026-12-04) — AutoCheckoutSetting se juda hai; scheduler har
 * 15 minute mein attendance:auto-checkout command se bulata hai.
 *
 * Agar koi employee check-out karna bhool jaye to system use shift end (+ grace) par khud
 * check-out kar deta hai.
 *
 * IMAANDARI WALI NISHANI — auto check-out punch KABHI biometric punch nahi hoti:
 * source = 'auto', device_serial NULL, verification_status 'not_applicable', aur note mein
 * saaf likha hota hai ke system ne check-out kiya. Employee ko My Record aur Punches list
 * mein us din ke check-out ke saath "Auto check-out" nazar aata hai — kabhi jhoota
 * fingerprint time nahi.
 *
 * Rules (sab, bina kisi khamosh exception ke):
 * - Global switch OFF ho (default) to kahin kuch nahi chalta.
 * - Shift ko bhi opt-in karna zaroori hai (shifts.auto_checkout_enabled); jo shift opt-in
 *   nahi karti use kabhi haath nahi lagaya jata.
 * - Jin employee ki koi shift nahi, unhe skip NAHI kiya jata: agar unhon ne check-in kiya
 *   aur global switch ON hai to unka check-out opt-in shifts ke SAB SE LATE end_time
 *   (+ global grace) par hota hai. Agar koi shift opt-in hi nahi to koi imaandari wala
 *   default end nahi, is liye unhe skip kiya jata hai, time ghar kar nahi lagaya jata.
 * - Grace: shift ki apni grace jeetti hai; NULL ho to global grace (default 0 = bilkul
 *   shift end par). Punch ka time end + grace hi hota hai — woh lamha jab system ne
 *   check-out kiya — aur note mein grace likhi hoti hai.
 * - Sirf woh employees jin ka us shift-day mein In hai aur last In ke baad koi Out nahi.
 *   In na ho to koi punch nahi banti (ghair-haazir employee ko "check-out" karke paida
 *   nahi kiya jata).
 * - Sirf kaam ke din, HAR employee ke apne schedule ke hisaab se
 *   (WorkSchedule::isWorkingDay — off days, holidays aur joining date):
 *   security employee ka Saturday kaam ka din HAI, regular employee ka nahi.
 *   Weekend sirf tab skip hota hai jab employee ka schedule kahe.
 * - Night shift SHIFT date se chalti hai: D din se shuru hone wali night shift D+1 ki subah
 *   khatam hoti hai, aur D+1 ko dopahar se pehle ka Out D ka hota hai (wahi rule jo
 *   DashboardController::shiftDayKey() mein hai).
 * - Idempotent: doosri run (ya ek saath do runs) kuch nahi banati — "last In ke baad koi
 *   Out nahi" wali check aur DB dedup unique index, dono hifazat karte hain.
 * - Har auto check-out audit log mein darj hota hai (punch.auto_checkout).
 * - Sirf aakhri 2 shift-days dekhe jate hain (aaj + kal): is se chhoota hua sweep (server
 *   raat ko band tha) cover ho jata hai, lekin auto check-out sirf us shift ke liye hai jo
 *   ABHI khatam hui ho, purani history ki marammat nahi — purane missing check-out punch
 *   correction flow se hote hain, jahan insaan approve karta hai.
 *
 * run() summary wapas karta hai: enabled, checked_out employee IDs, aur har wajah se skip
 * hone walon ki ginti (no_in, already_out, not_due, not_working_day, late_in).
 *
 * Jo employee auto check-out time ke BAAD check-in kare use kabhi peeche ki taraf check-out
 * nahi kiya jata — woh late_in gina jata hai, checked out ke tor par kabhi nahi.
 *
 * (checkOutShiftDay() aik employee ka aik shift-day sambhalta hai.)
 */
class AutoCheckoutService
{
    /**
     * Auto check-out ka poora sweep chalata hai (aaj + kal ke shift-days): scheduler har
     * 15 minute mein attendance:auto-checkout command se bulata hai. Jo employee check-out
     * bhool gaya ho use shift end (+ grace) par khud check-out karta hai — poora rule
     * class docblock mein hai. Wapas karta hai summary array: enabled, checked_out
     * employee IDs aur har wajah se skip hone walon ki ginti.
     */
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
            // Jo employee auto check-out time ke BAAD check-in kare use kabhi peeche ki taraf
            // check-out nahi kiya jata — alag se gina jata hai (late_in), checked out ke tor
            // par kabhi nahi.
            'skipped_late_in' => 0,
        ];

        $settings = AutoCheckoutSetting::effective();
        if (! $settings['is_enabled']) {
            return $summary;
        }
        $summary['enabled'] = true;
        $globalGrace = (int) $settings['grace_minutes'];

        // Poore sweep window (aaj + kal) ki holidays EK dafa poochhi jati hain — warna har
        // employee aur har din par alag query lagti.
        // (Holiday::datesBetween() aaj aur kal ki tareekhen ek saath lata hai.)
        $sweepHolidays = Holiday::datesBetween(
            $now->copy()->subDays(1)->toDateString(),
            $now->toDateString()
        );

        // Jin employees ki koi shift nahi unke liye fallback end: opt-in shifts ka sab se late
        // end_time. Koi shift opt-in na kare to koi imaandari wala default end nahi, is liye
        // woh employees skip hote hain (neeche gine jate hain), time ghar kar nahi lagaya
        // jata.
        // (Yeh latest end_time end_time ke hisaab se order karke nikala jata hai.)
        $fallbackEnd = \App\Models\Shift::where('auto_checkout_enabled', true)
            ->whereNotNull('end_time')
            ->orderByDesc('end_time')
            ->value('end_time');

        $employees = Employee::where('is_active', true)
            ->with('shift')
            ->get();

        // 2-din ke sweep ko chahiye wale SAARE punches EK query mein load kiye jate hain — kal
        // 00:00 se parson 12:00 tak (night shift ki subah ki punches pichle shift-day ki hoti
        // hain) — aur memory mein employee ke hisaab se group kiye jate hain, warna har
        // employee aur har din par alag query lagti.
        // Punches punch_time ke hisaab se order mein aati hain.
        // (checkOutShiftDay() phir isi bulk-loaded set ko memory mein filter karta hai.)
        $sweepStart = $now->copy()->subDays(1)->startOfDay();
        $sweepEnd = $now->copy()->addDay()->setTime(12, 0, 0);
        $punchesByEmployee = AttendancePunch::whereIn('employee_id', $employees->pluck('employee_id')->all())
            ->whereBetween('punch_time', [$sweepStart, $sweepEnd])
            ->orderBy('punch_time')
            ->get()
            ->groupBy('employee_id');

        foreach ($employees as $employee) {
            $shift = $employee->shift;
            if ($shift && $shift->auto_checkout_enabled && $shift->end_time) {
                $grace = $shift->auto_checkout_grace_minutes ?? $globalGrace;
                $effectiveShift = $shift;
            } elseif ($shift === null && $fallbackEnd !== null) {
                // Koi shift nahi: employee phir bhi check-out hota hai jab us ne check-in kiya ho —
                // sab se late opt-in shift end (+ global grace) par, sirf shift na hone par skip
                // nahi hota. Night-shift rules yahan nahi lagte (koi shift hi nahi jo night
                // shift ho).
                // (Audit log mein shift ka naam 'No shift assigned (latest shift end)' darj hota hai.)
                $grace = $globalGrace;
                $effectiveShift = new \App\Models\Shift([
                    'name' => 'No shift assigned (latest shift end)',
                    'end_time' => $fallbackEnd,
                    'is_night_shift' => false,
                    'auto_checkout_enabled' => true,
                ]);
            } else {
                // Jo shift kabhi opt-in nahi hui (ya uska end_time nahi), ya shift ke baghair
                // employee jiske liye koi fallback shift nahi, use kabhi haath nahi lagaya
                // jata.
                continue;
            }

            foreach ([0, 1] as $daysAgo) {
                $shiftDay = $now->copy()->subDays($daysAgo);
                // Schedule (2026-12-05): off day per EACH employee's own
                // schedule (WorkSchedule) — not one global weekend. An
                // employee with no In punch on that shift-day is skipped
                // (counted as skipped_not_working_day), but an employee who
                // DID punch in on an off day (Weekend Work) is still checked
                // out — they are on site, their Out must be recorded and
                // their weekend-work hours must count.
                $hasInToday = static::hasInPunchOnShiftDay($employee, $shiftDay, $effectiveShift, $punchesByEmployee->get($employee->employee_id) ?? collect());
                if (! \App\Services\WorkSchedule::isWorkingDay($employee, $shiftDay, $sweepHolidays) && ! $hasInToday) {
                    $summary['skipped_not_working_day']++;
                    continue;
                }

                $endAt = $shiftDay->copy()->setTimeFromTimeString($effectiveShift->end_time);
                if ($effectiveShift->is_night_shift) {
                    // D din se shuru hone wali night shift D+1 ki subah khatam hoti hai.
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
     * Schedule (2026-12-05): kya employee ne is shift-day par
     * check-in kiya? Off-day skip ka faisla is par hai — punch
     * ho to Weekend Work, aur auto check-out chalta hai. Night
     * shift: agle din subah 12 se pehle ka In bhi isi shift-day
     * ka hai (wahi shiftDayKey rule).
     */
    protected static function hasInPunchOnShiftDay(Employee $employee, Carbon $shiftDay, $shift, $preloaded): bool
    {
        $dayStart = $shiftDay->copy()->startOfDay();
        $dayEnd = $shiftDay->copy()->endOfDay();
        $nextDayStart = $dayStart->copy()->addDay();
        $nextDayNoon = $nextDayStart->copy()->setTime(12, 0, 0);

        return collect($preloaded)
            ->where('punch_type', 'in')
            ->contains(function ($p) use ($dayStart, $dayEnd, $shift, $nextDayStart, $nextDayNoon) {
                $at = Carbon::parse($p->punch_time);
                if ($at->between($dayStart, $dayEnd)) {
                    return true;
                }

                return $shift->is_night_shift && $at->between($nextDayStart, $nextDayNoon);
            });
    }

    /**
     * Ek employee ko ek shift-day ke liye check-out karta hai. Wapas karta hai: 'checked_out',
     * 'no_in', 'already_out', 'late_in' ya 'duplicate'. $preloaded us employee ke poore sweep
     * window ke punches hote hain (run() se ek dafa bulk-load hue); jab diye jayen to yahan koi
     * query nahi chalti.
     * (Sirf run() is ko bulata hai.)
     */
    protected static function checkOutShiftDay(Employee $employee, $shift, Carbon $shiftDay, Carbon $cutoff, int $grace, $preloaded = null): string
    {
        $dayStart = $shiftDay->copy()->startOfDay();
        $dayEnd = $shiftDay->copy()->endOfDay();

        if ($preloaded !== null) {
            // Bulk-load hue set ko memory mein filter karo: khud shift-day, aur — NIGHT shift
            // ke liye — D+1 ki subah (dopahar se pehle), jo D ki hoti hai. In ka window Out
            // wale rule jaisa hi hai — D+1 ki subah ka In isi shift-day ka In hai, kal ka
            // nahi.
            // Night shift na ho to sirf usi din ke punches liye jate hain.
            // (Punches ko punch_time ke hisaab se sort karke wapas kiya jata hai.)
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
                        // Night shift: kal subah ki punches (dopahar se pehle) isi shift-day ki
                        // hoti hain, shiftDayKey() ki tarah — In punches bhi, sirf Out nahi (In
                        // ka window Out wale rule jaisa hi hai).
                        // D+1 ki subah ka matlab hai us din 00:00 se 12:00 tak.
                        // (Yeh rasta sirf tab chalta hai jab $preloaded na diya gaya ho.)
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

        // Jab last In auto check-out time ke BAAD ho to employee ne der se check-in kiya —
        // cutoff par Out lagana In se PEHLE par jata. Skip karo (alag 'late_in' result), In
        // se pehle kabhi Out nahi banao.
        // Agar In cutoff ke barabar ho to bhi theek hai — sirf BAAD wala In skip hota hai.
        // (Yeh check already_out wali check se pehle hoti hai.)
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
            // verification_* mass-assignable nahi hain — is liye alag se set kiye jate hain
            // (auto punch ki koi device verification hoti hi nahi, kabhi 'verified' nahi).
            // (verification_factors null aur status 'not_applicable' rakhe jate hain.)
            $punch->verification_factors = null;
            $punch->verification_status = 'not_applicable';
            $punch->save();
        } catch (\Illuminate\Database\QueryException $e) {
            // Check-then-act race: DB dedup unique index ne ek hi waqt ka doosra auto check-out
            // pakar liya — yeh doosri run ko pehli run ka punch milna hai, ghalti nahi.
            // (Sirf 23 se shuru hone wale error code par 'duplicate' milta hai, baaki phenke jate hain.)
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
