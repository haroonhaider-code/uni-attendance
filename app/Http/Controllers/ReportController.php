<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\OvertimeApproval;
use App\Models\Shift;
use App\Services\WorkSchedule;
use App\Support\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function monthly(Request $request)
    {
        // Payroll Export (Haroon, 2026-12-04): the monthly report IS
        // the payroll export - view-payroll admits Admin/HR (all),
        // department managers (own department only) and plain
        // employees (own row only). IT is denied by the gate.
        Gate::authorize('view-payroll');

        // 2026-12-05 (LeaveBusinessLogicTest failure 6 - department
        // manager scoping): view-payroll admits every active login
        // except IT, so a department manager reached this HTML page
        // (200) even though the monthly report is the payroll report
        // - Admin/HR only (the view-reports comment in
        // AppServiceProvider: "a manager sees their own department
        // on their dashboard, not the payroll report"; Round 5 rule).
        // The 200 came from the gate, not from compute() scoping, so
        // the fix is a 403 here, in monthly() ONLY - NOT in the
        // shared view-payroll gate and NOT in compute(): the payroll
        // CSV export (exportCsv) keeps its own-department scope for
        // managers (PayrollExportTest::test_department_manager_sees_
        // only_own_department expects 200 there), and plain
        // employees keep their own-row view here.
        if (auth()->user()->isDepartmentManager()) {
            abort(403, 'The monthly (payroll) report is for Admin/HR only - a department manager sees their own department on their dashboard, not the payroll report.');
        }

        // Fix (Review P1-01 / Technical P1-4): an invalid ?month= used to
        // reach Carbon::createFromFormat() in compute() and 500. Validate
        // first - a bad value now redirects back with an error, never a 500.
        $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $data = $this->compute($request);

        return view('reports.monthly', $data);
    }

    /**
     * Daily attendance detail (Role Test HR): one date, every active
     * employee NAMED as present / late / on leave / absent - the HR
     * dashboard only ever showed counts. A bad ?date= redirects with
     * an error, never a 500 (same validation rule as monthly()).
     */
    public function daily(Request $request)
    {
        Gate::authorize('view-reports');

        $request->validate(['date' => 'nullable|date']);
        $date = Carbon::parse($request->input('date', Carbon::today()->toDateString()))->startOfDay();
        $dateStr = $date->toDateString();

        // Security fix (Haroon, 2026-12-06 - C2, research doc):
        // Daily Report pehle HAR active employee ko naam se dikhata
        // tha - jisko bhi view-reports toggle mila (Head, IT, plain
        // employee), woh poori company ki attendance dekh leta tha.
        // Ab scope compute() jaisi hai: Admin/HR sab, Head (asli ya
        // acting) sirf apne department(s), baaki sirf apni row.
        // Punches/leaves bhi sirf unhi employees ke liye khenche
        // jate hain - jo dikh nahi sakta, woh query mein bhi nahi.
        $viewer = auth()->user();
        $employeesQuery = Employee::with(['department', 'shift'])
            ->where('is_active', true);
        if (! $viewer->isAdmin() && ! $viewer->isHr()) {
            $headDeptIds = $viewer->headDepartmentIds();
            if ($headDeptIds !== []) {
                $employeesQuery->whereIn('department_id', $headDeptIds);
            } else {
                $ownId = $this->actorEmployeeId();
                $employeesQuery->where('id', $ownId > 0 ? $ownId : -1);
            }
        }
        $employees = $employeesQuery->orderBy('name')->get();
        $scopedIds = $employees->pluck('id')->all();
        $scopedCodes = $employees->pluck('employee_id')->all();

        $punches = AttendancePunch::whereBetween('punch_time', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->whereIn('employee_id', $scopedCodes)
            ->orderBy('punch_time')->get()->groupBy('employee_id');
        // Night shift: a pre-noon Out tomorrow belongs to today's shift.
        // H-9 fix (2026-12-07): a pre-noon 'In' tomorrow belongs to
        // today's shift too - guard 00:30 In kare to woh aaj ki 20:00
        // shift ka hai, kal ka nahi. Pehle sirf 'Out' fetch hota tha,
        // to post-midnight 'In' is din ki row mein aata hi nahi tha
        // (na Late, na Present - 'Absent' ya out-only). Dono types
        // fetch karo; merge neeche sirf night-shift staff par lagta
        // hai, aur shiftDayKey() dono ko pichle shift-day mein
        // daalta hai.
        $nextDay = $date->copy()->addDay();
        $nextDayPunches = AttendancePunch::whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
            ->whereIn('punch_type', ['in', 'out'])
            ->whereIn('employee_id', $scopedCodes)
            ->whereHas('employee.shift', fn ($q) => $q->where('is_night_shift', true))
            ->get()->groupBy('employee_id');
        // M-21 (2026-12-07): head_approved leave bhi on-leave hai -
        // Head ki manzoori ke baad employee chhutti par hai. Sirf
        // 'approved' ginne se woh Absent dikhta tha. Ye sirf report
        // display hai - balance ka hisaab yahan NAHI badalta.
        $leaves = Leave::select(['employee_id', 'type', 'from_date', 'to_date', 'half_day', 'half_period'])
            ->whereIn('status', ['approved', 'head_approved'])
            ->whereIn('employee_id', $scopedIds)
            ->where('from_date', '<=', $dateStr)->where('to_date', '>=', $dateStr)
            ->get()->groupBy('employee_id');
        // Round 5 fix (Technical P1-3): Holiday.date is a DATE column -
        // whereDate() on it compiles to date(date) = ? and is pure
        // overhead; a plain equality is exact.
        $isHoliday = Holiday::where('date', $dateStr)->exists();
        // Round 5 fix (Team 1 F-18): the old code used one global
        // "today 17:00" as the day-end for EVERY employee - a 08:00–
        // 16:00 shift employee was counted "incomplete" at 16:30 (after
        // their shift ended), and a night-shift employee was judged
        // complete at 17:00 while still on duty. Day-end is now per
        // employee: their own shift's end_time; 17:00 only when the
        // employee has no shift assigned at all. (Past dates are always
        // ended; future dates never are.)
        // Full-function audit 2026-12-05: $date is startOfDay, so
        // $date->isPast() was TRUE for TODAY too (00:00 is past by
        // 09:00) - the today branch below was dead code and every
        // no-punch employee showed 'Absent' from early morning,
        // night shift included. A day is ended only once its whole
        // calendar day is past (endOfDay()->isPast()); today ends at
        // the employee's own shift-day end (WorkSchedule::shiftDayEnd
        // - night shift 20:00-04:00 ends tomorrow 04:00, never today
        // 04:00), 17:00 only when no shift/end_time exists.
        $dayEndedFor = function ($shift) use ($date) {
            if ($date->copy()->endOfDay()->isPast()) {
                return true;
            }
            if (! $date->isToday()) {
                return false;
            }
            $end = WorkSchedule::shiftDayEnd($date, $shift);

            return $end
                ? Carbon::now()->gte($end)
                : Carbon::now()->hour >= 17;
        };

        $rows = [];
        $summary = ['present' => 0, 'late' => 0, 'on_leave' => 0, 'absent' => 0, 'weekend_holiday' => 0];
        foreach ($employees as $employee) {
            // Item 11: NO silent Shift::first() fallback - an employee
            // with no shift has no shift; late/OT are not judged.
            $shift = $employee->shift;
            $dayPunches = collect($punches[$employee->employee_id] ?? []);
            if ($shift?->is_night_shift) {
                // H-9: kal subah ke punch merge karne ke baad sirf
                // is shift-day ke punch rakho (shiftDayKey == $date).
                // Warna kal 00:30 wala 'In' aaj bhi Late/Present
                // ginata AUR kal bhi Present ginata (do din present)
                // - aur aaj subah 00:30 wala 'In' (jo kal ki shift
                // ka hai) aaj ki row mein ghus jata. Filter dono
                // taraf se rokta hai: har punch exactly ek shift-day
                // mein gina jata hai.
                $dayPunches = $dayPunches->merge($nextDayPunches[$employee->employee_id] ?? [])
                    ->filter(fn ($p) => WorkSchedule::shiftDayKey($p, $shift) === $dateStr)
                    ->values();
            }
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            $onLeave = isset($leaves[$employee->id]);
            // Full-function audit 2026-12-05: after-shift minutes
            // shared rule se (WorkSchedule::afterShiftMinutes) - end_time
            // ko Out ki apni date par lagane se night shift par shaam
            // 23:00 wala Out ~19 ghante ka farzi OT banata tha.
            $otMinutes = ($shift && $lastOut && $shift->end_time)
                ? WorkSchedule::afterShiftMinutes($lastOut->punch_time, $date, $shift)
                : 0;
            // Din ka status - EK shared rule (WorkSchedule::dayStatus,
            // 2026-12-05): leave > holiday > off day > no punch >
            // Late/Present. Off din par punch = 'Weekend Work' aur
            // present gina jata hai (us din kaam hua); half-day leave
            // + punch = us half din ka Late/Present.
            $halfLeave = collect($leaves[$employee->id] ?? [])
                ->contains(fn ($lv) => (bool) $lv->half_day);
            $status = WorkSchedule::dayStatus($employee, $date, [
                'has_punch' => (bool) $firstIn,
                // H-9: late_time is shift-day ($date) par anchor hota
                // hai, punch ki apni date par nahi - 00:30 wala In
                // pichli shaam 20:00 shift ke liye Late hai, OnTime nahi.
                'is_late' => WorkSchedule::isLate($firstIn?->punch_time, $shift, $date),
                'on_leave' => $onLeave,
                'half_leave' => $halfLeave,
                'day_ended' => $dayEndedFor($shift),
                'holidays' => $isHoliday ? [$dateStr] : [],
            ]);
            match ($status) {
                'Present', 'Weekend Work' => $summary['present']++,
                'Late' => $summary['late']++,
                'On leave' => $summary['on_leave']++,
                'Absent' => $summary['absent']++,
                'Weekend', 'Holiday' => $summary['weekend_holiday']++,
                // 'Not yet' - shift abhi chal rahi hai, kisi bucket
                // mein nahi (ghalat Absent nahi).
                default => null,
            };
            // Round 4 (Market: Effective vs Gross hours) - shared
            // pairing rule (App\Services\DayHours::calculate()):
            // Gross = last Out − first In; Effective = sum of paired
            // In→Out spans. Gross is null on a missing Out.
            $dayHours = \App\Services\DayHours::calculate($dayPunches);
            $rows[] = [
                'employee_id' => $employee->employee_id,
                'name' => $employee->name,
                'department' => $employee->department?->name ?? '-',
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
        // Payroll Export (Haroon, 2026-12-04): same gate + same
        // forced scope as monthly() - the CSV never leaks rows the
        // viewer may not see on screen.
        Gate::authorize('view-payroll');

        // L-1 (2026-12-07): monthly() HTML page aur ye CSV export
        // EK hi rule rakhte hain - department manager dono par 403
        // pata hai. Pehle CSV 200 deta tha jabke page 403, to wahi
        // payroll data export se nikal jata tha jo screen par nahi
        // dikhta tha. Stricter rule rakha hai (403), access widen
        // nahi kiya - manager apne department ki report apne
        // dashboard par dekhta hai, payroll export par nahi.
        if (auth()->user()->isDepartmentManager()) {
            abort(403, 'The monthly (payroll) report is for Admin/HR only - a department manager sees their own department on their dashboard, not the payroll report.');
        }

        // Same month validation as monthly() - a bad ?month= must not 500 the export either.
        $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $data = $this->compute($request);
        $month = $data['month'];

        // Master Report 8 P1-34: every payroll export is audit-logged
        // BEFORE streaming - who exported which month/scope, so a
        // leaked CSV is traceable. The audit lands before the
        // download starts, never after (a cancelled download would
        // otherwise leave no trace).
        \App\Models\AuditLog::record('payroll.exported', null, null, [
            'month' => $month,
            'department_id' => $request->input('department_id'),
            'rows' => count($data['rows']),
            'is_own_only' => $data['is_own_only'],
            'is_department_manager' => $data['is_department_manager'],
        ]);

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            // Payroll columns (Haroon, 2026-12-04): days/hours ONLY -
            // no salary, no per-day rate anywhere in this export.
            // OT (Approved) counts; OT (Unapproved) is shown for
            // transparency and is NOT counted in any total.
            fputcsv($out, ['Employee ID', 'Name', 'Department', 'Working Days', 'Present Days', 'Half Days', 'Late Days', 'Early Out Days', 'Missing Out Days', 'Absent Days', 'Casual Leave', 'Earned Leave', 'Sick Leave', 'OT Hours (Approved)', 'OT Hours (Unapproved - Not Counted)', 'Total Hours (Gross)', 'Effective Hours']);
            foreach ($data['rows'] as $row) {
                // CSV injection defence (2026-12-05): name and
                // department are free text an admin enters - a value
                // starting with = + - @ (or tab/CR) would execute as
                // a formula when the CSV is opened in a spreadsheet.
                // CsvSanitizer prefixes such cells with a single
                // quote; the numeric day/hour columns pass through
                // untouched. (The header row above is static literals
                // and needs no sanitizing.)
                fputcsv($out, CsvSanitizer::sanitizeRow([
                    $row['employee_id'], $row['name'], $row['department'],
                    $row['working_days'], $row['present_days'], $row['half_days'], $row['late_days'], $row['early_out_days'],
                    $row['missing_out_days'],
                    $row['absent_days'], $row['leave_casual'], $row['leave_earned'],
                    $row['leave_sick'], $row['ot_hours_approved'], $row['ot_hours_unapproved'],
                    $row['total_hours'], $row['effective_hours'],
                ]));
            }
            fclose($out);
        }, "payroll-{$month}.csv", ['Content-Type' => 'text/csv']);
    }

    /**
     * Monthly per-employee summary, computed from recorded punches, shifts
     * and approved leaves - all date-scoped to the chosen month.
     * Assumptions (shown in the view): working days are PER EMPLOYEE,
     * from their own shift schedule (WorkSchedule - weekly off days /
     * rotating cycle / joining date); the header shows the standard
     * Mon–Fri count only. OT = hours after the shift end_time; absent
     * = working days − present − approved leave days (never below 0).
     * Leave days are working days only (Round 5 P1 #7 - same as
     * LeaveController::leaveDays(), so the report and the balance can
     * no longer disagree); a half-day leave counts 0.5.
     * missing_out_days = days with an In punch but no Out punch
     * (Round 5 P1 #8).
     */
    protected function compute(Request $request): array
    {
        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $departmentId = $request->input('department_id');
        // Payroll scope (Haroon, 2026-12-04 - view-payroll gate):
        // Admin/HR see everything (optional department filter);
        // a department manager is FORCED to their own department
        // (a requested ?department_id for another department is
        // ignored, never honoured); a plain employee sees ONLY their
        // own linked row; an unlinked login sees nothing. The scope
        // is forced here, in the query - not in the view - so the
        // on-screen table AND the CSV export can never disagree.
        // (The old Item 28 comment claimed the manager branches were
        // dead because view-reports was admin/HR only. view-payroll
        // now admits managers/employees, so the scope is live again.)
        $user = auth()->user();
        $isDepartmentManager = $user->isDepartmentManager();
        $isOwnOnly = ! $user->isAdmin() && ! $user->isHr() && ! $isDepartmentManager;
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $scopeEnd = $end->isFuture() ? Carbon::today() : $end;

        // Inactive (left) employees stay out of the payroll report
        // (Panel Round 2, P1 #4).
        $employeesQuery = Employee::with(['department', 'shift'])
            ->where('is_active', true);
        if ($isDepartmentManager) {
            $managedDeptId = $user->managedDepartmentId();
            if ($managedDeptId === null) {
                // Unlinked manager: no department, no rows - never all.
                $employeesQuery->whereRaw('1 = 0');
            } else {
                $employeesQuery->where('department_id', $managedDeptId);
            }
        } elseif ($isOwnOnly) {
            // Master Report 8 P1-18: actorEmployeeId() (linked id,
            // else the email-matched record), never the hydrated
            // $user->employee_id - an unlinked employee would
            // otherwise see no rows at all in their own payroll.
            $ownId = $this->actorEmployeeId();
            if ($ownId <= 0) {
                // Unlinked employee: no record, no rows.
                $employeesQuery->whereRaw('1 = 0');
            } else {
                $employeesQuery->where('id', $ownId);
            }
        } else {
            $employeesQuery->when($departmentId, fn ($q) => $q->where('department_id', $departmentId));
        }
        $employees = $employeesQuery->orderBy('name')->get();

        // P2-11: punches and approved leaves are now filtered by the
        // report's employee scope IN THE QUERY (department / manager
        // scope via the $employees list below) - the old code fetched
        // every punch and every approved leave for the month, then
        // filtered in memory at the employee-row stage, loading other
        // departments' data on every report (including a department
        // manager's, whose report is forced to their own department).
        $employeeCodes = $employees->pluck('employee_id')->all();
        $employeeIds = $employees->pluck('id')->all();
        // Night shift (HR Fix, Team A): fetch one extra day so the
        // last day's Out punch (tomorrow morning) can pair with its In.
        // Team 3 review 2026-12-15: sirf wohi columns jo neeche
        // istemal hote hain. Poori row (note, device_serial,
        // verification waghera) uthane se 2000 employees ki monthly
        // report mein 84,000 punch models bhaari ho jate thay -
        // query wahi hai, hydration halki hai, result waisa hi hai.
        $punches = AttendancePunch::select(['employee_id', 'punch_time', 'punch_type'])
            ->whereIn('employee_id', $employeeCodes)
            ->whereBetween('punch_time', [$start->copy()->startOfDay(), $end->copy()->addDay()->endOfDay()])
            ->orderBy('punch_time')
            ->get()
            ->groupBy('employee_id');

        // M-21 (2026-12-07): monthly compute mein bhi head_approved
        // on-leave hai - warna Head-approved chhutti wala din Absent
        // gina jata tha. Sirf report display hai.
        $leaves = Leave::whereIn('status', ['approved', 'head_approved'])
            ->whereIn('employee_id', $employeeIds)
            ->where('from_date', '<=', $end->toDateString())
            ->where('to_date', '>=', $start->toDateString())
            ->get()
            ->groupBy('employee_id');

        // Payroll OT (Haroon, 2026-12-04): only APPROVED overtime
        // counts. Approved minutes come from overtime_approvals
        // (Admin/HR approved); the raw after-shift minutes computed
        // below are the unapproved pool - approved minutes are
        // subtracted from it, never added on top.
        $approvedOt = OvertimeApproval::select(['employee_id', 'minutes'])
            ->where('status', 'approved')
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->groupBy('employee_id');

        // Standard Mon–Fri working days in the month, up to today if
        // current month - SIRF header ke liye (view mein standard
        // count). Har employee ka apna count loop ke andar
        // WorkSchedule se nikalta hai (neeche), kyunke shift ke off
        // days / rotating cycle har employee ke liye alag ho sakte
        // hain. HR Fix (Team A): holidays are not working days, so
        // they no longer inflate the absent count (absent =
        // workingDays − present − leaveDays).
        // Master Report 8 P2: holidays for the WHOLE month, queried
        // once - the working-days loop below only walks to $scopeEnd,
        // but workingDaysInRange() is called for leaves clipped to the
        // full month ($end), so the set must cover $end too, or a
        // holiday after today would be missed for a future-dated leave.
        $monthHolidays = Holiday::datesBetween($start->toDateString(), $end->toDateString());
        $workingDays = 0;
        for ($d = $start->copy(); $d->lte($scopeEnd); $d->addDay()) {
            if ($d->dayOfWeekIso <= 5 && ! $monthHolidays->contains($d->toDateString())) {
                $workingDays++;
            }
        }

        $rows = [];
        $workingDaysCache = [];
        foreach ($employees as $employee) {
            // Item 11: NO silent Shift::first() fallback - an employee
            // with no shift has no shift; late/OT are not judged.
            $shift = $employee->shift;
            // Har employee ke APNE schedule ke working days
            // (2026-12-05): shift ke off days / rotating cycle /
            // joining date - sab WorkSchedule se. Mon-Fri sirf
            // regular staff ka standard hai; Security/Maintenance
            // jaisi shifts ke din alag hote hain, is liye ye count
            // har row mein alag hota hai.
            // Team 3 review 2026-12-15: ek jaisay schedule walay
            // employees ka working-days hisaab ek hi dafa karo.
            // Pehle har employee ke liye poora mahina dobara ginna
            // parta tha (2000 employees x 30 din = 60,000
            // isWorkingDay calls, har call mein Carbon copy/parse).
            // Signature mein woh sab hai jis par hisaab depend
            // karta hai: shift, alternate shift, rotation anchor,
            // off-days override aur joining date. Signature alag
            // ho to hisaab alag - result kabhi nahi badalta.
            $scheduleKey = implode('|', [
                $employee->shift_id ?? '',
                $employee->alternate_shift_id ?? '',
                $employee->rotation_anchor_date?->toDateString() ?? '',
                json_encode($employee->off_days),
                $employee->joining_date?->toDateString() ?? '',
            ]);
            if (! isset($workingDaysCache[$scheduleKey])) {
                $count = 0;
                for ($d = $start->copy(); $d->lte($scopeEnd); $d->addDay()) {
                    if (WorkSchedule::isWorkingDay($employee, $d, $monthHolidays)) {
                        $count++;
                    }
                }
                $workingDaysCache[$scheduleKey] = $count;
            }
            $perEmployeeWorkingDays = $workingDaysCache[$scheduleKey];
            // Night shift (HR Fix, Team A): group by SHIFT date - a
            // pre-noon Out on a night shift belongs to the previous
            // day (see nightShiftDayKey()). Drop groups outside this
            // month, so the extra fetched day never counts as present.
            $empPunches = ($punches[$employee->employee_id] ?? collect())
                ->groupBy(fn ($p) => $this->nightShiftDayKey($p, $shift))
                ->filter(fn ($v, $k) => $k >= $start->toDateString() && $k <= $scopeEnd->toDateString());

            // Present = days with an 'in' punch. A day with only an
            // 'out' punch (in missing) is NOT present (Panel R2, P1 #4).
            // Item 30: a HALF-DAY leave day WITH punches counts as
            // present 0.5 + leave 0.5 (never present 1 + leave 0.5 =
            // 1.5 days) - $present is a float for exactly that reason.
            $halfLeaveDates = [];
            foreach ($leaves[$employee->id] ?? [] as $lv) {
                if (! $lv->half_day) {
                    continue;
                }
                $halfLeaveDates[Carbon::parse($lv->from_date)->toDateString()] = true;
            }
            $present = 0.0;
            foreach ($empPunches as $dayKey => $dayPunches) {
                if ($dayPunches->where('punch_type', 'in')->isEmpty()) {
                    continue;
                }
                $present += isset($halfLeaveDates[$dayKey]) ? 0.5 : 1.0;
            }
            // Round 5 P1 #8: days with an In punch but NO Out punch.
            // Such a day still counts as Present (it has an In), but HR
            // needs to see it separately - it is a missing check-out.
            $missingOut = $empPunches->filter(fn ($dayPunches) => $dayPunches->where('punch_type', 'in')->isNotEmpty() && $dayPunches->where('punch_type', 'out')->isEmpty())->count();
            $late = 0;
            $earlyOut = 0;
            $otMinutes = 0;
            // Payroll hours (Haroon, 2026-12-04): Total = sum of daily
            // Gross (last Out − first In, the full span on site);
            // Effective = sum of daily paired In→Out spans
            // (DayHours::calculate, shared rule). A day with a missing
            // Out has no Gross and adds 0 to Total, never a guess.
            $totalMinutes = 0;
            $effectiveMinutes = 0;

            foreach ($empPunches as $dayKey => $dayPunches) {
                $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
                $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
                $dayHours = \App\Services\DayHours::calculate($dayPunches);
                if ($dayHours['gross'] !== null) {
                    $totalMinutes += (int) round($dayHours['gross'] * 60);
                }
                $effectiveMinutes += (int) round($dayHours['effective'] * 60);
                // H-9: Late bhi shift-day ($dayKey) par anchor hota
                // hai, punch ki apni date par nahi - 00:30 wala In
                // pichli shaam 20:00 shift ke liye Late hai. Day
                // shift par $dayKey punch ki date hi hoti hai, to
                // hisaab waisa hi rehta hai.
                if ($shift && $firstIn && $shift->late_time
                    && WorkSchedule::isLate($firstIn->punch_time, $shift, Carbon::parse($dayKey))) {
                    $late++;
                }
                // Full-function audit 2026-12-05: early-out min_exit
                // shift-day ki timeline par (WorkSchedule::isEarlyOut)
                // - night shift par shaam wala Out warna 'OnTime'
                // dikhta tha.
                if ($shift && $lastOut && $shift->min_exit_time
                    && WorkSchedule::isEarlyOut($lastOut->punch_time, $shift, Carbon::parse($dayKey))) {
                    $earlyOut++;
                }
                if ($shift && $lastOut && $shift->end_time) {
                    // Full-function audit 2026-12-05: after-shift
                    // minutes shared rule se (WorkSchedule::
                    // afterShiftMinutes, shiftDayEnd anchor) - purana
                    // comment ghalat tha: Out ki apni date par end_time
                    // lagane se night shift par shaam 23:00 wala Out
                    // ~19 ghante ka farzi OT banata tha.
                    $otMinutes += WorkSchedule::afterShiftMinutes($lastOut->punch_time, Carbon::parse($dayKey), $shift);
                }
            }

            $leaveByType = ['casual' => 0, 'earned' => 0, 'sick' => 0];
            $leaveDays = 0;
            $halfDays = 0;
            foreach ($leaves[$employee->id] ?? [] as $leave) {
                // P1-A (Round 4): compare Carbon-to-Carbon - max()/min()
                // on a Carbon vs a string always returns the Carbon /
                // the string, so the old clip never clipped and a
                // mid-month leave was counted through month-end.
                $from = $leave->from_date->greaterThan($start) ? $leave->from_date->toDateString() : $start->toDateString();
                $to = $leave->to_date->lessThan($end) ? $leave->to_date->toDateString() : $end->toDateString();
                // Round 5 P1 #7: working days (Mon–Fri) only, clipped to
                // this month - the old diffInDays+1 counted weekends too.
                // Half-day leave counts 0.5 (single-day leave only).
                $days = $this->workingDaysInRange($employee, $from, $to, (bool) $leave->half_day, $monthHolidays);
                $leaveByType[$leave->type] = ($leaveByType[$leave->type] ?? 0) + $days;
                $leaveDays += $days;
                // Payroll: a half-day leave on a working day is one
                // half day (a weekend/holiday half-day counts 0).
                if ($leave->half_day && $days > 0) {
                    $halfDays++;
                }
            }

            // Payroll OT split (Haroon, 2026-12-04): approved minutes
            // are the Admin/HR-approved overtime_approvals rows;
            // unapproved = raw after-shift minutes minus approved
            // (never below 0, never double-counted). Only the
            // approved column counts toward payroll.
            $approvedOtMinutes = collect($approvedOt[$employee->id] ?? [])->sum('minutes');
            $approvedOtHours = round($approvedOtMinutes / 60, 1);
            $unapprovedOtHours = round(max(0, $otMinutes - $approvedOtMinutes) / 60, 1);

            $rows[] = [
                'employee_id' => $employee->employee_id,
                'name' => $employee->name,
                'department' => $employee->department?->name ?? '-',
                // Payroll-ready column (Role Test HR): is employee ke
                // APNE schedule ke working days (loop mein upar).
                'working_days' => $perEmployeeWorkingDays,
                'present_days' => $present,
                'half_days' => $halfDays,
                'late_days' => $late,
                'early_out_days' => $earlyOut,
                'missing_out_days' => $missingOut,
                // Item 22: absent_days is NEVER fractional. With the
                // half-day rule above, present + leave always sums to a
                // whole day on a punched half-leave day; any residual
                // 0.5 (a half-day leave day with no punch at all) is
                // rounded to the nearest whole day, never shown as x.5.
                'absent_days' => max(0, (int) round($perEmployeeWorkingDays - $present - $leaveDays)),
                'leave_casual' => $leaveByType['casual'],
                'leave_earned' => $leaveByType['earned'],
                'leave_sick' => $leaveByType['sick'],
                // 'ot_hours' (raw after-shift) is kept for backward
                // compatibility - the payroll columns are the split
                // pair below: approved counts, unapproved does not.
                'ot_hours' => round($otMinutes / 60, 1),
                'ot_hours_approved' => $approvedOtHours,
                'ot_hours_unapproved' => $unapprovedOtHours,
                'total_hours' => round($totalMinutes / 60, 1),
                'effective_hours' => round($effectiveMinutes / 60, 1),
            ];
        }

        return [
            'month' => $month,
            'department_id' => $departmentId,
            // P2-10: a future month is flagged, not silently shown as
            // a month label with partial (zero) working days - the
            // view shows a clear "future month - no data yet" state.
            // ($start is the 1st of the chosen month; any month after
            // the current one starts in the future.)
            'is_future_month' => $start->isFuture(),
            // Payroll scope (Haroon, 2026-12-04): true when the viewer
            // is a department manager (own department only) - the
            // view hides the "All departments" option for them.
            'is_department_manager' => $isDepartmentManager,
            // True when the viewer is a plain employee (own row only)
            // - the view says so plainly.
            'is_own_only' => $isOwnOnly,
            // A department manager is only ever offered their own
            // department in the filter - other departments are not
            // listed, because selecting one would be silently ignored.
            // Master Report 8 P2: a plain employee (own row only)
            // gets NO departments list at all - the view hides the
            // filter for them, but the full list must never be passed
            // down either (only Admin/HR/DM ever receive it).
            'departments' => $isOwnOnly ? collect()
                : ($isDepartmentManager && $user->managedDepartmentId() !== null
                    ? Department::where('id', $user->managedDepartmentId())->orderBy('name')->get()
                    : Department::orderBy('name')->get()),
            'working_days' => $workingDays,
            'rows' => $rows,
        ];
    }

    /**
     * Ek leave ke working days - har employee ke APNE schedule se
     * (WorkSchedule::workingDaysInRange, wahi rule jo
     * LeaveController::leaveDays() use karta hai, taake report aur
     * balance kabhi disagree na karein). Half-day leave us ke
     * single din par 0.5, sirf jab woh din working day ho.
     * Sirf compute() se call hota hai.
     */
    protected function workingDaysInRange(Employee $employee, string $from, string $to, bool $halfDay = false, $holidays = null): float
    {
        // Master Report 8 P2: compute() passes the month's holidays
        // once ($monthHolidays) instead of one datesBetween() query
        // per leave; $holidays null ho to WorkSchedule apni range
        // khud fetch karta hai.
        return WorkSchedule::workingDaysInRange($employee, $from, $to, $halfDay, $holidays);
    }

    // Item 25: dayHours() lived here AND in DashboardController
    // (verbatim copies that drifted). The single implementation is
    // now App\Services\DayHours::calculate() - see daily() above.

    /**
     * Who is acting, resolved the same way as
     * LeaveController::actorEmployeeId() (Master Report 7,
     * Technical P1-1): the linked users.employee_id first (fresh
     * DB read, not the hydrated model), else the employee record
     * whose email matches the login's email. A login with neither
     * a link nor a matching record gets 0 and owns nothing (fail
     * closed).
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (\Illuminate\Support\Facades\DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        // Full-function audit 2026-12-05: email fallback is
        // case-insensitive (LOWER(TRIM())) - isLeaveOwner() already
        // compares this way; a login whose email case differs from
        // the employee email resolved as owner in destroy() but as
        // nobody here (show/edit/approve/scope), a 403 for the owner.
        return $email
            ? (int) (Employee::whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->value('id') ?? 0)
            : 0;
    }

    /**
     * Night-shift day key (HR Fix, Team A) - same rule as
     * DashboardController::shiftDayKey(): a pre-noon 'out' punch on
     * a night shift belongs to the previous day's shift, so it pairs
     * with that day's 'in' instead of counting as a next-day
     * out-only day. Day shifts use the punch's own calendar date.
     */
    protected function nightShiftDayKey($punch, $shift): string
    {
        // Shared rule (WorkSchedule::shiftDayKey) - raat ki shift ka
        // subah 12 se pehle ka 'Out' pichle din ki shift ka hai.
        return WorkSchedule::shiftDayKey($punch, $shift);
    }
}
