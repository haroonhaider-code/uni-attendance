<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\LeaveEncashment;
use App\Models\LeaveEncashmentSetting;
use Illuminate\Support\Carbon;

/**
 * Saal ke end par leave encashment calculator — SIRF REPORT, kabhi payment nahi. Yeh sirf
 * gin-ta aur dikhata hai, kuch badalta nahi. LeaveBalance::rolloverYear() se juda hai.
 *
 * Closing year ke LeaveBalance rows parhta hai aur SIRF tab jab us saal ki Admin/HR setting
 * ON ho, har employee ke liye gin-ta hai:
 *
 *   unused        = entitled - used - us saal ki PENDING aur HEAD-APPROVED leaves ke
 *                   reserved din (wahi reservation rule jo LeaveBalance::rolloverYear() mein
 *                   hai, taake December ki pending ya head-approved leave encashable din
 *                   kabhi na barhaye)
 *   carried       = earned: min(unused, 5); casual/sick: 0 (woh lapse ho jati hain)
 *   encashable    = min(max_encashable_days, unused - carried), har employee ke liye
 *                   encashable types mein mila kar, kabhi 0 se kam nahi
 *   amount        = encashable_days x rate_per_day (rate HR/Admin dalta hai; NULL rate ho
 *                   to amount "not set" dikhaya jata hai)
 *
 * Yeh kabhi NAHI karta (jaan-boojh kar):
 * - LeaveBalance ki koi row kabhi nahi likhta: rolloverYear() wala carry/lapse waise hi
 *   rehta hai — encashable din carry se OOPAR wale din hote hain, carry phir bhi poori milti hai.
 * - LeaveEncashment ki koi row nahi banata aur kuch Paid mark nahi karta: payment status
 *   leave_encashments se parha jata hai (rows sirf wahan hoti hain jahan HR/Admin ne haath se
 *   Paid/Unpaid mark kiya ho) aur jaisa hai waisa dikhaya jata hai.
 * - Khud se kabhi nahi chalta: na koi command, na schedule, na model event use bulata hai.
 *   Report page aur rollover command ki maloomati summary use khaas tor par, maang par bulate hain.
 * - Setting OFF ho (default, setting row na ho to bhi): enabled=false aur ZERO rows milti
 *   hain — bulane wala default-rule wala notice dikhata hai, aur kuch nahi badalta.
 *
 * report() hi is class ka asal kaam hai: aik closing year ki poori report banata hai,
 * jisme har employee ki row, total din, total amount aur paid/unpaid ginti hoti hai.
 */
class LeaveEncashmentCalculator
{
    /**
     * Closing year ki poori encashment report banata hai ($employeeIds diye jayen to sirf un employees ki); setting OFF ho ya koi encashable type na ho to enabled=false aur khaali rows milti hain.
     *
     * @return array{enabled: bool, year: int, rate_per_day: float|null,
     *   max_encashable_days: float, encashable_types: array,
     *   rows: array<int, array>, total_days: float, total_amount: float|null,
     *   paid_count: int, unpaid_count: int}
     */
    public static function report(int $year, ?array $employeeIds = null): array
    {
        $setting = LeaveEncashmentSetting::effectiveFor($year);

        $empty = [
            'enabled' => false,
            'year' => $year,
            'rate_per_day' => $setting['rate_per_day'],
            'max_encashable_days' => $setting['max_encashable_days'],
            'encashable_types' => $setting['encashable_types'],
            'rows' => [],
            'total_days' => 0.0,
            'total_amount' => null,
            'paid_count' => 0,
            'unpaid_count' => 0,
        ];

        // DEFAULT (OFF): encashment bilkul ginni hi nahi jati.
        if (! $setting['is_enabled']) {
            return $empty;
        }

        $types = array_values(array_intersect(
            (array) $setting['encashable_types'],
            array_keys(LeaveBalance::DEFAULT_ENTITLEMENT)
        ));
        if ($types === []) {
            return $empty;
        }

        // Inactive (ja chuke) employees report se bahar hote hain — unke koi encashable din
        // nahi hote.
        $employees = Employee::where('is_active', true)->orderBy('name')
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('id', $employeeIds))
            ->get();

        $employeeIdsList = $employees->pluck('id')->all();

        // Loop ko chahiye wali cheezain EK report run mein EK dafa bulk-load hoti hain —
        // balances (employee|type), zinda (pending + head_approved) leaves (employee|type ke
        // hisaab se group), aur saal ki holidays ek dafa — warna har employee/type par alag
        // queries lagtin.
        // Is se har employee/type par alag balance, leave aur holiday query nahi lagti.
        // (Paid rows bhi isi tarah ek dafa load hote hain, neeche dekhen.)
        $balances = LeaveBalance::where('year', $year)
            ->whereIn('employee_id', $employeeIdsList)
            ->get()
            ->keyBy(fn ($b) => $b->employee_id.'|'.$b->type);

        $pendingLeaves = Leave::whereIn('employee_id', $employeeIdsList)
            ->whereIn('status', ['pending', 'head_approved'])
            ->whereIn('type', $types)
            ->where('from_date', '<=', $year.'-12-31')
            ->where('to_date', '>=', $year.'-01-01')
            ->get()
            ->groupBy(fn ($l) => $l->employee_id.'|'.$l->type);

        $yearHolidays = Holiday::datesBetween($year.'-01-01', $year.'-12-31');

        $paidRows = LeaveEncashment::where('year', $year)
            ->whereIn('employee_id', $employeeIdsList)
            // paidBy eager-load kiya jata hai — neeche wala loop har paid row par $paid->paidBy
            // parhta hai, warna har row par users ki alag query lagti.
            // (Yeh LeaveEncashment rows ko employee|type ke hisaab se key karta hai.)
            ->with('paidBy')
            ->get()
            ->keyBy(fn ($r) => $r->employee_id.'|'.$r->type);

        $rows = [];
        $totalDays = 0.0;
        $totalAmount = 0.0;
        $hasAmount = $setting['rate_per_day'] !== null;
        $paidCount = 0;
        $unpaidCount = 0;

        foreach ($employees as $employee) {
            $capLeft = (float) $setting['max_encashable_days'];
            foreach ($types as $type) {
                $old = $balances->get($employee->id.'|'.$type);
                if (! $old) {
                    continue;
                }
                $reserved = static::pendingReservedDays(
                    $employee->id, $type, $year,
                    $pendingLeaves->get($employee->id.'|'.$type) ?? collect(),
                    $yearHolidays
                );
                $unused = max(0.0, (float) $old->entitled - (float) $old->used - $reserved);
                $carried = $type === 'earned'
                    ? min($unused, (float) LeaveBalance::EARNED_CARRY_MAX)
                    : 0.0;
                // Carry se oopar wale din, bache hue per-employee cap se cap kiye hue.
                $encashable = max(0.0, min($capLeft, $unused - $carried));
                $capLeft = max(0.0, $capLeft - $encashable);
                if ($encashable <= 0) {
                    continue;
                }
                $rate = $setting['rate_per_day'];
                $amount = $rate !== null ? round($encashable * $rate, 2) : null;
                $paid = $paidRows->get($employee->id.'|'.$type);
                $status = $paid?->status ?? 'unpaid';
                $status === 'paid' ? $paidCount++ : $unpaidCount++;

                $rows[] = [
                    'employee' => $employee,
                    'type' => $type,
                    'unused' => $unused,
                    'carried' => $carried,
                    'encashable_days' => $encashable,
                    'rate_per_day' => $rate,
                    'amount' => $amount,
                    'status' => $status,
                    'paid_by' => $paid?->paidBy,
                    'paid_at' => $paid?->paid_at,
                ];
                $totalDays += $encashable;
                if ($amount !== null) {
                    $totalAmount += $amount;
                }
            }
        }

        return [
            'enabled' => true,
            'year' => $year,
            'rate_per_day' => $setting['rate_per_day'],
            'max_encashable_days' => $setting['max_encashable_days'],
            'encashable_types' => $types,
            'rows' => $rows,
            'total_days' => $totalDays,
            'total_amount' => $hasAmount ? round($totalAmount, 2) : null,
            'paid_count' => $paidCount,
            'unpaid_count' => $unpaidCount,
        ];
    }

    /**
     * Ek type ki PENDING aur HEAD-APPROVED leaves ke reserved din, ek saal mein — wahi
     * working-day rule jo LeaveBalance::rolloverYear() mein hai (Mon–Fri, holidays nikaal
     * kar; half-day apne saal mein 0.5 gina jata hai).
     * Head-approved leave apne din pending wali tarah hi reserve karti hai
     * (LeaveController::pendingDays() aur LeaveBalance::restoreCarryAfterRejection() wala
     * rule) — warna report har head-approved leave par encashable din zyada batati.
     * $leaves / $holidays report() se bulk-load hue collections hote hain; na diye jayen to
     * method khud query karta hai (akele employee wale bulane wale).
     * (Yeh method report() ke andar har employee/type par bulaya jata hai.)
     *
     * (Reserved din unused ginne mein entitled - used se ghata diye jate hain.)
     */
    protected static function pendingReservedDays(int $employeeId, string $type, int $year, $leaves = null, $holidays = null): float
    {
        $reserved = 0.0;
        $leaves ??= Leave::where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'head_approved'])->where('type', $type)
            ->where('from_date', '<=', $year.'-12-31')
            ->where('to_date', '>=', $year.'-01-01')->get();
        foreach ($leaves as $pending) {
            $reserved += static::workingDaysInYear($pending->from_date, $pending->to_date, (bool) $pending->half_day, $year, $holidays);
        }

        return $reserved;
    }

    /**
     * Ek leave ki range mein se us saal ke working days ginta hai (Mon–Fri, holidays
     * nikaal kar) — wahi rule jo LeaveBalance::rolloverYear() mein hai. Half-day ho to
     * sirf us din ko dekha jata hai (0.5 ya 0.0). pendingReservedDays() is ko bulata hai;
     * $holidays na diye jayen to khud query karta hai. Wapas karta hai float din.
     */
    protected static function workingDaysInYear($from, $to, bool $halfDay, int $year, $holidays = null): float
    {
        $start = Carbon::parse($from);
        $end = Carbon::parse($to);
        // Bulane wala (report()) saal ki holidays ek dafa deta hai; akele call par bhi leave
        // ki apni range ki holidays li jati hain, pehle ki tarah.
        // (Half-day ho to sirf us din ko dekha jata hai, poora loop nahi chalta.)
        $holidays ??= Holiday::datesBetween($start->toDateString(), $end->toDateString());
        if ($halfDay) {
            return ($start->year === $year && $start->dayOfWeekIso <= 5 && ! $holidays->contains($start->toDateString())) ? 0.5 : 0.0;
        }
        $days = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if ($d->year === $year && $d->dayOfWeekIso <= 5 && ! $holidays->contains($d->toDateString())) {
                $days++;
            }
        }

        return (float) $days;
    }
}
