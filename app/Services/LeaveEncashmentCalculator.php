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
 * Year-end leave encashment calculator — REPORT ONLY, never a payment.
 *
 * Reads LeaveBalance rows for the closing year and, ONLY when the
 * Admin/HR setting for that year is ON, computes per employee:
 *
 *   unused        = entitled - used - days reserved by PENDING and
 *                   HEAD-APPROVED leaves in that year (same reservation
 *                   rule as LeaveBalance::rolloverYear(), so a pending
 *                   or head-approved Dec leave never inflates the
 *                   encashable days)
 *   carried       = earned: min(unused, 5); casual/sick: 0 (they lapse)
 *   encashable    = min(max_encashable_days, unused - carried), per
 *                   employee across encashable types, never below 0
 *   amount        = encashable_days x rate_per_day (rate is entered by
 *                   HR/Admin; NULL rate = amount shown as "not set")
 *
 * What this NEVER does (by design):
 * - never writes a LeaveBalance row: the carry/lapse in rolloverYear()
 *   is untouched — encashable days are the days ABOVE the carry, the
 *   carry itself is still granted in full.
 * - never creates a LeaveEncashment row and never marks anything Paid:
 *   payment status is read from leave_encashments (rows only exist
 *   where HR/Admin marked Paid/Unpaid by hand) and shown as-is.
 * - never runs on its own: no command, schedule or model event calls
 *   it. The report page and the rollover command's informational
 *   summary call it explicitly, on demand.
 * - when the setting is OFF (default, including no setting row at
 *   all): returns enabled=false and ZERO rows — the caller shows the
 *   default-rule notice instead, and nothing changes.
 */
class LeaveEncashmentCalculator
{
    /**
     * Full encashment report for a closing year.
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

        // DEFAULT (OFF): no encashment is calculated at all.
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

        // Master Report 8 P2: inactive (left) employees are excluded
        // from the encashment report — they hold no encashable days.
        $employees = Employee::where('is_active', true)->orderBy('name')
            ->when($employeeIds !== null, fn ($q) => $q->whereIn('id', $employeeIds))
            ->get();

        $employeeIdsList = $employees->pluck('id')->all();

        // Master Report 8 P2 (N+1): bulk-load everything the loop
        // below needs ONCE per report run — balances keyed by
        // employee|type, live (pending + head_approved) leaves grouped
        // by employee|type, and the year's holidays once — instead of
        // one balance query + one leaves query + one holidays query
        // per employee/type (and per leave inside workingDaysInYear).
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
            // Master Report 8 P1-30: eager-load paidBy — the loop
            // below reads $paid->paidBy for every paid row, which
            // used to fire one users query per row (N+1).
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
                // Days above the carry, capped by the remaining per-employee cap.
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
     * Days reserved by PENDING and HEAD-APPROVED leaves of one type
     * in one year — same working-day rule as
     * LeaveBalance::rolloverYear() (Mon–Fri, holidays excluded; a
     * half-day counts 0.5 in its own year). Master Report 8 P1: a
     * head_approved leave reserves its days exactly like a pending
     * one (same rule as LeaveController::pendingDays() and
     * LeaveBalance::restoreCarryAfterRejection()) — the old code
     * counted only 'pending', so the report overstated encashable
     * days for every head-approved leave. $leaves / $holidays are
     * the bulk-loaded collections from report(); when omitted the
     * method queries them itself (single-employee callers).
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

    protected static function workingDaysInYear($from, $to, bool $halfDay, int $year, $holidays = null): float
    {
        $start = Carbon::parse($from);
        $end = Carbon::parse($to);
        // Master Report 8 P2 (N+1): the caller (report()) passes the
        // year's holidays once; a standalone call still fetches the
        // leave's own range, as before.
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
