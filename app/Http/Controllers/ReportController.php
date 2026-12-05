<?php
// Yeh file reports banati hai — monthly payroll report (days/hours, koi salary nahi), daily attendance detail aur payroll CSV export. Scope hamesha query mein force hoti hai (admin/HR sab, manager apni department, employee sirf apni row).

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\OvertimeApproval;
use App\Models\Shift;
use App\Support\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports ka controller — monthly payroll summary, daily attendance detail
 * aur payroll CSV export. Scope query mein force hoti hai, taa ke screen aur
 * CSV kabhi disagree na karein. Sirf APPROVED OT payroll mein gini jati hai.
 */
class ReportController extends Controller
{
    /**
     * Monthly (payroll) report dikhata hai — sirf Admin/HR (department
     * manager ko yahan 403 milta hai; woh apni department dashboard par
     * dekhta hai). CSV export alag action hai (exportCsv).
     */
    public function monthly(Request $request)
    {
        // Payroll Export (Haroon, 2026-12-04): monthly report hi payroll export
        // hai — view-payroll gate Admin/HR (sab), department managers (sirf
        // apni department) aur plain employees (sirf apni row) ko admit karta
        // hai. IT ko gate mana karta hai.
        Gate::authorize('view-payroll');

        // Department manager scoping: view-payroll IT ke ilawa har active login
        // ko admit karta hai, is liye department manager is HTML page par 200
        // ke saath pahunch jata tha — jab ke monthly report payroll report hai,
        // sirf Admin/HR ke liye (manager apni department apne dashboard par
        // dekhta hai, payroll report par nahi). 200 gate se aaya tha, compute()
        // ki scoping se nahi, is liye fix yahan monthly() mein 403 hai — shared
        // view-payroll gate mein NAHI aur compute() mein NAHI: payroll CSV export
        // (exportCsv) managers ke liye apni-department scope rakhta hai (wahan
        // 200 expected hai), aur plain employees yahan apni-row view rakhte hain.
        if (auth()->user()->isDepartmentManager()) {
            abort(403, 'The monthly (payroll) report is for Admin/HR only — a department manager sees their own department on their dashboard, not the payroll report.');
        }

        // Ghalat ?month= pehle compute() mein Carbon::createFromFormat() tak
        // pahunch kar 500 kar deta tha. Pehle validate karo — ghalat value ab
        // error ke saath wapas jati hai, kabhi 500 nahi.
        $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $data = $this->compute($request);

        return view('reports.monthly', $data);
    }

    /**
     * Daily attendance detail: aik date, har active employee ka NAAM — present /
     * late / on leave / absent — HR dashboard par sirf counts dikhte the.
     * Ghalat ?date= error ke saath redirect hota hai, kabhi 500 nahi
     * (monthly() wali validation rule).
     */
    public function daily(Request $request)
    {
        Gate::authorize('view-reports');

        $request->validate(['date' => 'nullable|date']);
        $date = Carbon::parse($request->input('date', Carbon::today()->toDateString()))->startOfDay();
        $dateStr = $date->toDateString();

        $employees = Employee::with(['department', 'shift'])
            ->where('is_active', true)->orderBy('name')->get();

        $punches = AttendancePunch::whereBetween('punch_time', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->orderBy('punch_time')->get()->groupBy('employee_id');
        // Night shift: kal subah ki pre-noon Out aaj ki shift ki hai.
        // Purani query dopehar se pehle ki HAR Out le aati thi (day-shift wali
        // bhi — neeche wala merge unhein sirf night-shift staff par lagata tha,
        // lekin query phir bhi sab fetch karti thi) aur whereDate() use karti
        // thi, jo punch_time index kabhi use nahi karta. Ab sirf night-shift,
        // index-use karne wali range ke saath.
        $nextDay = $date->copy()->addDay();
        $nextDayOuts = AttendancePunch::whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
            ->where('punch_type', 'out')
            ->whereHas('employee.shift', fn ($q) => $q->where('is_night_shift', true))
            ->get()->groupBy('employee_id');
        $leaves = Leave::where('status', 'approved')
            ->where('from_date', '<=', $dateStr)->where('to_date', '>=', $dateStr)
            ->get()->groupBy('employee_id');
        // Holiday.date DATE column hai — us par whereDate() date(date) = ? bana
        // deta hai, sirf overhead hai; plain equality bilkul exact hai.
        $isHoliday = Holiday::where('date', $dateStr)->exists();
        $isWeekend = $date->dayOfWeekIso >= 6;
        // Purana code har employee ke liye aik global "aaj 17:00" day-end use
        // karta tha — 08:00–16:00 shift wala 16:30 par "incomplete" gin liya
        // jata tha (us ki shift khatam ho chuki thi), aur night-shift wala
        // 17:00 par complete judge ho jata tha jab ke woh abhi duty par tha.
        // Day-end ab har employee ke liye alag hai: us ki apni shift ki
        // end_time; 17:00 sirf tab jab employee ki koi shift assign hi na ho.
        // (Guzri dates hamesha ended hain; aane wali dates kabhi nahi.)
        $dayEndedFor = function ($shift) use ($date) {
            if ($date->isPast()) {
                return true;
            }
            if (! $date->isToday()) {
                return false;
            }
            $endTime = $shift?->end_time;
            return $endTime
                ? Carbon::now()->gte(Carbon::parse($endTime))
                : Carbon::now()->hour >= 17;
        };

        $rows = [];
        $summary = ['present' => 0, 'late' => 0, 'on_leave' => 0, 'absent' => 0, 'weekend_holiday' => 0];
        foreach ($employees as $employee) {
            // Item 11: chhup kar Shift::first() fallback nahi — jis employee
            // ki koi shift nahi, us ki koi shift nahi hai; late/OT judge nahi hote.
            $shift = $employee->shift;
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
                $status = $dayEndedFor($shift) ? 'Absent' : 'Not yet';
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
            // Effective vs Gross hours — shared pairing rule
            // (App\Services\DayHours::calculate()): Gross = last Out − first In;
            // Effective = paired In→Out spans ka sum. Out missing ho to Gross null.
            $dayHours = \App\Services\DayHours::calculate($dayPunches);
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

    /**
     * Payroll CSV download karta hai — monthly() wala gate + wahi forced scope;
     * har export stream karne se PEHLE audit-log mein jata hai. Columns mein
     * sirf din/ghante hote hain, salary ya rate kabhi nahi.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        // Payroll Export (Haroon, 2026-12-04): monthly() wala gate + wahi forced
        // scope — CSV kabhi woh rows leak nahi karta jo viewer screen par nahi
        // dekh sakta.
        Gate::authorize('view-payroll');

        // monthly() wali month validation yahan bhi — ghalat ?month= export ko
        // bhi 500 na kare.
        $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'department_id' => 'nullable|integer|exists:departments,id',
        ]);

        $data = $this->compute($request);
        $month = $data['month'];

        // Har payroll export stream karne se PEHLE audit-log mein jata hai — kis
        // ne konsa month/scope export kiya, taa ke leak hui CSV trace ho sake.
        // Audit download shuru hone se pehle aata hai, baad mein kabhi nahi
        // (cancel hua download warna koi trace hi na chhorta).
        \App\Models\AuditLog::record('payroll.exported', null, null, [
            'month' => $month,
            'department_id' => $request->input('department_id'),
            'rows' => count($data['rows']),
            'is_own_only' => $data['is_own_only'],
            'is_department_manager' => $data['is_department_manager'],
        ]);

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            // Payroll columns (Haroon, 2026-12-04): sirf din/ghante — is export
            // mein kahin salary ya per-day rate nahi hai. OT (Approved) gini
            // jati hai; OT (Unapproved) transparency ke liye dikhai jati hai aur
            // kisi total mein count NAHI hoti.
            fputcsv($out, ['Employee ID', 'Name', 'Department', 'Working Days', 'Present Days', 'Half Days', 'Late Days', 'Early Out Days', 'Missing Out Days', 'Absent Days', 'Casual Leave', 'Earned Leave', 'Sick Leave', 'OT Hours (Approved)', 'OT Hours (Unapproved - Not Counted)', 'Total Hours (Gross)', 'Effective Hours']);
            foreach ($data['rows'] as $row) {
                // CSV injection defence (2026-12-05): name and
                // department are free text an admin enters — a value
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
     * Monthly per-employee summary — recorded punches, shifts aur approved
     * leaves se, sab chuney gaye mahine ki dates ke andar.
     * Assumptions (view mein dikhai jati hain): working days Mon–Fri hain;
     * OT = shift end_time ke baad ke hours; absent = working days − present −
     * approved leave days (kabhi 0 se neeche nahi). Leave ke din sirf working
     * days hote hain (LeaveController::leaveDays() wali ginti, taa ke report
     * aur balance kabhi disagree na karein); half-day leave 0.5 gini jati hai.
     * missing_out_days = woh din jin mein In punch hai lekin Out punch nahi.
     */
    protected function compute(Request $request): array
    {
        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $departmentId = $request->input('department_id');
        // Payroll scope (Haroon, 2026-12-04 — view-payroll gate): Admin/HR sab
        // dekhte hain (optional department filter); department manager zabardasti
        // apni hi department par hota hai (doosri department ke liye manga gaya
        // ?department_id ignore hota hai, kabhi honour nahi hota); plain employee
        // sirf apni linked row dekhta hai; unlinked login kuch nahi dekhta.
        // Scope yahan, query mein force hoti hai — view mein nahi — taa ke
        // on-screen table AUR CSV export kabhi disagree na karein.
        // (Purana comment kehta tha manager wali branches dead hain kyun ke
        // view-reports sirf admin/HR tha. view-payroll ab managers/employees
        // ko admit karta hai, is liye scope dobara live hai.)
        $user = auth()->user();
        $isDepartmentManager = $user->isDepartmentManager();
        $isOwnOnly = ! $user->isAdmin() && ! $user->isHr() && ! $isDepartmentManager;
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $scopeEnd = $end->isFuture() ? Carbon::today() : $end;

        // Inactive (ja chuke) employees payroll report se bahar rehte hain.
        $employeesQuery = Employee::with(['department', 'shift'])
            ->where('is_active', true);
        if ($isDepartmentManager) {
            $managedDeptId = $user->managedDepartmentId();
            if ($managedDeptId === null) {
                // Unlinked manager: koi department nahi, koi rows nahi — kabhi sab nahi.
                $employeesQuery->whereRaw('1 = 0');
            } else {
                $employeesQuery->where('department_id', $managedDeptId);
            }
        } elseif ($isOwnOnly) {
            // actorEmployeeId() (linked id, warna email se match hone wali
            // record), hydrated $user->employee_id kabhi nahi — warna unlinked
            // employee ko apni payroll mein koi row hi nazar na aati.
            $ownId = $this->actorEmployeeId();
            if ($ownId <= 0) {
                // Unlinked employee: koi record nahi, koi rows nahi.
                $employeesQuery->whereRaw('1 = 0');
            } else {
                $employeesQuery->where('id', $ownId);
            }
        } else {
            $employeesQuery->when($departmentId, fn ($q) => $q->where('department_id', $departmentId));
        }
        $employees = $employeesQuery->orderBy('name')->get();

        // Punches aur approved leaves ab report ki employee scope se QUERY mein
        // filter hote hain (department / manager scope neeche wali $employees
        // list se) — purana code mahine ke saare punches aur saari approved
        // leaves le aata tha, phir employee-row stage par memory mein filter
        // karta tha, har report par doosri departments ka data load kar ke
        // (department manager ki bhi, jis ki report zabardasti apni department
        // ki hoti hai).
        $employeeCodes = $employees->pluck('employee_id')->all();
        $employeeIds = $employees->pluck('id')->all();
        // Night shift: aik extra din fetch karo taa ke aakhri din ki Out punch
        // (kal subah) apni In se pair ho sake.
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

        // Payroll OT (Haroon, 2026-12-04): sirf APPROVED overtime gini jati hai.
        // Approved minutes overtime_approvals se aate hain (Admin/HR approved);
        // neeche compute hone wale raw after-shift minutes unapproved pool hain —
        // approved minutes un mein se MINUS hote hain, oopar add kabhi nahi hote.
        $approvedOt = OvertimeApproval::where('status', 'approved')
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->groupBy('employee_id');

        // Mahine ke working days (Mon–Fri), current month ho to aaj tak. Holidays
        // working days nahi hain, is liye woh absent count ko inflate nahi karte
        // (absent = workingDays − present − leaveDays).
        // Poore mahine ki holidays aik dafa query hoti hain — neeche wala
        // working-days loop sirf $scopeEnd tak chalta hai, lekin
        // workingDaysInRange() poore mahine ($end) tak clip ki gayi leaves ke liye
        // bhi call hoti hai, is liye set $end tak cover kare warna aaj ke baad
        // wali holiday future-dated leave ke liye miss ho jati.
        $monthHolidays = Holiday::datesBetween($start->toDateString(), $end->toDateString());
        $workingDays = 0;
        for ($d = $start->copy(); $d->lte($scopeEnd); $d->addDay()) {
            if ($d->dayOfWeekIso <= 5 && ! $monthHolidays->contains($d->toDateString())) {
                $workingDays++;
            }
        }

        $rows = [];
        foreach ($employees as $employee) {
            // Item 11: chhup kar Shift::first() fallback nahi — jis employee ki
            // koi shift nahi, us ki koi shift nahi hai; late/OT judge nahi hote.
            $shift = $employee->shift;
            // Night shift: SHIFT date se group karo — night shift par pre-noon Out
            // pichle din ki hoti hai (dekhein nightShiftDayKey()). Is mahine se
            // bahar wale groups drop karo, taa ke extra fetch kiya gaya din kabhi
            // present na gina jaye.
            $empPunches = ($punches[$employee->employee_id] ?? collect())
                ->groupBy(fn ($p) => $this->nightShiftDayKey($p, $shift))
                ->filter(fn ($v, $k) => $k >= $start->toDateString() && $k <= $scopeEnd->toDateString());

            // Present = woh din jin mein 'in' punch hai. Sirf 'out' punch wala din
            // (in missing) present NAHI hai.
            // Half-day leave wala din JIS MEIN punches hon, woh present 0.5 +
            // leave 0.5 gina jata hai (kabhi present 1 + leave 0.5 = 1.5 din
            // nahi) — $present isi liye float hai.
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
            // Woh din jin mein In punch hai lekin Out punch NAHI hai. Aisa din
            // phir bhi Present gina jata hai (In to hai), lekin HR ko use alag
            // dekhna chahiye — yeh missing check-out hai.
            $missingOut = $empPunches->filter(fn ($dayPunches) => $dayPunches->where('punch_type', 'in')->isNotEmpty() && $dayPunches->where('punch_type', 'out')->isEmpty())->count();
            $late = 0;
            $earlyOut = 0;
            $otMinutes = 0;
            // Payroll hours (Haroon, 2026-12-04): Total = daily Gross ka sum
            // (last Out − first In, site par guzra poora span); Effective = daily
            // paired In→Out spans ka sum (DayHours::calculate, shared rule).
            // Missing Out wale din ka koi Gross nahi hota aur woh Total mein 0
            // jodta hai, kabhi andaza nahi.
            $totalMinutes = 0;
            $effectiveMinutes = 0;

            foreach ($empPunches as $dayPunches) {
                $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
                $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
                $dayHours = \App\Services\DayHours::calculate($dayPunches);
                if ($dayHours['gross'] !== null) {
                    $totalMinutes += (int) round($dayHours['gross'] * 60);
                }
                $effectiveMinutes += (int) round($dayHours['effective'] * 60);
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
                    // Night shift: end_time Out punch ki apni (agle din ki) date
                    // par subah ka waqt hai, is liye Out date par anchor karna —
                    // jaise yahan hai — pehle se theek hai.
                    $endAt = Carbon::parse($lastOut->punch_time)->copy()->setTimeFromTimeString($shift->end_time);
                    $outAt = Carbon::parse($lastOut->punch_time);
                    if ($outAt->gt($endAt)) {
                        $otMinutes += $endAt->diffInMinutes($outAt);
                    }
                }
            }

            $leaveByType = ['casual' => 0, 'earned' => 0, 'sick' => 0];
            $leaveDays = 0;
            $halfDays = 0;
            foreach ($leaves[$employee->id] ?? [] as $leave) {
                // Carbon-to-Carbon compare karo — Carbon vs string par max()/min()
                // hamesha Carbon / string hi deta hai, is liye purana clip kabhi
                // clip nahi karta tha aur mid-month leave month-end tak gini jati thi.
                $from = $leave->from_date->greaterThan($start) ? $leave->from_date->toDateString() : $start->toDateString();
                $to = $leave->to_date->lessThan($end) ? $leave->to_date->toDateString() : $end->toDateString();
                // Working days (Mon–Fri) hi, is mahine tak clip kar ke — purana
                // diffInDays+1 weekends bhi gin leta tha. Half-day leave 0.5 gini
                // jati hai (sirf single-day leave par).
                $days = $this->workingDaysInRange($from, $to, (bool) $leave->half_day, $monthHolidays);
                $leaveByType[$leave->type] = ($leaveByType[$leave->type] ?? 0) + $days;
                $leaveDays += $days;
                // Payroll: working day par half-day leave aik half day hai
                // (weekend/holiday wali half-day 0 gini jati hai).
                if ($leave->half_day && $days > 0) {
                    $halfDays++;
                }
            }

            // Payroll OT split (Haroon, 2026-12-04): approved minutes woh hain jo
            // Admin/HR ne overtime_approvals mein approve kiye; unapproved = raw
            // after-shift minutes minus approved (kabhi 0 se neeche nahi, kabhi
            // double-count nahi). Payroll ki taraf sirf approved column gina jata hai.
            $approvedOtMinutes = collect($approvedOt[$employee->id] ?? [])->sum('minutes');
            $approvedOtHours = round($approvedOtMinutes / 60, 1);
            $unapprovedOtHours = round(max(0, $otMinutes - $approvedOtMinutes) / 60, 1);

            $rows[] = [
                'employee_id' => $employee->employee_id,
                'name' => $employee->name,
                'department' => $employee->department?->name ?? '—',
                // Payroll-ready column: mahine ke working days.
                'working_days' => $workingDays,
                'present_days' => $present,
                'half_days' => $halfDays,
                'late_days' => $late,
                'early_out_days' => $earlyOut,
                'missing_out_days' => $missingOut,
                // absent_days kabhi fractional NAHI hota. Oopar wali half-day rule
                // se punched half-leave din par present + leave hamesha poora din
                // banta hai; koi bachi hui 0.5 (bina punch wala half-day leave din)
                // nearest whole day par round hoti hai, kabhi x.5 nahi dikhai jati.
                'absent_days' => max(0, (int) round($workingDays - $present - $leaveDays)),
                'leave_casual' => $leaveByType['casual'],
                'leave_earned' => $leaveByType['earned'],
                'leave_sick' => $leaveByType['sick'],
                // 'ot_hours' (raw after-shift) backward compatibility ke liye rakha
                // hai — payroll columns neeche wala split pair hain: approved gini
                // jati hai, unapproved nahi.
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
            // Future month flag hota hai, chhup kar month label ke saath partial
            // (zero) working days nahi dikhaye jate — view saaf "future month —
            // no data yet" state dikhata hai. ($start chuney gaye mahine ki 1st
            // hai; current month ke baad wala koi bhi month future mein shuru
            // hota hai.)
            'is_future_month' => $start->isFuture(),
            // Payroll scope (Haroon, 2026-12-04): true jab viewer department
            // manager ho (sirf apni department) — view un ke liye "All
            // departments" option chhupa deta hai.
            'is_department_manager' => $isDepartmentManager,
            // True jab viewer plain employee ho (sirf apni row) — view yeh
            // saaf kehta hai.
            'is_own_only' => $isOwnOnly,
            // Department manager ko filter mein sirf apni department offer hoti
            // hai — doosri departments list hi nahi hoti, kyun ke unhein chunna
            // chhup kar ignore ho jata. Plain employee (sirf apni row) ko koi
            // departments list hi nahi milti — view filter chhupa deta hai, lekin
            // poori list neeche pass bhi kabhi nahi honi chahiye (sirf
            // Admin/HR/DM ko milti hai).
            'departments' => $isOwnOnly ? collect()
                : ($isDepartmentManager && $user->managedDepartmentId() !== null
                    ? Department::where('id', $user->managedDepartmentId())->orderBy('name')->get()
                    : Department::orderBy('name')->get()),
            'working_days' => $workingDays,
            'rows' => $rows,
        ];
    }

    /**
     * Do dates ke beech working days (Mon–Fri), inclusive — wahi ginti jo
     * LeaveController::leaveDays() use karta hai. Half-day leave 0.5 gini
     * jati hai jab us ka aik din working day ho. Holidays exclude hote hain,
     * weekends ki tarah.
     */
    protected function workingDaysInRange(string $from, string $to, bool $halfDay = false, $holidays = null): float
    {
        // compute() mahine ki holidays aik dafa pass karta hai ($monthHolidays),
        // har leave par aik datesBetween() query ke bajaye. Standalone call
        // phir bhi apni range khud fetch karti hai.
        $holidays ??= Holiday::datesBetween($from, $to);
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

    // dayHours() yahan AUR DashboardController mein bhi tha (verbatim copies jo
    // drift kar gayi thin). Aik hi implementation ab
    // App\Services\DayHours::calculate() hai — dekhein daily() oopar.

    /**
     * Kaun act kar raha hai — bilkul waisa hi resolve hota hai jaisa
     * LeaveController::actorEmployeeId() mein hai: pehle linked
     * users.employee_id (taaza DB read, hydrated model nahi), warna woh
     * employee record jis ki email login ki email se match kare. Jis login ka
     * na link ho na matching record, use 0 milta hai aur woh kuch own nahi
     * karta (fail closed).
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (\Illuminate\Support\Facades\DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        return $email
            ? (int) (Employee::where('email', $email)->value('id') ?? 0)
            : 0;
    }

    /**
     * Night-shift day key — wahi rule jo DashboardController::shiftDayKey()
     * mein hai: night shift par pre-noon 'out' punch pichle din ki shift ki
     * hoti hai, is liye woh us din ki 'in' se pair hoti hai, agle din ke
     * out-only din ke tor par count hone ke bajaye. Day shifts punch ki apni
     * calendar date use karti hain.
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
