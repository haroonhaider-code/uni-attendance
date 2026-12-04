<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * DashboardController — v5 PROFESSIONAL (Senior team, 2026-12-03).
 *
 * One route (/dashboard), four dashboards — the controller dispatches by
 * the login's effective role, and each role's query set contains ONLY
 * what that role's job needs (Panel Round 2: RBAC; Senior role split).
 *
 *   admin / super_admin -> dashboard.blade.php      (everything)
 *   hr                   -> dashboard-hr.blade.php  (attendance, leaves,
 *                                                    reports/payroll view)
 *   department_manager   -> dashboard-department-manager.blade.php
 *                          (its OWN view, headed "Department Manager" —
 *                          never the HR dashboard; every query scoped
 *                          to the manager's OWN department only)
 *   it                   -> dashboard-it.blade.php  (devices, backup,
 *                                                    system health)
 *   employee             -> dashboard-employee.blade.php (own record only)
 *
 * Every number on every dashboard comes from a date-scoped query here.
 * The views do NO counting of their own and invent NO numbers. In
 * particular the admin view uses $todayStats (this controller) — the v4
 * view ignored it and re-derived "today" from the latest 10 punches of
 * any date, with a stale note claiming today totals still needed a
 * date filter. That is fixed here: the stale note is gone and the
 * donut/KPIs read $todayStats.
 *
 * Static work only — no code was run; Haroon verifies on his laptop
 * (git pull, migrate, npm run build, php artisan serve).
 */
class DashboardController extends Controller
{
    public function index()
    {
        $today = Carbon::today();
        $user = auth()->user();
        $role = $user?->effectiveRole() ?? 'employee';

        return match ($role) {
            'admin', 'super_admin' => $this->adminDashboard($user, $today),
            'hr' => $this->hrDashboard($user, $today),
            // Department Manager (2026-12-03): its OWN dispatch arm —
            // must NOT fall through to the admin dashboard or the
            // plain employee dashboard.
            'department_manager' => $this->departmentManagerDashboard($user, $today),
            'it' => $this->itDashboard($user, $today),
            default => $this->employeeDashboard($user, $today),
        };
    }

    // -----------------------------------------------------------------
    // ADMIN — everything (BioTime pattern: attendance summary, device
    // status, approved/rejected/pending requests, real-time punches —
    // plus Zoho's daily-status pie and early/late report).
    // -----------------------------------------------------------------
    protected function adminDashboard($user, Carbon $today)
    {
        // P2-12: $shift is only the FALLBACK for late/early math when
        // an employee has no shift of their own (todayStats /
        // mySummary) — it must never be presented as "the" campus
        // shift. The view gets ALL shifts as $shifts and lists them;
        // the header and the shift card no longer show Shift::first()
        // as if it were the one campus shift.
        $shift = Shift::first();
        $shifts = Shift::orderBy('name')->get();
        // P1 Perf: with('shift') — todayStats() reads each employee's
        // shift; without this it lazy-loads one query per employee (N+1).
        $activeEmployees = Employee::with('shift')->where('is_active', true)->get();

        $todayPunches = AttendancePunch::with('employee')
            ->whereDate('punch_time', $today)
            ->orderBy('punch_time')
            ->get();

        $todayStats = $this->todayStats($this->todayStatsPunches($todayPunches, $today), $activeEmployees, $today, $shift);

        // Who is in now: last punch today per employee is 'in'.
        $inNow = $todayPunches->groupBy('employee_id')
            ->map(fn ($dayPunches) => $dayPunches->sortBy('punch_time')->last())
            ->filter(fn ($last) => $last->punch_type === 'in')
            ->sortBy(fn ($p) => $p->punch_time)
            ->values();

        // Active employees with no punch today and not on approved leave.
        // P1 Perf: the old code ran one Leave::exists() query PER
        // employee (N+1). Approved-leave employee ids covering today
        // are now fetched ONCE and checked in memory.
        $onLeaveEmployeeIds = Leave::where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->pluck('employee_id')
            ->all();
        $noPunchToday = $activeEmployees->filter(function ($e) use ($todayPunches, $onLeaveEmployeeIds) {
            if ($todayPunches->contains('employee_id', $e->employee_id)) {
                return false;
            }

            return ! in_array($e->id, $onLeaveEmployeeIds, false);
        })->values();

        $pendingLeaves = Leave::with('employee')
            ->where('status', 'pending')
            ->latest()
            ->take(10)
            ->get();

        $onLeaveToday = Leave::with('employee')
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->orderBy('from_date')
            ->get();

        // Last 7 days, date-scoped (BambooHR trend pattern). One row per
        // day: in / out / total. Days with no punches are included as 0.
        $weekByDate = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i)->toDateString();
            $weekByDate[$d] = ['in' => 0, 'out' => 0, 'total' => 0];
        }
        foreach (AttendancePunch::whereDate('punch_time', '>=', $today->copy()->subDays(6))
            ->orderBy('punch_time')->get() as $p) {
            $d = Carbon::parse($p->punch_time)->toDateString();
            if (! isset($weekByDate[$d])) {
                continue;
            }
            $weekByDate[$d]['total']++;
            if ($p->punch_type === 'in') {
                $weekByDate[$d]['in']++;
            } elseif ($p->punch_type === 'out') {
                $weekByDate[$d]['out']++;
            }
        }

        // First in / last out TODAY per employee, with names (HikCentral
        // "First & Last Access" pattern).
        $firstLast = $todayPunches->groupBy('employee_id')->map(function ($dayPunches) {
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();

            return [
                'employee' => $firstIn?->employee ?? $lastOut?->employee,
                'first_in' => $firstIn?->punch_time,
                'last_out' => $lastOut?->punch_time,
            ];
        })->sortBy(fn ($row) => $row['employee']?->name ?? '')->values();

        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today, $shift) : null;

        return view('dashboard', [
            'today' => $today,
            'shift' => $shift,
            // P2-12: every shift on campus, for the "Shifts on campus" card.
            'shifts' => $shifts,
            'todayStats' => $todayStats,
            'inNow' => $inNow,
            'noPunchToday' => $noPunchToday,
            'pendingLeaves' => $pendingLeaves,
            'pendingLeaveCount' => Leave::where('status', 'pending')->count(),
            'onLeaveToday' => $onLeaveToday,
            'weekByDate' => $weekByDate,
            'firstLast' => $firstLast,
            // P2-13: "Employees by department" counts ACTIVE staff only,
            // like the KPI strip next to it — the old code counted ALL
            // employees (including inactive), so the two totals on the
            // same page disagreed.
            'byDept' => Employee::with('department')->where('is_active', true)->get()
                ->groupBy(fn ($e) => $e->department?->name ?? 'No department')
                ->map(fn ($g) => $g->count())->sortDesc(),
            'employeeCount' => $activeEmployees->count(),
            'activeEmployeeCount' => $activeEmployees->count(),
            'deviceCount' => Device::count(),
            'activeDeviceCount' => Device::where('is_active', true)->count(),
            'employees' => Employee::with(['department', 'shift'])->latest()->take(10)->get(),
            'leaves' => Leave::with('employee')->latest()->take(10)->get(),
            'punches' => AttendancePunch::with('employee')->latest('punch_time')->take(10)->get(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'month' => $today->format('Y-m'),
            // Round 4 (Market: exceptions queue — Admin + HR only,
            // never department managers, who use their own dashboard).
            'exceptions' => $this->exceptionsFor($activeEmployees, $todayPunches, $today, $shift),
            // Round 3 (Team 3 P2): the admin dashboard never warned an
            // unlinked admin (every other dashboard does) — the admin's
            // own attendance simply never appeared, with no explanation.
            'noLinkedEmployee' => ! $myEmployee,
            // Round 3 (Market: data-freshness stamp): when this page was
            // rendered and the newest punch on file — shown under the
            // hero on every dashboard, from data already loaded here.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => AttendancePunch::orderByDesc('punch_time')->first()?->punch_time,
        ]);
    }

    // -----------------------------------------------------------------
    // HR — attendance, leaves, reports/payroll view (Zoho + Keka
    // pattern: approvals first, then who is off, then balances).
    // No devices, no departments/shifts management, no audit log,
    // no employee create/edit/delete.
    // -----------------------------------------------------------------
    protected function hrDashboard($user, Carbon $today)
    {
        $shift = Shift::first();
        // P1 Perf: with('shift') — same N+1 as the admin dashboard.
        $activeEmployees = Employee::with('shift')->where('is_active', true)->get();

        $todayPunches = AttendancePunch::with('employee')
            ->whereDate('punch_time', $today)
            ->orderBy('punch_time')
            ->get();

        $pendingLeaves = Leave::with('employee')
            ->where('status', 'pending')
            ->latest()
            ->take(10)
            ->get();

        $onLeaveToday = Leave::with('employee')
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->orderBy('from_date')
            ->get();

        // Balances running low (any type under 3 days left) — HR action
        // list, not a full payroll dump.
        $lowBalances = [];
        foreach (LeaveBalance::with('employee')->where('year', $today->year)->get()->groupBy('employee_id') as $empId => $rows) {
            foreach ($rows as $b) {
                if ($b->remaining() < 3 && $b->entitled > 0) {
                    $lowBalances[] = [
                        'employee' => $b->employee,
                        'type' => $b->type,
                        'remaining' => $b->remaining(),
                        'entitled' => $b->entitled,
                    ];
                }
            }
        }

        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today, $shift) : null;

        return view('dashboard-hr', [
            'today' => $today,
            'shift' => $shift,
            'todayStats' => $this->todayStats($this->todayStatsPunches($todayPunches, $today), $activeEmployees, $today, $shift),
            'pendingLeaves' => $pendingLeaves,
            'pendingLeaveCount' => Leave::where('status', 'pending')->count(),
            'onLeaveToday' => $onLeaveToday,
            'lowBalances' => collect($lowBalances)->take(10),
            'noLinkedEmployee' => ! $myEmployee,
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            'month' => $today->format('Y-m'),
            // Round 4 (Market: exceptions queue — same builder as admin;
            // department managers never reach this view).
            'exceptions' => $this->exceptionsFor($activeEmployees, $todayPunches, $today, $shift),
            // Round 3 (Market: data-freshness stamp) — see adminDashboard.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => $todayPunches->sortBy('punch_time')->last()?->punch_time,
        ]);
    }

    // -----------------------------------------------------------------
    // DEPARTMENT MANAGER — the HR dashboard VIEW, but every number
    // scoped to the manager's OWN department only: today stats,
    // pending leaves, who is on leave, low balances. No other
    // department's employees, punches or leaves appear anywhere —
    // including the todayStats() on-leave count and the night-shift
    // tomorrow-Out merge (both filtered to department codes/ids).
    // An unlinked manager (no department) sees an empty department.
    // -----------------------------------------------------------------
    protected function departmentManagerDashboard($user, Carbon $today)
    {
        $shift = Shift::first();
        $managedDepartmentId = $user->managedDepartmentId();
        $activeEmployees = Employee::with('shift')->where('is_active', true)
            ->when($managedDepartmentId !== null, fn ($q) => $q->where('department_id', $managedDepartmentId))
            ->when($managedDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->get();
        $deptEmployeeIds = $activeEmployees->pluck('id')->all();
        $deptEmployeeCodes = $activeEmployees->pluck('employee_id')->all();

        $todayPunches = AttendancePunch::with('employee')
            ->whereDate('punch_time', $today)
            ->whereIn('employee_id', $deptEmployeeCodes)
            ->orderBy('punch_time')
            ->get();

        $pendingLeaves = Leave::with('employee')
            ->where('status', 'pending')
            ->whereIn('employee_id', $deptEmployeeIds)
            ->latest()
            ->take(10)
            ->get();

        $onLeaveToday = Leave::with('employee')
            ->where('status', 'approved')
            ->whereIn('employee_id', $deptEmployeeIds)
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->orderBy('from_date')
            ->get();

        // Balances running low (any type under 3 days left) — own
        // department only.
        $lowBalances = [];
        foreach (LeaveBalance::with('employee')->where('year', $today->year)->whereIn('employee_id', $deptEmployeeIds)->get()->groupBy('employee_id') as $empId => $rows) {
            foreach ($rows as $b) {
                if ($b->remaining() < 3 && $b->entitled > 0) {
                    $lowBalances[] = [
                        'employee' => $b->employee,
                        'type' => $b->type,
                        'remaining' => $b->remaining(),
                        'entitled' => $b->entitled,
                    ];
                }
            }
        }

        // Night-shift pairing, filtered back to this department:
        // todayStatsPunches() merges tomorrow's pre-noon Out punches
        // for ALL night-shift employees, so other departments' outs
        // must be dropped before counting (todayStats() counts
        // present from this collection).
        $statsPunches = $this->todayStatsPunches($todayPunches, $today)
            ->filter(fn ($p) => in_array($p->employee_id, $deptEmployeeCodes, true));

        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today, $shift) : null;

        return view('dashboard-department-manager', [
            'today' => $today,
            'shift' => $shift,
            'todayStats' => $this->todayStats($statsPunches, $activeEmployees, $today, $shift, $deptEmployeeIds),
            'pendingLeaves' => $pendingLeaves,
            'pendingLeaveCount' => Leave::where('status', 'pending')->whereIn('employee_id', $deptEmployeeIds)->count(),
            'onLeaveToday' => $onLeaveToday,
            'lowBalances' => collect($lowBalances)->take(10),
            'noLinkedEmployee' => ! $myEmployee,
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            'month' => $today->format('Y-m'),
            'managedDepartment' => $managedDepartmentId ? Department::find($managedDepartmentId) : null,
            'isDepartmentManager' => true,
            // Round 3 (Market: data-freshness stamp) — see adminDashboard.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => $todayPunches->sortBy('punch_time')->last()?->punch_time,
        ]);
    }

    // -----------------------------------------------------------------
    // IT — devices, backup, system health only (BioTime "device status"
    // pattern). No employee names beyond device records, no leaves,
    // no reports/payroll, no attendance of other staff. The IT person
    // still sees their OWN today record (My Today strip).
    // -----------------------------------------------------------------
    protected function itDashboard($user, Carbon $today)
    {
        $backupFiles = collect(Storage::disk('local')->files('backups'))
            ->filter(fn ($f) => str_starts_with(basename($f), 'backup-'))
            ->sortDesc()
            ->values();
        $lastBackup = $backupFiles->first();

        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today) : null;

        return view('dashboard-it', [
            'today' => $today,
            'devices' => Device::orderBy('name')->get(),
            'deviceCount' => Device::count(),
            'activeDeviceCount' => Device::where('is_active', true)->count(),
            'inactiveDeviceCount' => Device::where('is_active', false)->count(),
            'devicesByConnection' => Device::get()->groupBy('connection_type')->map->count()->sortDesc(),
            'lastBackup' => $lastBackup ? [
                'name' => basename($lastBackup),
                'size_kb' => round(Storage::disk('local')->size($lastBackup) / 1024, 1),
                'at' => Carbon::createFromTimestamp(Storage::disk('local')->lastModified($lastBackup)),
            ] : null,
            'backupCount' => $backupFiles->count(),
            'backupFiles' => $backupFiles->take(5)->map(fn ($f) => [
                'name' => basename($f),
                'size_kb' => round(Storage::disk('local')->size($f) / 1024, 1),
                'at' => Carbon::createFromTimestamp(Storage::disk('local')->lastModified($f)),
            ]),
            'dbDriver' => config('database.default'),
            'dbName' => config('database.connections.'.config('database.default').'.database'),
            'appTimezone' => config('app.timezone'),
            'phpVersion' => PHP_VERSION,
            'noLinkedEmployee' => ! $myEmployee,
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            // Round 3 (Market: data-freshness stamp) — see adminDashboard.
            // IT loads no punches of its own, so the newest punch on file
            // is read here (one indexed query, existing data only).
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => AttendancePunch::orderByDesc('punch_time')->first()?->punch_time,
        ]);
    }

    // -----------------------------------------------------------------
    // EMPLOYEE — own record only (greytHR ESS pattern). No admin
    // query runs at all here.
    // -----------------------------------------------------------------
    protected function employeeDashboard($user, Carbon $today)
    {
        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today) : null;
        $myPunches = $myEmployee
            ? AttendancePunch::where('employee_id', $myEmployee->employee_id)->latest('punch_time')->take(10)->get()
            : collect();

        return view('dashboard-employee', [
            'today' => $today,
            'myEmployee' => $myEmployee,
            'noLinkedEmployee' => ! $myEmployee,
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            'myLeaves' => $myEmployee
                ? Leave::with('decidedBy')->where('employee_id', $myEmployee->id)->latest()->take(10)->get()
                : collect(),
            'myPunches' => $myPunches,
            // Round 3 (Market: data-freshness stamp) — see adminDashboard.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => $myPunches->first()?->punch_time,
        ]);
    }

    /**
     * One employee's own summary — the ONLY source for My Today /
     * My Month. Queries only that employee's own punches and leaves.
     * FIX (Senior, Panel Round 2 P3): a day with only an "out" punch
     * and no "in" punch is NOT a present day — present days need an
     * 'in' punch. My Today also reports early_out (last out before
     * the shift's min exit) and missing_out (in, no out yet).
     */
    protected function mySummary(Employee $myEmployee, Carbon $today, $defaultShift = null): array
    {
        $defaultShift = $defaultShift ?? Shift::first();
        $shift = $myEmployee->shift ?? $defaultShift;

        // Night shift (HR Fix, Team A): today's shift may end with an
        // Out punch tomorrow morning — include tomorrow's pre-noon Out
        // punches so My Today shows the last out instead of missing_out.
        $mine = AttendancePunch::where('employee_id', $myEmployee->employee_id)
            ->where(function ($q) use ($today, $shift) {
                $q->whereDate('punch_time', $today);
                if ($shift?->is_night_shift) {
                    $q->orWhere(function ($q2) use ($today) {
                        $q2->whereDate('punch_time', $today->copy()->addDay())
                            ->where('punch_type', 'out')
                            ->whereTime('punch_time', '<', '12:00');
                    });
                }
            })
            ->orderBy('punch_time')
            ->get();
        $firstIn = $mine->where('punch_type', 'in')->sortBy('punch_time')->first();
        $lastOut = $mine->where('punch_type', 'out')->sortByDesc('punch_time')->first();
        $onLeaveToday = Leave::where('employee_id', $myEmployee->id)
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->exists();
        // Employee fix (2026-12-03): never call a weekend, or a working
        // day before the shift has ended, "Absent". A weekend with no
        // punch is "Weekend"; a working day with no punch is "Not yet"
        // until the shift end time has passed, and only then "Absent".
        // A weekend punch still counts as Present/Late — the employee
        // did work that day. No shift/end_time on file falls back to
        // "Not yet" rather than wrongly branding the day Absent.
        if ($onLeaveToday) {
            $status = 'On leave';
        } elseif ($mine->isEmpty()) {
            if ($today->dayOfWeekIso >= 6) {
                $status = 'Weekend';
            } elseif ($shift && $shift->end_time && Carbon::now()->gte($today->copy()->setTimeFromTimeString($shift->end_time))) {
                $status = 'Absent';
            } else {
                $status = 'Not yet';
            }
        } elseif (! $firstIn) {
            // P1 Backend: a day with only an 'out' punch (no 'in') is
            // NOT present — Present requires a first 'in' punch.
            $status = 'Absent';
        } elseif ($this->isLate($firstIn?->punch_time, $shift)) {
            $status = 'Late';
        } else {
            $status = 'Present';
        }

        // Round 4 (Market: Effective vs Gross hours) — from today's
        // punches only; gross is null when the Out is missing.
        $todayHours = $this->dayHours($mine);

        $myToday = [
            'employee' => $myEmployee,
            'shift' => $shift,
            'first_in' => $firstIn?->punch_time,
            'last_out' => $lastOut?->punch_time,
            'status' => $status,
            'early_out' => $this->isEarlyOut($lastOut?->punch_time, $shift),
            'missing_out' => $firstIn && ! $lastOut,
            'gross_hours' => $todayHours['gross'],
            'effective_hours' => $todayHours['effective'],
        ];

        $monthStart = $today->copy()->startOfMonth();
        // Night shift (HR Fix, Team A): fetch one extra day so the
        // last day's Out punch (tomorrow morning) is available to pair
        // with its In punch.
        $monthEnd = $shift?->is_night_shift ? $today->copy()->addDay() : $today;
        $monthPunches = AttendancePunch::where('employee_id', $myEmployee->employee_id)
            ->whereDate('punch_time', '>=', $monthStart)
            ->whereDate('punch_time', '<=', $monthEnd)
            ->orderBy('punch_time')
            ->get();
        $lateDays = 0;
        $presentDays = 0;
        // Per-day first-in / last-out, for the absent / early-out /
        // missing-out counts below. Grouped by SHIFT date, not calendar
        // date: a night-shift Out before noon belongs to the previous
        // day's shift (see shiftDayKey()), so $byDay keys are shift
        // dates and the absent loop below pairs correctly. Future shift
        // dates (tomorrow's In) are skipped.
        $byDay = [];
        // Round 4: keep the full per-day punch lists too — the month
        // table's Gross/Effective hours pair In->Out punches per day.
        $punchesByDay = $monthPunches->groupBy(fn ($p) => $this->shiftDayKey($p, $shift));
        foreach ($punchesByDay as $dayKey => $dayPunches) {
            if ($dayKey > $today->toDateString()) {
                continue;
            }
            $dayFirstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $dayLastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            $byDay[$dayKey] = ['first_in' => $dayFirstIn?->punch_time, 'last_out' => $dayLastOut?->punch_time];
            if ($dayFirstIn) {
                $presentDays++;
                if ($this->isLate($dayFirstIn?->punch_time, $shift)) {
                    $lateDays++;
                }
            }
        }

        $leaveDays = 0;
        $leaveDateSet = [];
        // HR Fix (Team A): holidays are not working days either.
        $monthHolidays = Holiday::datesBetween($monthStart->toDateString(), $today->toDateString());
        $monthLeaves = Leave::where('employee_id', $myEmployee->id)
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $monthStart->toDateString())
            ->get();
        foreach ($monthLeaves as $leave) {
            $from = max($leave->from_date, $monthStart->toDateString());
            $to = min($leave->to_date, $today->toDateString());
            // Round 5 P1 #7: working days (Mon–Fri) only, like
            // LeaveController::leaveDays() and ReportController — the
            // old diffInDays+1 counted weekends. Half-day = 0.5.
            $working = 0;
            for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
                if ($d->dayOfWeekIso <= 5 && ! $monthHolidays->contains($d->toDateString())) {
                    $working++;
                    $leaveDateSet[$d->toDateString()] = true;
                }
            }
            $leaveDays += $leave->half_day ? ($working > 0 ? 0.5 : 0) : $working;
        }

        // Employee fix (2026-12-03): richer My Month — absent /
        // early-out / missing-out counts. A working day counts as
        // absent only once it has ended (past days, or today after
        // the shift end time); weekends and approved-leave days are
        // never absent, and today before shift end is "not yet", not
        // absent. Missing-out likewise only counts once the day has
        // ended, so a still-working today is not flagged.
        $absentDays = 0;
        $earlyOutDays = 0;
        $missingOutDays = 0;
        $shiftEndToday = ($shift && $shift->end_time) ? $today->copy()->setTimeFromTimeString($shift->end_time) : null;
        for ($d = $monthStart->copy(); $d->lte($today); $d->addDay()) {
            if ($d->dayOfWeekIso >= 6) {
                continue;
            }
            $key = $d->toDateString();
            if ($monthHolidays->contains($key)) {
                continue;
            }
            if (isset($leaveDateSet[$key])) {
                continue;
            }
            $dayEnded = ! $d->isSameDay($today) || ($shiftEndToday && Carbon::now()->gte($shiftEndToday));
            $day = $byDay[$key] ?? null;
            if (! ($day['first_in'] ?? null)) {
                if ($dayEnded) {
                    $absentDays++;
                }
                continue;
            }
            if ($this->isEarlyOut($day['last_out'] ?? null, $shift)) {
                $earlyOutDays++;
            }
            if (! ($day['last_out'] ?? null) && $dayEnded) {
                $missingOutDays++;
            }
        }

        // Fix (Role Test Employee): My Month was counts only — no per-day
        // list and no OT. Build the per-day list here (one row per day of
        // the month so far) with status, first-in, last-out and OT hours,
        // plus the month's total OT hours.
        $monthDays = [];
        $otMinutesTotal = 0;
        for ($d = $monthStart->copy(); $d->lte($today); $d->addDay()) {
            $key = $d->toDateString();
            $day = $byDay[$key] ?? null;
            $dayFirstIn = $day['first_in'] ?? null;
            $dayLastOut = $day['last_out'] ?? null;
            $dayOtMinutes = 0;
            if ($shift && $dayLastOut && $shift->end_time) {
                $endAt = Carbon::parse($dayLastOut)->copy()->setTimeFromTimeString($shift->end_time);
                $outAt = Carbon::parse($dayLastOut);
                if ($outAt->gt($endAt)) {
                    $dayOtMinutes = $endAt->diffInMinutes($outAt);
                }
            }
            $otMinutesTotal += $dayOtMinutes;
            // Round 4 (Market: Effective vs Gross hours) — paired
            // In->Out spans only; gross is null on a missing Out.
            $dayHours = $this->dayHours($punchesByDay[$key] ?? collect());
            if ($d->dayOfWeekIso >= 6) {
                $dayStatus = $dayFirstIn ? ($this->isLate($dayFirstIn, $shift) ? 'Late' : 'Present') : 'Weekend';
            } elseif ($monthHolidays->contains($key)) {
                $dayStatus = $dayFirstIn ? ($this->isLate($dayFirstIn, $shift) ? 'Late' : 'Present') : 'Holiday';
            } elseif (isset($leaveDateSet[$key])) {
                $dayStatus = 'On leave';
            } elseif (! $dayFirstIn) {
                $shiftEndToday = ($shift && $shift->end_time) ? $d->copy()->setTimeFromTimeString($shift->end_time) : null;
                $dayEnded = ! $d->isSameDay($today) || ($shiftEndToday && Carbon::now()->gte($shiftEndToday));
                $dayStatus = $dayEnded ? 'Absent' : 'Not yet';
            } else {
                $dayStatus = $this->isLate($dayFirstIn, $shift) ? 'Late' : 'Present';
            }
            $monthDays[] = [
                'date' => $key,
                'status' => $dayStatus,
                'first_in' => $dayFirstIn ? Carbon::parse($dayFirstIn)->format('h:i A') : null,
                'last_out' => $dayLastOut ? Carbon::parse($dayLastOut)->format('h:i A') : null,
                'ot_hours' => round($dayOtMinutes / 60, 1),
                'gross_hours' => $dayHours['gross'],
                'effective_hours' => $dayHours['effective'],
                'missing_out' => $dayHours['missing_out'],
            ];
        }

        // Round 4 (Market: attendance calendar grid) — the full current
        // month, not just days so far: past/today days reuse the
        // $monthDays entries above (same status logic, no second
        // derivation); future days are 'Future' and render blank.
        $calendarDays = [];
        $daysByDate = collect($monthDays)->keyBy('date');
        $monthEndCal = $today->copy()->endOfMonth();
        for ($d = $monthStart->copy(); $d->lte($monthEndCal); $d->addDay()) {
            $key = $d->toDateString();
            if ($d->gt($today)) {
                $calendarDays[] = [
                    'date' => $key,
                    'status' => 'Future',
                    'first_in' => null,
                    'last_out' => null,
                    'ot_hours' => 0,
                    'gross_hours' => null,
                    'effective_hours' => null,
                    'missing_out' => false,
                ];
            } else {
                $calendarDays[] = $daysByDate[$key] ?? [
                    'date' => $key,
                    'status' => 'Absent',
                    'first_in' => null,
                    'last_out' => null,
                    'ot_hours' => 0,
                    'gross_hours' => null,
                    'effective_hours' => 0.0,
                    'missing_out' => false,
                ];
            }
        }

        $myMonth = [
            'present_days' => $presentDays,
            'late_days' => $lateDays,
            'leave_days' => $leaveDays,
            'absent_days' => $absentDays,
            'early_out_days' => $earlyOutDays,
            'missing_out_days' => $missingOutDays,
            'ot_hours' => round($otMinutesTotal / 60, 1),
            'days' => $monthDays,
            'calendar' => $calendarDays,
            'calendar_first_weekday' => (int) $monthStart->dayOfWeekIso,
            'month_label' => $today->format('F Y'),
        ];

        return ['myToday' => $myToday, 'myMonth' => $myMonth];
    }

    /**
     * Round 4 (Market: Effective vs Gross hours) — from recorded
     * punches only, never guessed.
     *
     * Gross = last Out minus first In (the full span on site).
     * Effective = sum of paired In->Out durations (actual worked
     * spans; the gap between an Out and a later In is excluded).
     * An Out with no open In is ignored; an In with no later Out
     * contributes nothing to Effective and makes Gross null
     * ('missing_out' = true) — the view shows Gross as "—" with a
     * "missing Out" note, never a guessed number. A last Out at or
     * before the first In (bad data) also yields a null Gross.
     *
     * Returns ['gross' => ?float hours, 'effective' => float hours,
     * 'missing_out' => bool]. Hours are decimal, 1dp, like OT.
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
     * Round 4 (Market: exceptions queue) — today's exceptions for
     * Admin + HR, derived ONLY from records already on file. Called
     * by adminDashboard() and hrDashboard() only — department
     * managers never reach this (their dashboard has no exceptions
     * section and this method is never called for them).
     *
     * Categories, in display order:
     *  1. No punch yet today (working day only: Mon–Fri, not a
     *     holiday) — active, not on approved leave.
     *  2. Late arrivals — first In after the employee's shift late
     *     time + grace (same isLate() rule as todayStats()).
     *  3. Missing Out — last punch today is an In, and now is past
     *     the shift's earliest exit (min_exit_time, else end_time);
     *     night shifts are skipped (their Out is tomorrow morning).
     *  4. Pending punch-correction requests (status 'pending').
     *  5. Pending leaves awaiting a decision (status 'pending').
     *  6. Low leave balance — any type under 3 days left (same
     *     threshold as the HR "Balances running low" list).
     *
     * Each item: ['type', 'employee' (?Employee), 'detail',
     * 'url'] — the url is the real record/list the item belongs
     * to. Returns ['items' => Collection (first 20), 'total' => int
     * (uncapped count)]. Empty list = nothing exceptional.
     */
    protected function exceptionsFor($activeEmployees, $todayPunches, Carbon $today, $shift): array
    {
        $items = [];
        $todayStr = $today->toDateString();
        $isWorkingDay = $today->dayOfWeekIso <= 5 && ! Holiday::isHoliday($today);
        $onLeaveIds = Leave::where('status', 'approved')
            ->where('from_date', '<=', $todayStr)
            ->where('to_date', '>=', $todayStr)
            ->pluck('employee_id')
            ->all();
        $byCode = $todayPunches->groupBy('employee_id');

        // 1. No punch yet today (working day only).
        if ($isWorkingDay) {
            foreach ($activeEmployees as $e) {
                if (! $byCode->has($e->employee_id) && ! in_array($e->id, $onLeaveIds, false)) {
                    $items[] = [
                        'type' => 'No punch',
                        'employee' => $e,
                        'detail' => 'No punch yet today and not on approved leave.',
                        'url' => route('employees.show', $e),
                    ];
                }
            }
        }

        // 2. Late arrivals + 3. Missing Out.
        foreach ($byCode as $code => $dayPunches) {
            $employee = $activeEmployees->firstWhere('employee_id', $code);
            if (! $employee) {
                continue;
            }
            $empShift = $employee->shift ?? $shift;
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $last = $dayPunches->sortBy('punch_time')->last();
            $punchesUrl = route('punches.index', ['employee_id' => $code, 'date' => $todayStr]);
            if ($firstIn && $this->isLate($firstIn->punch_time, $empShift)) {
                $lateAt = Carbon::parse($firstIn->punch_time)->copy()
                    ->setTimeFromTimeString($empShift->late_time)
                    ->addMinutes((int) ($empShift->grace_minutes ?? 0));
                $mins = $lateAt->diffInMinutes(Carbon::parse($firstIn->punch_time));
                $items[] = [
                    'type' => 'Late',
                    'employee' => $employee,
                    'detail' => 'First in '.Carbon::parse($firstIn->punch_time)->format('h:i A').' — '.$mins.' min late.',
                    'url' => $punchesUrl,
                ];
            }
            if ($last && $last->punch_type === 'in' && ! ($empShift?->is_night_shift ?? false)) {
                $minExit = $empShift?->min_exit_time ?? $empShift?->end_time;
                if ($minExit && Carbon::now()->gte($today->copy()->setTimeFromTimeString($minExit))) {
                    $items[] = [
                        'type' => 'Missing Out',
                        'employee' => $employee,
                        'detail' => 'Checked in at '.Carbon::parse($last->punch_time)->format('h:i A').' — no check-out yet, after earliest exit '.Carbon::parse($minExit)->format('H:i').'.',
                        'url' => $punchesUrl,
                    ];
                }
            }
        }

        // 4. Pending punch-correction requests.
        foreach (PunchCorrectionRequest::with('employee')->where('status', 'pending')->orderByDesc('date')->take(10)->get() as $r) {
            $items[] = [
                'type' => 'Punch correction',
                'employee' => $r->employee,
                'detail' => 'Correction requested for '.Carbon::parse($r->date)->format('d M Y').' — claimed In '.($r->claimed_in ?? '—').', Out '.($r->claimed_out ?? '—').'.',
                'url' => route('punch-corrections.index', ['status' => 'pending']),
            ];
        }

        // 5. Pending leaves awaiting a decision.
        foreach (Leave::with('employee')->where('status', 'pending')->latest()->take(10)->get() as $l) {
            $items[] = [
                'type' => 'Pending leave',
                'employee' => $l->employee,
                'detail' => ucfirst($l->type).' leave, '.Carbon::parse($l->from_date)->format('d M Y').' – '.Carbon::parse($l->to_date)->format('d M Y').' — awaiting decision.',
                'url' => route('leaves.index', ['status' => 'pending']),
            ];
        }

        // 6. Low leave balance (under 3 days left, any type).
        foreach (LeaveBalance::with('employee')->where('year', $today->year)->get()->groupBy('employee_id') as $rows) {
            foreach ($rows as $b) {
                if ($b->remaining() < 3 && $b->entitled > 0) {
                    $items[] = [
                        'type' => 'Low balance',
                        'employee' => $b->employee,
                        'detail' => ucfirst($b->type).' leave: '.$b->remaining().' of '.$b->entitled.' days left.',
                        'url' => route('leave-balances.index'),
                    ];
                }
            }
        }

        return [
            'items' => collect(array_slice($items, 0, 20)),
            'total' => count($items),
        ];
    }

    /**
     * Today's attendance over ALL active employees (Zoho "daily
     * attendance status" pattern): present / late / early out /
     * on leave / absent. Absent = active - present - on leave.
     * Present = has an 'in' punch today (an out-only day is not
     * present — Panel Round 2, P1 #4). Early out (Panel Round 2,
     * P1 #2) is counted here for the first time.
     */
    protected function todayStats($todayPunches, $activeEmployees, Carbon $today, $defaultShift, ?array $departmentEmployeeIds = null): array
    {
        $lateCount = 0;
        $earlyOutCount = 0;
        $presentIds = collect();

        foreach ($todayPunches->groupBy('employee_id') as $empCode => $dayPunches) {
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            if (! $firstIn) {
                continue;
            }
            $presentIds->push($empCode);
            $employee = $activeEmployees->firstWhere('employee_id', $empCode);
            $shift = $employee?->shift ?? $defaultShift;
            if ($this->isLate($firstIn?->punch_time, $shift)) {
                $lateCount++;
            }
            if ($this->isEarlyOut($lastOut?->punch_time, $shift)) {
                $earlyOutCount++;
            }
        }

        // Department scope (departmentManagerDashboard passes the
        // department's employee ids): the on-leave count must count
        // ONLY that department's approved leaves, never all staff.
        $onLeaveCount = Leave::where('status', 'approved')
            ->when($departmentEmployeeIds !== null, fn ($q) => $q->whereIn('employee_id', $departmentEmployeeIds))
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->distinct('employee_id')
            ->count('employee_id');

        $present = $presentIds->unique()->count();
        $absent = max(0, $activeEmployees->count() - $present - $onLeaveCount);

        // HR Fix (Team A): the collection may include tomorrow's
        // pre-noon Out punches (night-shift pairing) — the in/out/
        // source counts below are TODAY only, so a night-shift Out
        // is paired for late/early-out but not counted as today's out.
        $todayOnly = $todayPunches->filter(fn ($p) => Carbon::parse($p->punch_time)->isSameDay($today));

        return [
            'present' => $present,
            'late_count' => $lateCount,
            'early_out_count' => $earlyOutCount,
            'on_leave' => $onLeaveCount,
            'absent' => $absent,
            'total_active' => $activeEmployees->count(),
            'in_count' => $todayOnly->where('punch_type', 'in')->count(),
            'out_count' => $todayOnly->where('punch_type', 'out')->count(),
            'biometric' => $todayOnly->where('source', 'biometric')->count(),
            'mobile' => $todayOnly->where('source', 'mobile')->count(),
            'csv' => $todayOnly->where('source', 'csv_import')->count(),
            // Round 3 (Team 2 P2): manual HR punches and approved
            // correction punches now have their own source values
            // (migration 210100) — counted separately so the admin
            // dashboard's source line still adds up to today's total.
            'manual' => $todayOnly->where('source', 'manual')->count(),
            'correction' => $todayOnly->where('source', 'correction')->count(),
        ];
    }

    /**
     * True when a first-in time is after the shift's late_time + grace.
     * Employee fix (2026-12-03): the late threshold is built on the
     * PUNCH's own date — the old code parsed late_time bare, which is
     * always today, so a late first-in on any past day compared
     * against today's threshold and late_days was ~always 0.
     */
    protected function isLate($firstIn, $shift): bool
    {
        if (! $firstIn || ! $shift || ! $shift->late_time) {
            return false;
        }

        $lateAt = Carbon::parse($firstIn)->copy()->setTimeFromTimeString($shift->late_time)->addMinutes((int) ($shift->grace_minutes ?? 0));

        return Carbon::parse($firstIn)->gt($lateAt);
    }

    /**
     * Night-shift day key (HR Fix, Team A) — the rule, in one place.
     *
     * A night shift spans midnight: In is late evening, Out is early
     * the next morning. An 'Out' punch before noon on a night shift
     * belongs to the PREVIOUS day's shift, so it is paired with that
     * day's 'In' instead of counting as a next-day out-only day
     * (which would wrongly show as missing-out / absent). Day shifts
     * use the punch's own calendar date. Cutoff is noon: a night
     * shift's end_time is a morning time, and an Out at/after noon
     * stays on its own date.
     */
    protected function shiftDayKey($punch, $shift): string
    {
        $at = Carbon::parse($punch->punch_time);
        if ($shift && ($shift->is_night_shift ?? false)
            && $punch->punch_type === 'out' && $at->hour < 12) {
            return $at->copy()->subDay()->toDateString();
        }

        return $at->toDateString();
    }

    /**
     * Night-shift pairing for todayStats() (HR Fix, Team A): today's
     * punches PLUS tomorrow's pre-noon Out punches from night-shift
     * employees, so today's night shift gets its Out paired instead
     * of counting as missing-out. Callers keep their own
     * $todayPunches (today only) for in-now / first-last lists.
     */
    protected function todayStatsPunches($todayPunches, Carbon $today)
    {
        $tomorrowOuts = AttendancePunch::whereDate('punch_time', $today->copy()->addDay())
            ->where('punch_type', 'out')
            ->whereTime('punch_time', '<', '12:00')
            ->whereHas('employee.shift', fn ($q) => $q->where('is_night_shift', true))
            ->orderBy('punch_time')
            ->get();

        return $todayPunches->merge($tomorrowOuts);
    }

    /** True when a last-out time is before the shift's min exit time. */
    protected function isEarlyOut($lastOut, $shift): bool
    {
        if (! $lastOut || ! $shift || ! $shift->min_exit_time) {
            return false;
        }

        $minExit = Carbon::parse($lastOut)->copy()->setTimeFromTimeString($shift->min_exit_time);

        return Carbon::parse($lastOut)->lt($minExit);
    }
}
