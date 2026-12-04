<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function monthly(Request $request)
    {
        Gate::authorize('view-reports');

        // Fix (Review P1-01 / Technical P1-4): an invalid ?month= used to
        // reach Carbon::createFromFormat() in compute() and 500. Validate
        // first — a bad value now redirects back with an error, never a 500.
        $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $data = $this->compute($request);

        return view('reports.monthly', $data);
    }

    /**
     * Daily attendance detail (Role Test HR): one date, every active
     * employee NAMED as present / late / on leave / absent — the HR
     * dashboard only ever showed counts. A bad ?date= redirects with
     * an error, never a 500 (same validation rule as monthly()).
     */
    public function daily(Request $request)
    {
        Gate::authorize('view-reports');

        $request->validate(['date' => 'nullable|date']);
        $date = Carbon::parse($request->input('date', Carbon::today()->toDateString()))->startOfDay();
        $dateStr = $date->toDateString();

        $employees = Employee::with(['department', 'shift'])
            ->where('is_active', true)->orderBy('name')->get();

        $punches = AttendancePunch::whereDate('punch_time', $dateStr)
            ->orderBy('punch_time')->get()->groupBy('employee_id');
        // Night shift: a pre-noon Out tomorrow belongs to today's shift.
        $nextDayOuts = AttendancePunch::whereDate('punch_time', $date->copy()->addDay()->toDateString())
            ->where('punch_type', 'out')->whereTime('punch_time', '<', '12:00')
            ->get()->groupBy('employee_id');
        $leaves = Leave::where('status', 'approved')
            ->where('from_date', '<=', $dateStr)->where('to_date', '>=', $dateStr)
            ->get()->groupBy('employee_id');
        $isHoliday = Holiday::whereDate('date', $dateStr)->exists();
        $isWeekend = $date->dayOfWeekIso >= 6;
        $dayEnded = $date->isPast() || ($date->isToday() && Carbon::now()->hour >= 17);

        $rows = [];
        $summary = ['present' => 0, 'late' => 0, 'on_leave' => 0, 'absent' => 0, 'weekend_holiday' => 0];
        foreach ($employees as $employee) {
            $shift = $employee->shift ?? Shift::first();
            $dayPunches = collect($punches[$employee->employee_id] ?? []);
            if ($shift?->is_night_shift) {
                $dayPunches = $dayPunches->merge($nextDayOuts[$employee->employee_id] ?? []);
            }
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            $onLeave = isset($leaves[$employee->id]);
            $otMinutes = 0;
            if ($shift && $lastOut && $shift->end_time) {
                $endAt = Carbon::parse($lastOut->punch_time)->copy()->setTimeFromTimeString($shift->end_time);
                $outAt = Carbon::parse($lastOut->punch_time);
                if ($outAt->gt($endAt)) {
                    $otMinutes = $endAt->diffInMinutes($outAt);
                }
            }
            if ($onLeave) {
                $status = 'On leave';
                $summary['on_leave']++;
            } elseif ($isWeekend || $isHoliday) {
                $status = $isHoliday ? 'Holiday' : 'Weekend';
                if ($firstIn) {
                    $status = 'Present';
                    $summary['present']++;
                } else {
                    $summary['weekend_holiday']++;
                }
            } elseif (! $firstIn) {
                $status = $dayEnded ? 'Absent' : 'Not yet';
                if ($status === 'Absent') {
                    $summary['absent']++;
                }
            } else {
                $lateAt = null;
                if ($shift && $shift->late_time) {
                    $lateAt = Carbon::parse($firstIn->punch_time)->copy()->setTimeFromTimeString($shift->late_time)
                        ->addMinutes((int) ($shift->grace_minutes ?? 0));
                }
                $status = ($lateAt && Carbon::parse($firstIn->punch_time)->gt($lateAt)) ? 'Late' : 'Present';
                $summary[$status === 'Late' ? 'late' : 'present']++;
            }
            // Round 4 (Market: Effective vs Gross hours) — same
            // pairing rule as DashboardController::dayHours():
            // Gross = last Out − first In; Effective = sum of paired
            // In→Out spans. Gross is null on a missing Out.
            $dayHours = $this->dayHours($dayPunches);
            $rows[] = [
                'employee_id' => $employee->employee_id,
                'name' => $employee->name,
                'department' => $employee->department?->name ?? '—',
                'status' => $status,
                'first_in' => $firstIn ? Carbon::parse($firstIn->punch_time)->format('h:i A') : null,
                'last_out' => $lastOut ? Carbon::parse($lastOut->punch_time)->format('h:i A') : null,
                'ot_hours' => round($otMinutes / 60, 1),
                'gross_hours' => $dayHours['gross'],
                'effective_hours' => $dayHours['effective'],
                'missing_out' => $dayHours['missing_out'],
            ];
        }

        return view('reports.daily', [
            'date' => $dateStr,
            'rows' => $rows,
            'summary' => $summary,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('view-reports');

        // Same month validation as monthly() — a bad ?month= must not 500 the export either.
        $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $data = $this->compute($request);
        $month = $data['month'];

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee ID', 'Name', 'Department', 'Working Days', 'Present Days', 'Late Days', 'Early Out Days', 'Missing Out Days', 'Absent Days', 'Casual Leave', 'Earned Leave', 'Sick Leave', 'OT Hours (approx)']);
            foreach ($data['rows'] as $row) {
                fputcsv($out, [
                    $row['employee_id'], $row['name'], $row['department'],
                    $row['working_days'], $row['present_days'], $row['late_days'], $row['early_out_days'],
                    $row['missing_out_days'],
                    $row['absent_days'], $row['leave_casual'], $row['leave_earned'],
                    $row['leave_sick'], $row['ot_hours'],
                ]);
            }
            fclose($out);
        }, "attendance-{$month}.csv", ['Content-Type' => 'text/csv']);
    }

    /**
     * Monthly per-employee summary, computed from recorded punches, shifts
     * and approved leaves — all date-scoped to the chosen month.
     * Assumptions (shown in the view): working days are Mon–Fri; OT =
     * hours after the shift end_time; absent = working days − present −
     * approved leave days (never below 0). Leave days are working days
     * only (Round 5 P1 #7 — same as LeaveController::leaveDays(), so the
     * report and the balance can no longer disagree); a half-day leave
     * counts 0.5. missing_out_days = days with an In punch but no Out
     * punch (Round 5 P1 #8).
     */
    protected function compute(Request $request): array
    {
        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $departmentId = $request->input('department_id');
        // Department Manager (2026-12-03): the report is FORCED to
        // their own department — a ?department_id= for another
        // department is ignored, never honoured (monthly() and the
        // CSV export both go through compute()).
        $user = auth()->user();
        if ($user->isDepartmentManager()) {
            $departmentId = $user->managedDepartmentId();
        }
        // Round 6 (Panel Round 5, Dept Manager FAIL 2): an UNLINKED
        // manager has managedDepartmentId() === null, so $departmentId
        // is null and the ->when($departmentId) filter below is
        // skipped — the report (view AND CSV, both go through
        // compute()) showed ALL departments. A manager with no
        // department sees NOTHING, never everything: force the empty
        // result, same as LeaveController / PunchCorrectionRequest
        // / DashboardController already do.
        $managerUnlinked = $user->isDepartmentManager() && $departmentId === null;
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $scopeEnd = $end->isFuture() ? Carbon::today() : $end;

        // Inactive (left) employees stay out of the payroll report
        // (Panel Round 2, P1 #4).
        $employees = Employee::with(['department', 'shift'])
            ->where('is_active', true)
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->when($managerUnlinked, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('name')
            ->get();

        // P2-11: punches and approved leaves are now filtered by the
        // report's employee scope IN THE QUERY (department / manager
        // scope via the $employees list below) — the old code fetched
        // every punch and every approved leave for the month, then
        // filtered in memory at the employee-row stage, loading other
        // departments' data on every report (including a department
        // manager's, whose report is forced to their own department).
        $employeeCodes = $employees->pluck('employee_id')->all();
        $employeeIds = $employees->pluck('id')->all();
        // Night shift (HR Fix, Team A): fetch one extra day so the
        // last day's Out punch (tomorrow morning) can pair with its In.
        $punches = AttendancePunch::whereIn('employee_id', $employeeCodes)
            ->whereBetween('punch_time', [$start->copy()->startOfDay(), $end->copy()->addDay()->endOfDay()])
            ->orderBy('punch_time')
            ->get()
            ->groupBy('employee_id');

        $leaves = Leave::where('status', 'approved')
            ->whereIn('employee_id', $employeeIds)
            ->where('from_date', '<=', $end->toDateString())
            ->where('to_date', '>=', $start->toDateString())
            ->get()
            ->groupBy('employee_id');

        // Working days (Mon–Fri) in the month, up to today if current
        // month. HR Fix (Team A): holidays are not working days, so
        // they no longer inflate the absent count (absent =
        // workingDays − present − leaveDays).
        $monthHolidays = Holiday::datesBetween($start->toDateString(), $scopeEnd->toDateString());
        $workingDays = 0;
        for ($d = $start->copy(); $d->lte($scopeEnd); $d->addDay()) {
            if ($d->dayOfWeekIso <= 5 && ! $monthHolidays->contains($d->toDateString())) {
                $workingDays++;
            }
        }

        $rows = [];
        foreach ($employees as $employee) {
            $shift = $employee->shift ?? Shift::first();
            // Night shift (HR Fix, Team A): group by SHIFT date — a
            // pre-noon Out on a night shift belongs to the previous
            // day (see nightShiftDayKey()). Drop groups outside this
            // month, so the extra fetched day never counts as present.
            $empPunches = ($punches[$employee->employee_id] ?? collect())
                ->groupBy(fn ($p) => $this->nightShiftDayKey($p, $shift))
                ->filter(fn ($v, $k) => $k >= $start->toDateString() && $k <= $scopeEnd->toDateString());

            // Present = days with an 'in' punch. A day with only an
            // 'out' punch (in missing) is NOT present (Panel R2, P1 #4).
            $present = $empPunches->filter(fn ($dayPunches) => $dayPunches->where('punch_type', 'in')->isNotEmpty())->count();
            // Round 5 P1 #8: days with an In punch but NO Out punch.
            // Such a day still counts as Present (it has an In), but HR
            // needs to see it separately — it is a missing check-out.
            $missingOut = $empPunches->filter(fn ($dayPunches) => $dayPunches->where('punch_type', 'in')->isNotEmpty() && $dayPunches->where('punch_type', 'out')->isEmpty())->count();
            $late = 0;
            $earlyOut = 0;
            $otMinutes = 0;

            foreach ($empPunches as $dayPunches) {
                $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
                $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
                if ($shift && $firstIn && $shift->late_time) {
                    $lateAt = Carbon::parse($firstIn->punch_time)->copy()->setTimeFromTimeString($shift->late_time)
                        ->addMinutes((int) ($shift->grace_minutes ?? 0));
                    if (Carbon::parse($firstIn->punch_time)->gt($lateAt)) {
                        $late++;
                    }
                }
                if ($shift && $lastOut && $shift->min_exit_time) {
                    $minExit = Carbon::parse($lastOut->punch_time)->copy()->setTimeFromTimeString($shift->min_exit_time);
                    if (Carbon::parse($lastOut->punch_time)->lt($minExit)) {
                        $earlyOut++;
                    }
                }
                if ($shift && $lastOut && $shift->end_time) {
                    // Night shift: end_time is a morning time on the
                    // Out punch's own (next-day) date, so anchoring on
                    // the Out date — as here — is already correct.
                    $endAt = Carbon::parse($lastOut->punch_time)->copy()->setTimeFromTimeString($shift->end_time);
                    $outAt = Carbon::parse($lastOut->punch_time);
                    if ($outAt->gt($endAt)) {
                        $otMinutes += $endAt->diffInMinutes($outAt);
                    }
                }
            }

            $leaveByType = ['casual' => 0, 'earned' => 0, 'sick' => 0];
            $leaveDays = 0;
            foreach ($leaves[$employee->id] ?? [] as $leave) {
                $from = max($leave->from_date, $start->toDateString());
                $to = min($leave->to_date, $end->toDateString());
                // Round 5 P1 #7: working days (Mon–Fri) only, clipped to
                // this month — the old diffInDays+1 counted weekends too.
                // Half-day leave counts 0.5 (single-day leave only).
                $days = $this->workingDaysInRange($from, $to, (bool) $leave->half_day);
                $leaveByType[$leave->type] = ($leaveByType[$leave->type] ?? 0) + $days;
                $leaveDays += $days;
            }

            $rows[] = [
                'employee_id' => $employee->employee_id,
                'name' => $employee->name,
                'department' => $employee->department?->name ?? '—',
                // Payroll-ready column (Role Test HR): working days in the month.
                'working_days' => $workingDays,
                'present_days' => $present,
                'late_days' => $late,
                'early_out_days' => $earlyOut,
                'missing_out_days' => $missingOut,
                'absent_days' => max(0, $workingDays - $present - $leaveDays),
                'leave_casual' => $leaveByType['casual'],
                'leave_earned' => $leaveByType['earned'],
                'leave_sick' => $leaveByType['sick'],
                'ot_hours' => round($otMinutes / 60, 1),
            ];
        }

        return [
            'month' => $month,
            'department_id' => $departmentId,
            // P2-10: a future month is flagged, not silently shown as
            // a month label with partial (zero) working days — the
            // view shows a clear "future month — no data yet" state.
            // ($start is the 1st of the chosen month; any month after
            // the current one starts in the future.)
            'is_future_month' => $start->isFuture(),
            'is_department_manager' => $user->isDepartmentManager(),
            // Department manager's department dropdown lists ONLY
            // their own department (no other-department option).
            'departments' => $user->isDepartmentManager()
                ? Department::where('id', $user->managedDepartmentId() ?? 0)->orderBy('name')->get()
                : Department::orderBy('name')->get(),
            'working_days' => $workingDays,
            'rows' => $rows,
        ];
    }

    /**
     * Working days (Mon–Fri) between two dates, inclusive — the same
     * count LeaveController::leaveDays() uses (Round 5 P1 #7). A
     * half-day leave counts 0.5 when its single day is a working day.
     * HR Fix (Team A): holidays are excluded, like weekends.
     */
    protected function workingDaysInRange(string $from, string $to, bool $halfDay = false): float
    {
        $holidays = Holiday::datesBetween($from, $to);
        $days = 0;
        for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
            if ($d->dayOfWeekIso <= 5 && ! $holidays->contains($d->toDateString())) {
                $days++;
            }
        }
        if ($halfDay) {
            return $days > 0 ? 0.5 : 0.0;
        }

        return (float) $days;
    }

    /**
     * Round 4 (Market: Effective vs Gross hours) — same rule as
     * DashboardController::dayHours(), kept here so the daily report
     * does not depend on the dashboard controller. Gross = last Out
     * minus first In (full span on site); Effective = sum of paired
     * In→Out durations (gaps between an Out and a later In excluded).
     * An In with no later Out contributes nothing to Effective and
     * makes Gross null — the view shows "—" with a "missing Out"
     * note, never a guessed number.
     */
    protected function dayHours($dayPunches): array
    {
        $sorted = collect($dayPunches)->sortBy('punch_time')->values();
        $firstIn = $sorted->where('punch_type', 'in')->sortBy('punch_time')->first();
        $lastOut = $sorted->where('punch_type', 'out')->sortByDesc('punch_time')->first();

        $effectiveMinutes = 0;
        $openIn = null;
        foreach ($sorted as $p) {
            if ($p->punch_type === 'in') {
                if ($openIn === null) {
                    $openIn = Carbon::parse($p->punch_time);
                }
            } elseif ($p->punch_type === 'out' && $openIn !== null) {
                $effectiveMinutes += $openIn->diffInMinutes(Carbon::parse($p->punch_time));
                $openIn = null;
            }
        }

        $gross = null;
        if ($firstIn && $lastOut) {
            $inAt = Carbon::parse($firstIn->punch_time);
            $outAt = Carbon::parse($lastOut->punch_time);
            if ($outAt->gt($inAt)) {
                $gross = round($inAt->diffInMinutes($outAt) / 60, 1);
            }
        }

        return [
            'gross' => $gross,
            'effective' => round($effectiveMinutes / 60, 1),
            'missing_out' => $openIn !== null,
        ];
    }

    /**
     * Night-shift day key (HR Fix, Team A) — same rule as
     * DashboardController::shiftDayKey(): a pre-noon 'out' punch on
     * a night shift belongs to the previous day's shift, so it pairs
     * with that day's 'in' instead of counting as a next-day
     * out-only day. Day shifts use the punch's own calendar date.
     */
    protected function nightShiftDayKey($punch, $shift): string
    {
        $at = Carbon::parse($punch->punch_time);
        if ($shift && ($shift->is_night_shift ?? false)
            && $punch->punch_type === 'out' && $at->hour < 12) {
            return $at->copy()->subDay()->toDateString();
        }

        return $at->toDateString();
    }
}
