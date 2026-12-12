<?php

namespace App\Services;

use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * WorkSchedule - kaam ke din ka EK shared hisaab (2026-12-05,
 * Haroon ki clarification: Sat/Sun sirf REGULAR staff ke liye
 * off hain - Security aur Maintenance staff weekend par bhi
 * aate hain).
 *
 * Masla ye tha ke "working day" ka rule har jagah alag likha
 * tha - DashboardController, EmployeeController (My Record),
 * ReportController, LeaveController aur LeaveBalance mein
 * `dayOfWeekIso <= 5` ki copy-paste lines - aur woh copies
 * pehle bhi drift kar chuki hain (DayHours ka lesson). Ab
 * schedule / absent / weekend-work ka har faisla SIRF yahan
 * hota hai; controllers aur services is class ko call karte
 * hain, apna rule nahi banate.
 *
 * Schedule ke usool (har employee ke APNE schedule se):
 * - Weekly pattern: off days = employee ka override (agar ho)
 *   warna shift ke off days, warna default Sat+Sun ([6, 7]).
 *   Khali list [] matlab 7 din kaam (koi weekly off nahi).
 * - Rotating pattern: shift par cycle hota hai (masalan 6 din
 *   ka cycle, positions 5-6 off) aur anchor date - us din se
 *   cycle gin kar off din nikalta hai. Employee override
 *   rotating par NAHI lagta (sirf weekly par).
 * - Working day = na off day, na holiday, aur joining date
 *   ke baad ka din. Joining se pehle ka din kabhi working
 *   nahi, is liye kabhi Absent bhi nahi.
 * - Off din par punch = "Weekend Work" - status bhi, aur
 *   us din ke kaam ke minutes OT approval flow mein jate
 *   hain (Head/HR ki approval se pehle OT count nahi hota
 *   - wohi purana rule, yahan reuse).
 * - Leave ke din bhi isi schedule se ginte hain: off din
 *   par leave balance kharch nahi hota.
 *
 * ISO weekday: 1 = Monday ... 7 = Sunday.
 */
class WorkSchedule
{
    /** Default off days: Saturday (6) aur Sunday (7). */
    public const DEFAULT_OFF_DAYS = [6, 7];

    /**
     * Employee ke effective weekly off days (ISO 1-7, sorted).
     * Employee override jeetta hai, phir shift, phir default.
     * Rotating shift par ye list use NAHI hoti (wahan cycle
     * se off din nikalta hai) - is liye is method ko rotating
     * ke liye mat poochho, isOffDay() poochho.
     */
    public static function offDaysFor(Employee $employee, Carbon|string|null $date = null): array
    {
        $override = $employee->off_days;
        if (is_array($override)) {
            return static::normaliseOffDays($override);
        }
        // Roster rotation (Team 2, 2026-12-12): date di ho to us din
        // ki EFFECTIVE shift ke off days lo - alternate week mein
        // alternate shift lagti hai, base shift nahi. Pehle hamesha
        // base shift dekhi jati thi, is liye base night shift (off
        // days khali) wala guard alternate day-shift week mein bhi
        // Sat/Sun working gina jata tha. Date na ho to purana
        // behaviour (base shift) hi rehta hai.
        $shift = $date !== null
            ? static::effectiveShiftFor($employee, $date)
            : $employee->shift;
        if ($shift && is_array($shift->off_days)) {
            return static::normaliseOffDays($shift->off_days);
        }

        return static::DEFAULT_OFF_DAYS;
    }

    /** Off-days list saaf karo: sirf 1-7, unique, sorted. */
    public static function normaliseOffDays(array $days): array
    {
        $clean = [];
        foreach ($days as $d) {
            $d = (int) $d;
            if ($d >= 1 && $d <= 7) {
                $clean[] = $d;
            }
        }
        $clean = array_values(array_unique($clean));
        sort($clean);

        return $clean;
    }

    /**
     * Guard roster (2026-12-06): kya ye date guard ka ALTERNATE
     * week (Week B) hai? Anchor Monday se Week A shuru hota hai -
     * us ke baad har doosra hafta Week B hai, repeating.
     * Anchor ya alternate shift na ho to kabhi alternate nahi
     * (false) - guard har hafte base shift par rehta hai.
     * Anchor Monday na bhi ho to us hafte ka Monday liya jata
     * hai, taake beech hafte ki date bhi sahi ginay.
     */
    public static function isAlternateWeek(Employee $employee, Carbon|string $date): bool
    {
        $anchor = $employee->rotation_anchor_date;
        if (! $anchor || ! $employee->alternate_shift_id) {
            return false;
        }
        $anchorMonday = Carbon::parse($anchor)->startOfWeek();
        $dateMonday = ($date instanceof Carbon ? $date->copy() : Carbon::parse($date))->startOfWeek();
        // Anchor se pehle rotation shuru hi nahi hui - base shift.
        if ($dateMonday->lt($anchorMonday)) {
            return false;
        }
        $weeks = $anchorMonday->diffInWeeks($dateMonday, false);

        return ((int) $weeks % 2 + 2) % 2 === 1;
    }

    /**
     * Guard roster (2026-12-06): is date ki EFFECTIVE shift -
     * Week A ho to base shift, Week B ho to alternate shift.
     * Rotation na ho to hamesha base shift. Roster grid aur duty
     * cards dono yahi use karte hain.
     */
    public static function effectiveShiftFor(Employee $employee, Carbon|string $date): ?Shift
    {
        if (! static::isAlternateWeek($employee, $date)) {
            return $employee->shift;
        }

        return $employee->alternateShift ?? Shift::find($employee->alternate_shift_id);
    }

    /**
     * Kya ye date is employee ka off day hai?
     * Rotating shift par cycle se, weekly par off-days list se.
     */
    public static function isOffDay(Employee $employee, Carbon|string $date): bool
    {
        $date = $date instanceof Carbon ? $date->copy()->startOfDay() : Carbon::parse($date)->startOfDay();
        // Roster rotation: us din ki effective shift (alternate week
        // mein alternate shift) - rotating cycle bhi usi ka lagega.
        $shift = static::effectiveShiftFor($employee, $date);

        if ($shift && $shift->isRotating()) {
            $cycle = (int) ($shift->rotation_cycle_days ?? 0);
            $anchor = $shift->rotation_anchor_date;
            $positions = $shift->rotationOffPositions();
            if ($cycle > 0 && $anchor && ! empty($positions)) {
                $anchorDay = Carbon::parse($anchor)->startOfDay();
                // Anchor se pehle ke din bhi cycle mein aate hain
                // (negative modulo ko positive mein badlo).
                $diff = $anchorDay->diffInDays($date, false);
                $position = ((int) $diff % $cycle + $cycle) % $cycle + 1;

                return in_array($position, $positions, true);
            }
            // Rotating likha hai lekin cycle adhoora hai - safe
            // fallback: weekly rule (kabhi crash nahi, kabhi
            // galat off day nahi).
        }

        return in_array($date->dayOfWeekIso, static::offDaysFor($employee, $date), true);
    }

    /** Kya ye date holiday hai? $holidays ho to ek query bhi nahi. */
    public static function isHoliday(Carbon|string $date, $holidays = null): bool
    {
        $day = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();
        if ($holidays instanceof Collection) {
            return $holidays->contains($day);
        }
        if (is_array($holidays)) {
            return in_array($day, $holidays, true);
        }

        return Holiday::isHoliday($day);
    }

    /** Kya ye date employee ki joining date se pehle hai? */
    public static function isBeforeJoining(Employee $employee, Carbon|string $date): bool
    {
        $joining = $employee->joining_date;
        if (! $joining) {
            return false;
        }
        $day = $date instanceof Carbon ? $date->copy()->startOfDay() : Carbon::parse($date)->startOfDay();

        return $day->lt(Carbon::parse($joining)->startOfDay());
    }

    /**
     * Kya ye date is employee ka working day hai?
     * Working = na off day, na holiday, joining ke baad.
     */
    public static function isWorkingDay(Employee $employee, Carbon|string $date, $holidays = null): bool
    {
        if (static::isBeforeJoining($employee, $date)) {
            return false;
        }
        if (static::isHoliday($date, $holidays)) {
            return false;
        }

        return ! static::isOffDay($employee, $date);
    }

    /** Din ki qism: 'working' | 'off' | 'holiday' | 'before_joining'. */
    public static function dayKind(Employee $employee, Carbon|string $date, $holidays = null): string
    {
        if (static::isBeforeJoining($employee, $date)) {
            return 'before_joining';
        }
        if (static::isHoliday($date, $holidays)) {
            return 'holiday';
        }
        if (static::isOffDay($employee, $date)) {
            return 'off';
        }

        return 'working';
    }

    /**
     * Ek range mein is employee ke working days (float - half-day
     * 0.5). Leave, report aur rollover - sab yahi use karte hain,
     * taake balance aur report kabhi disagree na karein.
     * Half-day leave sirf ek din ki hoti hai: us din working ho
     * to 0.5, warna 0.
     */
    public static function workingDaysInRange(Employee $employee, $from, $to, bool $halfDay = false, $holidays = null): float
    {
        $start = $from instanceof Carbon ? $from->copy()->startOfDay() : Carbon::parse($from)->startOfDay();
        $end = $to instanceof Carbon ? $to->copy()->startOfDay() : Carbon::parse($to)->startOfDay();
        if ($holidays === null) {
            $holidays = Holiday::datesBetween($start->toDateString(), $end->toDateString());
        }
        if ($halfDay) {
            return static::isWorkingDay($employee, $start, $holidays) ? 0.5 : 0.0;
        }
        $days = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if (static::isWorkingDay($employee, $d, $holidays)) {
                $days++;
            }
        }

        return (float) $days;
    }

    /**
     * Working days, calendar year ke hisaab se split: [year => days].
     * Dec->Jan leave ke December din 2026 mein, January din 2027
     * mein - kabhi sab ek saal mein nahi (wahi P1 cross-year rule).
     */
    public static function workingDaysByYear(Employee $employee, $from, $to, bool $halfDay = false, $holidays = null): array
    {
        $start = $from instanceof Carbon ? $from->copy()->startOfDay() : Carbon::parse($from)->startOfDay();
        $end = $to instanceof Carbon ? $to->copy()->startOfDay() : Carbon::parse($to)->startOfDay();
        if ($holidays === null) {
            $holidays = Holiday::datesBetween($start->toDateString(), $end->toDateString());
        }
        if ($halfDay) {
            return static::isWorkingDay($employee, $start, $holidays) ? [$start->year => 0.5] : [];
        }
        $perYear = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if (static::isWorkingDay($employee, $d, $holidays)) {
                $perYear[$d->year] = ($perYear[$d->year] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($perYear as $year => $days) {
            $out[$year] = (float) $days;
        }

        return $out;
    }

    /**
     * Ek din ka status - Admin, HR aur Employee dashboards,
     * calendar aur Weekly Report - SAB yahi use karte hain.
     *
     * $opts: has_punch (bool), is_late (bool), on_leave (bool),
     * half_leave (bool), day_ended (bool), holidays (Collection|array|null).
     *
     * Precedence (pehle wala jeetta hai):
     *  1. On leave - half-day leave + punch ho to Late/Present
     *     (kaam wala half din), warna 'On leave'.
     *  2. Holiday - punch ho to Late/Present, warna 'Holiday'.
     *  3. Off day - punch ho to 'Weekend Work' (OT flow mein
     *     jata hai), warna 'Weekend'.
     *  4. No punch - din khatam ho gaya ho to 'Absent', warna
     *     'Not yet' (shift abhi chal rahi hai - ghalat Absent nahi).
     *  5. Punch hai - Late ya Present.
     * Joining se pehle ka din kabhi Absent nahi: woh yahan
     * 'Not yet' aata hai jab punch nahi (caller absent loop mein
     * isWorkingDay() se pehle hi chhaan leta hai).
     */
    public static function dayStatus(Employee $employee, Carbon|string $date, array $opts = []): string
    {
        $date = $date instanceof Carbon ? $date->copy()->startOfDay() : Carbon::parse($date)->startOfDay();
        $hasPunch = (bool) ($opts['has_punch'] ?? false);
        $isLate = (bool) ($opts['is_late'] ?? false);
        $onLeave = (bool) ($opts['on_leave'] ?? false);
        $halfLeave = (bool) ($opts['half_leave'] ?? false);
        $dayEnded = (bool) ($opts['day_ended'] ?? false);
        $holidays = $opts['holidays'] ?? null;

        if ($onLeave) {
            if ($hasPunch && $halfLeave) {
                return $isLate ? 'Late' : 'Present';
            }

            return 'On leave';
        }
        if (static::isHoliday($date, $holidays)) {
            return $hasPunch ? ($isLate ? 'Late' : 'Present') : 'Holiday';
        }
        if (static::isOffDay($employee, $date)) {
            return $hasPunch ? 'Weekend Work' : 'Weekend';
        }
        if (! $hasPunch) {
            return $dayEnded ? 'Absent' : 'Not yet';
        }

        return $isLate ? 'Late' : 'Present';
    }

    /**
     * Night-shift day key - wahi rule jo DashboardController::
     * shiftDayKey(), EmployeeController::recordShiftDayKey() aur
     * ReportController::nightShiftDayKey() mein teen dafa likha
     * tha. Raat ki shift aadhi raat se guzarti hai: subah 12 se
     * pehle ka 'Out' pichle din ki shift ka hai - aur subah 12 se
     * pehle ka 'In' bhi (H-9 fix, 2026-12-07): guard 00:30 In
     * kare to woh pichli shaam 20:00 se shuru hone wale shift-day
     * ka hai, naye din ka nahi. Pehle sirf 'Out' re-key hota tha,
     * to post-midnight 'In' galat din mein girta tha aur Late bhi
     * nahi gina jata tha. Day shift mein punch ki apni calendar
     * date. Cutoff noon hai, wahi jo 'Out' ke liye tha.
     */
    public static function shiftDayKey($punch, $shift): string
    {
        $at = Carbon::parse($punch->punch_time);
        if ($shift && ($shift->is_night_shift ?? false)
            && in_array($punch->punch_type, ['in', 'out'], true) && $at->hour < 12) {
            return $at->copy()->subDay()->toDateString();
        }

        return $at->toDateString();
    }

    /**
     * Shift-day end - the moment this shift-day is over.
     * Day shift: same date at end_time. Night shift: NEXT date
     * at end_time (20:00–04:00 shift-day ends tomorrow 04:00) -
     * wahi rule jo AutoCheckoutService pehle se use karta hai.
     * Null shift / no end_time → null (caller treats as "not
     * ended today" - past calendar day phir bhi ended mana
     * jata hai, dekho EmployeeController::recordShiftDayEnded()).
     */
    public static function shiftDayEnd(Carbon|string $date, $shift): ?Carbon
    {
        if (! $shift || ! $shift->end_time) {
            return null;
        }
        $day = $date instanceof Carbon ? $date->copy()->startOfDay() : Carbon::parse($date)->startOfDay();
        $end = $day->copy()->setTimeFromTimeString($shift->end_time);
        if ($shift->is_night_shift ?? false) {
            $end->addDay();
        }

        return $end;
    }

    /**
     * Late threshold - shift-day par anchored late_time + grace.
     * Ye EK rule hai jo isLate() aur "kitne minute late" wali
     * detail dono istemal karte hain, taake boolean aur detail
     * kabhi disagree na karein. late_time start_time se pehle ho
     * (aadhi raat ke baad ka late_time, masalan 00:30) to agla din
     * lo - wahi rule jo isEarlyOut min_exit par lagata hai. Koi
     * late_time na ho to null (caller late nahi gin sakta). Ye
     * sirf threshold deta hai - Late/OnTime ka faisla isLate()
     * karta hai, is liye is method ko seedha status ke liye
     * istemal mat karo.
     */
    public static function lateThreshold($shift, Carbon|string $shiftDay): ?Carbon
    {
        if (! $shift || ! $shift->late_time) {
            return null;
        }
        $day = $shiftDay instanceof Carbon ? $shiftDay->copy()->startOfDay() : Carbon::parse($shiftDay)->startOfDay();
        $lateAt = $day->copy()->setTimeFromTimeString($shift->late_time)
            ->addMinutes((int) ($shift->grace_minutes ?? 0));
        if (! empty($shift->start_time)) {
            $startAt = $day->copy()->setTimeFromTimeString($shift->start_time);
            // Strictly pehle ho to hi agla din - late_time == start_time
            // matlab zero tolerance, us par rollover galat hoga.
            if ($lateAt->lt($startAt)) {
                $lateAt->addDay();
            }
        }

        return $lateAt;
    }

    /**
     * Late rule: first-in, shift late_time + grace ke baad ho.
     * H-9 fix (2026-12-07): $shiftDay milay aur night shift ho to
     * late_time us shift-day par lagao (isEarlyOut() wala pattern)
     * - warna guard 00:30 In par late_time usi subah ki date par
     * lagta tha (00:30 < 20:30, to 'OnTime' dikhta tha), jabke
     * uska shift-day pichli shaam 20:00 se shuru hua tha. $shiftDay
     * na milay to purana hisaab hi rehta hai (punch ki apni date),
     * taake purane callers na tootein. Day shift par $shiftDay ka
     * koi farq nahi parta: late_time usi din ka hota hai.
     */
    public static function isLate($firstIn, $shift, Carbon|string|null $shiftDay = null): bool
    {
        if (! $firstIn || ! $shift || ! $shift->late_time) {
            return false;
        }
        $inAt = Carbon::parse($firstIn);
        if ($shiftDay !== null && ($shift->is_night_shift ?? false)) {
            $lateAt = static::lateThreshold($shift, $shiftDay);

            return $lateAt !== null && $inAt->gt($lateAt);
        }
        $lateAt = $inAt->copy()->setTimeFromTimeString($shift->late_time)
            ->addMinutes((int) ($shift->grace_minutes ?? 0));

        return $inAt->gt($lateAt);
    }

    /** Early-out rule: last-out, shift min_exit_time se pehle ho. */
    public static function isEarlyOut($lastOut, $shift, Carbon|string|null $shiftDay = null): bool
    {
        if (! $lastOut || ! $shift || ! $shift->min_exit_time) {
            return false;
        }
        $outAt = Carbon::parse($lastOut);
        // Full-function audit 2026-12-05: night shift par min_exit
        // aksar aadhi raat ke baad ka waqt hota hai (masalan
        // 20:00-04:00 shift ka min_exit 03:00) - purana code min_exit
        // ko Out punch ki apni date par lagata tha, to shaam 23:00
        // wala Out (jo agle subah 03:00 se pehle hai, yani early)
        // 'OnTime' dikhta tha. $shiftDay milay to min_exit us
        // shift-day ki timeline par lagao: night shift mein
        // min_exit_time start_time ke barabar ya us se pehle ho to
        // agla din (ShiftController validation ka afterStart rule),
        // warna usi shaam. Day shift aur $shiftDay na milne par
        // purana hisaab hi rehta hai.
        if ($shiftDay !== null && ($shift->is_night_shift ?? false) && ! empty($shift->start_time)) {
            $day = $shiftDay instanceof Carbon ? $shiftDay->copy()->startOfDay() : Carbon::parse($shiftDay)->startOfDay();
            $startAt = $day->copy()->setTimeFromTimeString($shift->start_time);
            $minExit = $day->copy()->setTimeFromTimeString($shift->min_exit_time);
            if ($minExit->lte($startAt)) {
                $minExit->addDay();
            }

            return $outAt->lt($minExit);
        }
        $minExit = $outAt->copy()->setTimeFromTimeString($shift->min_exit_time);

        return $outAt->lt($minExit);
    }

    /**
     * After-shift (overtime) minutes: last Out shift-day ke end se
     * kitna baad hai. Full-function audit 2026-12-05: paanch jagah
     * (DashboardController::mySummary, EmployeeController::
     * myRecordSummary month + weekly, ReportController::daily +
     * compute) end_time ko Out punch ki APNI date par lagate the -
     * night shift (20:00-04:00) par sirf shaam wala Out (23:00,
     * subah wala Out nahi) end 04:00 usi din par lagata tha, to
     * 23:00 > 04:00 se ~19 ghante ka FARZI overtime banta tha.
     * shiftDayEnd() hi sahi anchor hai (day shift: usi din ka
     * end_time; night shift: agle din ka end_time) - wahi rule jo
     * AutoCheckoutService aur rawAfterShiftMinutes() pehle se use
     * karte hain. Day shift par hisaab bilkul waisa hi rehta hai
     * jaisa pehle tha. $lastOut string / Carbon, $shiftDay shift-day
     * ki date (loop ki $d / $dayKey / $date).
     */
    public static function afterShiftMinutes($lastOut, Carbon|string $shiftDay, $shift): int
    {
        if (! $lastOut || ! $shift || ! $shift->end_time) {
            return 0;
        }
        $end = static::shiftDayEnd($shiftDay, $shift);
        if ($end === null) {
            return 0;
        }
        $outAt = Carbon::parse($lastOut);

        return $outAt->gt($end) ? $end->diffInMinutes($outAt) : 0;
    }

    /**
     * Off din par kaam ke minutes (Weekend Work OT).
     * Effective hours (paired In->Out spans) us shift-day ke -
     * poora din OT hai, is liye shift end se koi lena-dena nahi.
     * $punches diye jayein to koi query nahi (sirf night-shift
     * late-In merge, neeche); warna us din ke punches khud load
     * karta hai (night shift: agle din subah 12 se pehle ke Out
     * bhi isi din ke hain).
     * Night shift (cleanup audit 2026-12-05): aadhi raat ke baad
     * ka 'In' pichli shaam se shuru hone wale shift-day ka hai -
     * masalan Sunday off-day, night shift 20:00-04:00, guard
     * 00:30 Monday In aur 04:00 Out kare to woh 3.5 ghante
     * Sunday ke hain, Monday ke nahi. H-9 (2026-12-07) se
     * shiftDayKey() post-midnight 'In' ko bhi pichle shift-day
     * mein daalta hai, is liye neeche ka filter aur late-In load
     * ab doosri dafa ki hifazat hai (caller ne agar punch
     * collection calendar date se group ki ho, ya $punches diye
     * hon jin mein late 'In' na ho) - logic waisa hi rehta hai,
     * har 'In' exactly ek shift-day mein gina jata hai, kabhi do
     * mein nahi.
     * Off din nahi, ya koi punch nahi, to 0.
     */
    public static function weekendWorkMinutes(Employee $employee, Carbon|string $date, $punches = null): int
    {
        $date = $date instanceof Carbon ? $date->copy()->startOfDay() : Carbon::parse($date)->startOfDay();
        if (! static::isOffDay($employee, $date)) {
            return 0;
        }
        $shift = $employee->shift;
        if ($punches === null) {
            $dayStart = $date->copy()->startOfDay();
            $dayEnd = $shift?->is_night_shift
                ? $date->copy()->addDay()->setTime(12, 0, 0)
                : $date->copy()->endOfDay();
            $punches = AttendancePunch::where('employee_id', $employee->employee_id)
                ->whereBetween('punch_time', [$dayStart, $dayEnd])
                ->orderBy('punch_time')
                ->get();
        }
        $punches = collect($punches);
        if ($shift?->is_night_shift ?? false) {
            $prevEnd = static::shiftDayEnd($date->copy()->subDay(), $shift);
            $thisEnd = static::shiftDayEnd($date, $shift);
            // (a) Pichle shift-day ka late 'In' (aadhi raat ke baad,
            // us shift-day ke end tak) is din ka nahi - nikalo.
            // (b) Is shift-day ka late 'In' (agle din aadhi raat ke
            // baad, is shift-day ke end tak) is din ka hai - rakho.
            $punches = $punches->filter(function ($p) use ($shift, $date, $prevEnd, $thisEnd) {
                if (($p->punch_type ?? null) === 'in') {
                    $at = Carbon::parse($p->punch_time);
                    if ($prevEnd !== null && $at->gt($date->copy()->startOfDay()) && $at->lte($prevEnd)) {
                        return false;
                    }
                    if ($thisEnd !== null && $at->gt($date->copy()->addDay()->startOfDay()) && $at->lte($thisEnd)) {
                        return true;
                    }
                }

                return static::shiftDayKey($p, $shift) === $date->toDateString();
            })->values();
            // (c) Caller ne punch collection calendar date se group
            // ki ho to late 'In' usmein nahi hota - use yahan load
            // kar ke gin lo. Shift-day grouping se aaya ho to woh
            // pehle se maujood hota hai (id se dedup, do dafa nahi
            // gina jata). Null-path par woh pehle se collection
            // mein hai (id se dedup).
            if ($thisEnd !== null) {
                $lateIns = AttendancePunch::where('employee_id', $employee->employee_id)
                    ->where('punch_type', 'in')
                    // Lower bound is exclusive (start + 1s): an 'In' at
                    // exactly 00:00 stays with its calendar day, same as
                    // the gt() check in the filter above - never counted twice.
                    ->whereBetween('punch_time', [$date->copy()->addDay()->startOfDay()->addSecond(), $thisEnd])
                    ->orderBy('punch_time')
                    ->get();
                $seen = $punches->pluck('id')->filter()->all();
                foreach ($lateIns as $in) {
                    if (! in_array($in->id, $seen, false)) {
                        $punches->push($in);
                    }
                }
                $punches = $punches->sortBy('punch_time')->values();
            }
        } else {
            // Day shift: sirf is din ke punch rakho (shiftDayKey =
            // calendar date, is liye ye filter no-op jaisa hai).
            $punches = $punches->filter(fn ($p) => static::shiftDayKey($p, $shift) === $date->toDateString())->values();
        }
        if ($punches->isEmpty()) {
            return 0;
        }
        $hours = DayHours::calculate($punches);

        return (int) round($hours['effective'] * 60);
    }
}
