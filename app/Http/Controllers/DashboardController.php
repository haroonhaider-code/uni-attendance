<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceIngestionLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Services\WorkSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * DashboardController - v5 PROFESSIONAL (Senior team, 2026-12-03).
 *
 * One route (/dashboard), four dashboards - the controller dispatches by
 * the login's effective role, and each role's query set contains ONLY
 * what that role's job needs (Panel Round 2: RBAC; Senior role split).
 *
 *   admin / super_admin -> dashboard.blade.php      (everything)
 *   hr                   -> dashboard-hr.blade.php  (attendance, leaves,
 *                                                    reports/payroll view)
 *   department_manager   -> dashboard-department-manager.blade.php
 *                          (its OWN view, headed "Department Manager" -
 *                          never the HR dashboard; every query scoped
 *                          to the manager's OWN department only)
 *   it                   -> dashboard-it.blade.php  (devices, backup,
 *                                                    system health)
 *   employee             -> dashboard-employee.blade.php (own record only)
 *
 * Every number on every dashboard comes from a date-scoped query here.
 * The views do NO counting of their own and invent NO numbers. In
 * particular the admin view uses $todayStats (this controller) - the v4
 * view ignored it and re-derived "today" from the latest 10 punches of
 * any date, with a stale note claiming today totals still needed a
 * date filter. That is fixed here: the stale note is gone and the
 * donut/KPIs read $todayStats.
 *
 * Static work only - no code was run; Haroon verifies on his laptop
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
            // Department Manager (2026-12-03): its OWN dispatch arm -
            // must NOT fall through to the admin dashboard or the
            // plain employee dashboard.
            'department_manager' => $this->departmentManagerDashboard($user, $today),
            'it' => $this->itDashboard($user, $today),
            default => $this->employeeDashboard($user, $today),
        };
    }

    /**
     * The acting user's linked employee id, read FRESH from the
     * database - same resolver as LeaveController::actorEmployeeId()
     * (Master Report 7, Technical P1-1). The dashboards' self-decision
     * checks (Approve buttons on your own leave, and the leave-reason
     * redaction on the department-manager dashboard) MUST use this,
     * never the hydrated users.employee_id: for an unlinked login
     * (users.employee_id NULL) the raw value is 0, so an email-linked
     * approver was shown Approve buttons on their OWN leave. The
     * email fallback resolves that login to their own employee record
     * instead. A login with neither a link nor a matching employee
     * record gets 0 and owns nothing (fail closed).
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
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
     * Apni birthday (Haroon, 2026-12-07): login karne wale ki
     * apni birthday aaj hai ya nahi. Sirf uska APNA record
     * dekhta hai, actorEmployeeId() se linked employee (email
     * fallback ke saath), kisi aur ki birthday kabhi nahi.
     * Milne par woh Employee deta hai, warna null.
     *
     * Yeh kis liye hai: dashboard par "Happy Birthday" card,
     * naam + photo, sirf birthday wale din, sirf usi ke dashboard
     * par jiski aaj birthday hai.
     * Yeh kis liye NAHI hai: dusron ki birthdays ki list nahi,
     * email wish nahi, aane wali birthdays nahi. Aur date_of_birth
     * encrypted hai, is liye SQL mein month/day filter nahi chal
     * sakta, accessor (Carbon) se PHP mein compare karte hain,
     * saal ko nazar-andaz karke.
     */
    protected function myBirthdayToday(Carbon $today): ?Employee
    {
        $employeeId = $this->actorEmployeeId();
        if ($employeeId <= 0) {
            return null;
        }

        $employee = Employee::find($employeeId);
        $dob = $employee?->date_of_birth;
        if (! $dob) {
            return null;
        }

        return $dob->month === $today->month && $dob->day === $today->day ? $employee : null;
    }

    /**
     * Scheduler / queue health (M-15, review 2026-12-07): last-run
     * + queue-depth for the admin and IT dashboards, from EXISTING
     * data only - no new tables, no new jobs, no route changes.
     * - queue_depth: rows in the jobs table (database queue). A
     *   stuck worker shows up as a growing number.
     * - last_backup_at: mtime of the newest backup-* file. The
     *   nightly 02:00 backup is a scheduled job, so a fresh file
     *   proves the server cron ran.
     * - last_ingestion_at: newest device ingestion log row. A
     *   device pushing punches proves the ADMS path is alive.
     * This is a health READING, not a fix - stale numbers mean the
     * server cron or the queue worker is not running (DEPLOY.md
     * section 4b). Null means "never yet", never a faked date.
     */
    protected function schedulerHealth(): array
    {
        $queueDepth = (int) DB::table('jobs')->count();

        $lastBackupAt = null;
        foreach (Storage::disk('local')->files('backups') as $file) {
            if (! str_starts_with(basename($file), 'backup-')) {
                continue;
            }
            $mtime = Carbon::createFromTimestamp(Storage::disk('local')->lastModified($file));
            if ($lastBackupAt === null || $mtime->greaterThan($lastBackupAt)) {
                $lastBackupAt = $mtime;
            }
        }

        $lastIngestionAt = DeviceIngestionLog::max('created_at');
        $lastIngestionAt = $lastIngestionAt ? Carbon::parse($lastIngestionAt) : null;

        return [
            'queue_depth' => $queueDepth,
            'last_backup_at' => $lastBackupAt,
            'last_ingestion_at' => $lastIngestionAt,
        ];
    }

    // -----------------------------------------------------------------
    // ADMIN - everything (BioTime pattern: attendance summary, device
    // status, approved/rejected/pending requests, real-time punches -
    // plus Zoho's daily-status pie and early/late report).
    // -----------------------------------------------------------------
    protected function adminDashboard($user, Carbon $today)
    {
        // Item 11: NO silent Shift::first() fallback - an employee
        // with no shift has NO shift (late/early-out are not judged
        // for them). The view gets ALL shifts as $shifts and lists
        // them; $shift is null, never "the" campus shift.
        $shift = null;
        $shifts = Shift::orderBy('name')->get();
        // P1 Perf: with('shift') - todayStats() reads each employee's
        // shift; without this it lazy-loads one query per employee (N+1).
        $activeEmployees = Employee::with('shift')->where('is_active', true)->get();

        // Round 6 P1 N+1: Who-is-in-now calls $pp->employee?->photoUrl(),
        // which falls back to the linked login - eager-load 'user'.
        $todayPunches = AttendancePunch::with('employee.user')
            // Round 5 fix (Technical P1-3): whereDate('punch_time')
            // compiles to date(punch_time) = ?, so the punch_time index
            // is never used and every dashboard load re-scans the whole
            // table. A day range with whereBetween CAN use the index
            // (same pattern ReportController::compute() already uses).
            ->whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get();

        // Active employees with no punch today and not on approved leave.
        // P1 Perf: the old code ran one Leave::exists() query PER
        // employee (N+1). Approved-leave employee ids covering today
        // are now fetched ONCE and checked in memory.
        // Round 5 fix (Technical P2-5): this list is computed BEFORE
        // todayStats()/exceptionsFor() now and passed in - both used to
        // run the identical on-leave query again inside themselves, so
        // one admin load asked the same question three times.
        $onLeaveEmployeeIds = Leave::whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->pluck('employee_id')
            ->all();
        $todayStats = $this->todayStats($this->todayStatsPunches($todayPunches, $today), $activeEmployees, $today, $shift, null, $onLeaveEmployeeIds);

        // Who is in now: last punch today per employee is 'in'.
        $inNow = $todayPunches->groupBy('employee_id')
            ->map(fn ($dayPunches) => $dayPunches->sortBy('punch_time')->last())
            ->filter(fn ($last) => $last->punch_type === 'in')
            ->sortBy(fn ($p) => $p->punch_time)
            ->values();

        // (Approved-leave ids covering today were fetched once above and
        // reused by todayStats()/exceptionsFor() - see $onLeaveEmployeeIds.)
        // Q9 (security audit 2026-12-08): aaj ki holidays EK dafa lo
        // aur neeche pass karo - warna isWorkingDay() har employee
        // par alag Holiday query chalata hai (N+1).
        $todayHolidays = Holiday::datesBetween($today->toDateString(), $today->toDateString());
        // Reliability (Team 6, 2026-12-12): punch wale codes aur leave
        // wali ids pehle hash set mein daal lo. Pehle har employee ke
        // liye poori punches list dobara scan hoti thi (contains), to
        // employees barhne par kaam employees x punches ho jata tha.
        // Yeh sirf tez lookup hai, hisaab wahi rehta hai. Yeh kisi
        // naye employee ko list mein NAHI laata aur na hi nikaalta hai.
        $punchedCodes = array_flip($todayPunches->pluck('employee_id')->all());
        $onLeaveSet = array_flip(array_map('intval', $onLeaveEmployeeIds));
        $noPunchToday = $activeEmployees->filter(function ($e) use ($today, $punchedCodes, $onLeaveSet, $todayHolidays) {
            // Aaj is employee ka working day hi nahi (off day / holiday /
            // joining se pehle) to "no punch" mein nahi - us din punch
            // banta hi nahi.
            if (! WorkSchedule::isWorkingDay($e, $today, $todayHolidays)) {
                return false;
            }
            if (isset($punchedCodes[$e->employee_id])) {
                return false;
            }

            return ! isset($onLeaveSet[(int) $e->id]);
        })->values();

        $pendingLeaves = Leave::with('employee.user')
            ->where('status', 'pending')
            ->latest()
            ->take(10)
            ->get();

        // Two-step approval (2026-12-04, P0-2): leaves the Department
        // Head already approved, awaiting HR/admin final approval.
        // Shown as a SEPARATE queue, never mixed into pending.
        $headApprovedLeaves = Leave::with(['employee.user', 'decidedBy'])
            ->where('status', 'head_approved')
            ->latest()
            ->take(10)
            ->get();

        $onLeaveToday = Leave::with('employee.user')
            ->whereIn('status', ['approved', 'head_approved'])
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
        // Reliability (Team 6, 2026-12-12): 7 din ke saare punch
        // models sirf ginne ke liye load NAHI karo, database se din
        // aur type ke hisaab se count lo. Pehle har punch PHP mein
        // aata tha. Counts wahi hain, sirf rows kam aati hain.
        // Yeh chart ka data NAHI badalta.
        $weekCounts = AttendancePunch::whereBetween('punch_time', [$today->copy()->subDays(6)->startOfDay(), $today->copy()->endOfDay()])
            ->selectRaw('DATE(punch_time) as punch_date, punch_type, COUNT(*) as total')
            ->groupBy('punch_date', 'punch_type')
            ->get();
        foreach ($weekCounts as $row) {
            $d = Carbon::parse($row->punch_date)->toDateString();
            if (! isset($weekByDate[$d])) {
                continue;
            }
            $weekByDate[$d]['total'] += (int) $row->total;
            if ($row->punch_type === 'in') {
                $weekByDate[$d]['in'] += (int) $row->total;
            } elseif ($row->punch_type === 'out') {
                $weekByDate[$d]['out'] += (int) $row->total;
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
                // Auto check-out (Haroon, 2026-12-04): TRUE when the
                // employee's last out was system-generated at shift
                // end - the tile must say so, never show it as a
                // fingerprint time.
                'last_out_auto' => $lastOut?->isAutoCheckout() ?? false,
            ];
        })->sortBy(fn ($row) => $row['employee']?->name ?? '')->values();

        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today, $shift) : null;

        // Live-test perf note (2026-12-04, dashboard ~58s check - see
        // Technical Round 5 P1-2): the old byDept block below ran one
        // Department::find() query PER department inside mapWithKeys
        // (N+1). Department names are loaded once here instead. The 58s
        // spike itself was NOT "no code cause": one admin load issued
        // ~30 sequential statements, several of them full scans (the
        // whereDate() filters below never used the punch_time index),
        // and each statement can wait up to the 5s SQLite busy_timeout
        // behind any writer (session/cache writes land on the same
        // SQLite file, and php artisan serve is single-threaded, so the
        // CSS/JS/favicon lines showing the same ~58s were queued behind
        // the page request). This round: date filters use index-usable
        // whereBetween ranges, and the on-leave ids are queried once and
        // passed into todayStats()/exceptionsFor() instead of three
        // times. Re-measure on Haroon's laptop with a single `serve`
        // process and no concurrent writer; on the university server
        // this class of problem disappears with PostgreSQL.
        $departmentNames = Department::pluck('name', 'id');

        // Device Offline Alert (2026-12-04): devices whose last
        // contact is older than their threshold - from last_seen_at
        // only, never a ping. Small table, so the filter runs in PHP
        // on the already-loaded columns.
        $offlineDevices = Device::where('is_active', true)->whereNotNull('last_seen_at')->get()->filter(fn (Device $d) => $d->isOffline())->values();

        return view('dashboard', [
            'today' => $today,
            'birthdayEmployee' => $this->myBirthdayToday($today),
            'shift' => $shift,
            // P2-12: every shift on campus, for the "Shifts on campus" card.
            'shifts' => $shifts,
            'todayStats' => $todayStats,
            'inNow' => $inNow,
            'noPunchToday' => $noPunchToday,
            'pendingLeaves' => $pendingLeaves,
            'pendingLeaveCount' => Leave::where('status', 'pending')->count(),
            'headApprovedLeaves' => $headApprovedLeaves,
            'headApprovedLeaveCount' => Leave::where('status', 'head_approved')->count(),
            'onLeaveToday' => $onLeaveToday,
            'weekByDate' => $weekByDate,
            'firstLast' => $firstLast,
            // P2-13: "Employees by department" counts ACTIVE staff only,
            // like the KPI strip next to it - the old code counted ALL
            // employees (including inactive), so the two totals on the
            // same page disagreed.
            // Item 9: grouped COUNT query, not an unbounded get() of
            // every active employee just to count them by department.
            'byDept' => Employee::where('is_active', true)
                ->selectRaw('department_id, COUNT(*) as c')->groupBy('department_id')
                ->pluck('c', 'department_id')
                ->mapWithKeys(fn ($c, $deptId) => [($departmentNames[$deptId] ?? 'No department') => $c])
                ->sortDesc(),
            'employeeCount' => $activeEmployees->count(),
            'activeEmployeeCount' => $activeEmployees->count(),
            'deviceCount' => Device::count(),
            'activeDeviceCount' => Device::where('is_active', true)->count(),
            'offlineDevices' => $offlineDevices,
            'offlineDeviceCount' => $offlineDevices->count(),
            // Round 6 P1 N+1: the Employees table calls $e->photoUrl(),
            // which falls back to the linked login - eager-load 'user'.
            'employees' => Employee::with(['department', 'shift', 'user'])->latest()->take(10)->get(),
            'leaves' => Leave::with('employee.user')->latest()->take(10)->get(),
            'punches' => AttendancePunch::with('employee.user')->latest('punch_time')->take(10)->get(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'month' => $today->format('Y-m'),
            // Round 4 (Market: exceptions queue - Admin + HR only,
            // never department managers, who use their own dashboard).
            'exceptions' => $this->exceptionsFor($activeEmployees, $todayPunches, $today, $shift, $onLeaveEmployeeIds),
            // Round 3 (Team 3 P2): the admin dashboard never warned an
            // unlinked admin (every other dashboard does) - the admin's
            // own attendance simply never appeared, with no explanation.
            'noLinkedEmployee' => ! $myEmployee,
            // Self-decision checks in the view (Approve buttons on your
            // own leave) use this - linked id, else the email-matched
            // employee record - never the raw users.employee_id.
            'actorEmployeeId' => $this->actorEmployeeId(),
            // Round 3 (Market: data-freshness stamp): when this page was
            // rendered and the newest punch on file - shown under the
            // hero on every dashboard, from data already loaded here.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => AttendancePunch::orderByDesc('punch_time')->first()?->punch_time,
            // M-15 (review 2026-12-07): scheduler / queue health -
            // jobs waiting, last backup, last device ingestion.
            'schedulerHealth' => $this->schedulerHealth(),
        ]);
    }

    // -----------------------------------------------------------------
    // HR - attendance, leaves, reports/payroll view (Zoho + Keka
    // pattern: approvals first, then who is off, then balances).
    // No devices, no departments/shifts management, no audit log,
    // no employee create/edit/delete.
    // -----------------------------------------------------------------
    protected function hrDashboard($user, Carbon $today)
    {
        // Item 11: no silent Shift::first() fallback (see adminDashboard).
        $shift = null;
        // P1 Perf: with('shift') - same N+1 as the admin dashboard.
        $activeEmployees = Employee::with('shift')->where('is_active', true)->get();

        $todayPunches = AttendancePunch::with('employee.user')
            // Round 5 fix (Technical P1-3): index-usable day range, not
            // whereDate() - see adminDashboard().
            ->whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get();

        $pendingLeaves = Leave::with('employee.user')
            ->where('status', 'pending')
            ->latest()
            ->take(10)
            ->get();

        // Two-step approval (2026-12-04, P0-2): leaves the Department
        // Head already approved, awaiting HR final approval. Shown as
        // a SEPARATE queue, never mixed into pending.
        $headApprovedLeaves = Leave::with(['employee.user', 'decidedBy'])
            ->where('status', 'head_approved')
            ->latest()
            ->take(10)
            ->get();

        $onLeaveToday = Leave::with('employee.user')
            ->whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->orderBy('from_date')
            ->get();

        // Balances running low (any type under 3 days left) - HR action
        // list, not a full payroll dump.
        // Round 5 fix (Team 2 P2-16): the old code loaded the WHOLE year's
        // balances with get()->groupBy() and filtered in PHP - bounded
        // now: the DB filters remaining < 3 itself (remaining() is
        // entitled - used), capped at 50 rows; the view only ever shows
        // the first 10.
        $lowBalances = [];
        // Item 4: inactive (left) employees are excluded - their
        // balances are history, not a live "low balance" action item.
        // Master Report 7 (Technical P1-6): this query used to run
        // TWICE per HR render - once here (limit 50) and once inside
        // exceptionsFor() (limit 200). The grouped rows are fetched
        // once now and passed into exceptionsFor() below (same pattern
        // as the already-shared $hrOnLeaveIds).
        $lowBalanceRows = LeaveBalance::with('employee')->where('year', $today->year)->whereHas('employee', fn ($q) => $q->where('is_active', true))->whereRaw('entitled - used < 3')->where('entitled', '>', 0)->orderBy('employee_id')->limit(50)->get()->groupBy('employee_id');
        foreach ($lowBalanceRows as $empId => $rows) {
            foreach ($rows as $b) {
                $lowBalances[] = [
                    'employee' => $b->employee,
                    'type' => $b->type,
                    'remaining' => $b->remaining(),
                    'entitled' => $b->entitled,
                ];
            }
        }

        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today, $shift) : null;

        // Round 5 fix (Technical P2-5): on-leave ids once, passed into
        // todayStats()/exceptionsFor() - see adminDashboard().
        $hrOnLeaveIds = Leave::whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->pluck('employee_id')
            ->all();

        return view('dashboard-hr', [
            'today' => $today,
            'birthdayEmployee' => $this->myBirthdayToday($today),
            'shift' => $shift,
            'todayStats' => $this->todayStats($this->todayStatsPunches($todayPunches, $today), $activeEmployees, $today, $shift, null, $hrOnLeaveIds),
            'pendingLeaves' => $pendingLeaves,
            'pendingLeaveCount' => Leave::where('status', 'pending')->count(),
            'headApprovedLeaves' => $headApprovedLeaves,
            'headApprovedLeaveCount' => Leave::where('status', 'head_approved')->count(),
            'onLeaveToday' => $onLeaveToday,
            'lowBalances' => collect($lowBalances)->take(10),
            'noLinkedEmployee' => ! $myEmployee,
            // Self-decision checks in the view (Approve buttons on your
            // own leave) use this - linked id, else the email-matched
            // employee record - never the raw users.employee_id.
            'actorEmployeeId' => $this->actorEmployeeId(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'myEmployee' => $myEmployee,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            'month' => $today->format('Y-m'),
            // Round 4 (Market: exceptions queue - same builder as admin;
            // department managers never reach this view).
            'exceptions' => $this->exceptionsFor($activeEmployees, $todayPunches, $today, $shift, $hrOnLeaveIds, $lowBalanceRows),
            // Round 3 (Market: data-freshness stamp) - see adminDashboard.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => $todayPunches->sortBy('punch_time')->last()?->punch_time,
        ]);
    }

    // -----------------------------------------------------------------
    // DEPARTMENT MANAGER - its OWN dashboard-department-manager view
    // (v7, 2026-12-03; it used to reuse the HR view), with every
    // number scoped to the manager's OWN department only: today stats,
    // pending leaves, who is on leave, low balances. No other
    // department's employees, punches or leaves appear anywhere -
    // including the todayStats() on-leave count and the night-shift
    // tomorrow-Out merge (both filtered to department codes/ids).
    // An unlinked manager (no department) sees an empty department.
    // -----------------------------------------------------------------
    protected function departmentManagerDashboard($user, Carbon $today)
    {
        // Item 11: no silent Shift::first() fallback (see adminDashboard).
        $shift = null;
        $managedDepartmentId = $user->managedDepartmentId();
        $activeEmployees = Employee::with('shift')->where('is_active', true)
            ->when($managedDepartmentId !== null, fn ($q) => $q->where('department_id', $managedDepartmentId))
            ->when($managedDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->get();
        $deptEmployeeIds = $activeEmployees->pluck('id')->all();
        $deptEmployeeCodes = $activeEmployees->pluck('employee_id')->all();

        $todayPunches = AttendancePunch::with('employee.user')
            // Round 5 fix (Technical P1-3): index-usable day range, not
            // whereDate() - see adminDashboard().
            ->whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->whereIn('employee_id', $deptEmployeeCodes)
            ->orderBy('punch_time')
            ->get();

        $pendingLeaves = Leave::with('employee.user')
            ->where('status', 'pending')
            ->whereIn('employee_id', $deptEmployeeIds)
            ->latest()
            ->take(10)
            ->get();

        $onLeaveToday = Leave::with('employee.user')
            ->whereIn('status', ['approved', 'head_approved'])
            ->whereIn('employee_id', $deptEmployeeIds)
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->orderBy('from_date')
            ->get();

        // Balances running low (any type under 3 days left) - own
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
        // Reliability (Team 6, 2026-12-12): department codes hash set
        // mein rakho, warna har punch poori codes list scan karta tha.
        // Filter ka rule wahi hai, sirf lookup tez hai.
        $deptCodeSet = array_flip($deptEmployeeCodes);
        $statsPunches = $this->todayStatsPunches($todayPunches, $today)
            ->filter(fn ($p) => isset($deptCodeSet[$p->employee_id]));

        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today, $shift) : null;

        return view('dashboard-department-manager', [
            'today' => $today,
            'birthdayEmployee' => $this->myBirthdayToday($today),
            'shift' => $shift,
            'todayStats' => $this->todayStats($statsPunches, $activeEmployees, $today, $shift, $deptEmployeeIds),
            'pendingLeaves' => $pendingLeaves,
            'pendingLeaveCount' => Leave::where('status', 'pending')->whereIn('employee_id', $deptEmployeeIds)->count(),
            'onLeaveToday' => $onLeaveToday,
            'lowBalances' => collect($lowBalances)->take(10),
            'noLinkedEmployee' => ! $myEmployee,
            // Self-decision checks in the view (Approve buttons on your
            // own leave, and the leave-reason redaction) use this -
            // linked id, else the email-matched employee record -
            // never the raw users.employee_id.
            'actorEmployeeId' => $this->actorEmployeeId(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'myEmployee' => $myEmployee,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            'month' => $today->format('Y-m'),
            'managedDepartment' => $managedDepartmentId ? Department::find($managedDepartmentId) : null,
            'isDepartmentManager' => true,
            // Round 3 (Market: data-freshness stamp) - see adminDashboard.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => $todayPunches->sortBy('punch_time')->last()?->punch_time,
        ]);
    }

    // -----------------------------------------------------------------
    // IT - devices, backup, system health only (BioTime "device status"
    // pattern). No employee names beyond device records, no leaves,
    // no reports/payroll, no attendance of other staff. The IT person
    // still sees their OWN today record (My Today strip).
    // -----------------------------------------------------------------
    protected function itDashboard($user, Carbon $today)
    {
        $itDevices = Device::orderBy('name')->get();
        $backupFiles = collect(Storage::disk('local')->files('backups'))
            ->filter(fn ($f) => str_starts_with(basename($f), 'backup-'))
            ->sortDesc()
            ->values();
        $lastBackup = $backupFiles->first();

        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today) : null;

        return view('dashboard-it', [
            'today' => $today,
            'birthdayEmployee' => $this->myBirthdayToday($today),
            // Item 9: ONE Device query, reused for the list, the
            // counts and the connection breakdown (was two full get()
            // loads plus three count queries).
            'devices' => $itDevices,
            'deviceCount' => $itDevices->count(),
            'activeDeviceCount' => $itDevices->where('is_active', true)->count(),
            'inactiveDeviceCount' => $itDevices->where('is_active', false)->count(),
            'devicesByConnection' => $itDevices->groupBy('connection_type')->map->count()->sortDesc(),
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
            // Passed for consistency with the other dashboards (the IT
            // dashboard shows no Approve buttons today, but its
            // self-decision checks, if any are added, must use this -
            // linked id, else the email-matched employee record -
            // never the raw users.employee_id).
            'actorEmployeeId' => $this->actorEmployeeId(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            // Role Testing Round 8 (F-IT-1): own leave balances, same
            // as the HR and DM dashboards - the IT dashboard
            // previously passed neither myEmployee nor myBalances,
            // so an IT user's own balances were only reachable via
            // the Leaves page.
            'myEmployee' => $myEmployee,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            // Round 3 (Market: data-freshness stamp) - see adminDashboard.
            // IT loads no punches of its own, so the newest punch on file
            // is read here (one indexed query, existing data only).
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => AttendancePunch::orderByDesc('punch_time')->first()?->punch_time,
            // M-15 (review 2026-12-07): scheduler / queue health -
            // jobs waiting, last backup, last device ingestion.
            'schedulerHealth' => $this->schedulerHealth(),
        ]);
    }

    // -----------------------------------------------------------------
    // EMPLOYEE - own record only (greytHR ESS pattern). No admin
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
            'birthdayEmployee' => $this->myBirthdayToday($today),
            'myEmployee' => $myEmployee,
            'noLinkedEmployee' => ! $myEmployee,
            // Passed for consistency with the other dashboards (the
            // employee dashboard shows no Approve buttons, but any
            // self-decision check must use this - linked id, else the
            // email-matched employee record - never the raw
            // users.employee_id).
            'actorEmployeeId' => $this->actorEmployeeId(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            'myLeaves' => $myEmployee
                ? Leave::with('decidedBy')->where('employee_id', $myEmployee->id)->latest()->take(10)->get()
                : collect(),
            'myPunches' => $myPunches,
            // Round 3 (Market: data-freshness stamp) - see adminDashboard.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => $myPunches->first()?->punch_time,
        ]);
    }

    /**
     * One employee's own summary - the ONLY source for My Today /
     * My Month. Queries only that employee's own punches and leaves.
     * FIX (Senior, Panel Round 2 P3): a day with only an "out" punch
     * and no "in" punch is NOT a present day - present days need an
     * 'in' punch. My Today also reports early_out (last out before
     * the shift's min exit) and missing_out (in, no out yet).
     */
    protected function mySummary(Employee $myEmployee, Carbon $today, $defaultShift = null): array
    {
        // Item 11: no silent Shift::first() fallback - null means
        // "no shift assigned", and late/early-out are not judged.
        $defaultShift = $defaultShift ?? null;
        $shift = $myEmployee->shift ?? $defaultShift;

        // Night shift (HR Fix, Team A): today's shift may end with an
        // Out punch tomorrow morning - include tomorrow's pre-noon Out
        // punches so My Today shows the last out instead of missing_out.
        // H-9 (2026-12-07): kal subah ka 'In' bhi isi shift-day ka hai
        // (guard 00:30 In kare to woh aaj ki 20:00 shift ka hai) - sirf
        // 'Out' fetch karne se woh In is din se gir jata tha. Dono
        // types fetch karo; neeche shiftDayKey() filter har punch ko
        // exactly ek shift-day mein rakhta hai, double-count nahi hota.
        $mine = AttendancePunch::where('employee_id', $myEmployee->employee_id)
            ->where(function ($q) use ($today, $shift) {
                // Round 5 fix (Technical P1-3): index-usable day range,
                // not whereDate() - see adminDashboard().
                $q->whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()]);
                if ($shift?->is_night_shift) {
                    $q->orWhere(function ($q2) use ($today) {
                        $nextDay = $today->copy()->addDay();
                        $q2->whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
                            ->whereIn('punch_type', ['in', 'out']);
                    });
                }
            })
            ->orderBy('punch_time')
            ->get();
        // Cleanup audit (2026-12-05, E-1 parity with EmployeeController::
        // myRecordSummary): a pre-noon 'Out' belongs to YESTERDAY's
        // night shift-day (shiftDayKey) - it must not count as today's
        // punch, or an out-only today shows 'Absent' with a wrong last
        // check-out (e.g. Sunday-night Out 04:00 on Monday morning).
        // Day shift: no-op (shiftDayKey = calendar date).
        $mine = $mine->filter(fn ($p) => $this->shiftDayKey($p, $shift) === $today->toDateString())->values();
        $firstIn = $mine->where('punch_type', 'in')->sortBy('punch_time')->first();
        $lastOut = $mine->where('punch_type', 'out')->sortByDesc('punch_time')->first();
        // M-21 (2026-12-07): head_approved bhi on-leave hai - Head ki
        // manzoori ke baad employee chhutti par hai, HR ki final
        // manzoori ka intezar uski attendance nahi badalta. Sirf
        // 'approved' ginne se woh Absent dikhta tha. Ye sirf
        // attendance display hai - balance/head queue ka hisaab
        // yahan NAHI badalta.
        $onLeaveToday = Leave::where('employee_id', $myEmployee->id)
            ->whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->exists();
        // Aaj ka status - WorkSchedule::dayStatus() ek hi jagah se
        // (leave > holiday > off day > no punch > Late/Present).
        // Sirf ek khaas case: punch hain lekin koi 'in' nahi (sirf
        // 'out') to din 'Absent' hi rehta hai - out-only din present
        // nahi hota (P1 Backend rule, pehle jaisa).
        // Cleanup audit (2026-12-05, E-1): today's end_time is WRONG
        // for a night shift - the shift-day ends TOMORROW at end_time
        // (20:00-04:00 ends 04:00 tomorrow), so a Security guard on
        // Sunday night is NOT 'Absent' Monday 10 AM. See
        // myShiftDayEnded() below (WorkSchedule::shiftDayEnd()).
        $dayEndedToday = $this->myShiftDayEnded($today, $shift);
        $halfLeaveToday = Leave::where('employee_id', $myEmployee->id)
            ->whereIn('status', ['approved', 'head_approved'])
            ->where('half_day', true)
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->exists();
        if ($mine->isNotEmpty() && ! $firstIn) {
            $status = 'Absent';
        } else {
            $status = WorkSchedule::dayStatus($myEmployee, $today, [
                'has_punch' => (bool) $firstIn,
                'is_late' => $this->isLate($firstIn?->punch_time, $shift, $today),
                'on_leave' => $onLeaveToday,
                'half_leave' => $halfLeaveToday,
                'day_ended' => $dayEndedToday,
            ]);
        }

        // Round 4 (Market: Effective vs Gross hours) - from today's
        // punches only; gross is null when the Out is missing.
        $todayHours = \App\Services\DayHours::calculate($mine);

        $myToday = [
            'employee' => $myEmployee,
            'shift' => $shift,
            'first_in' => $firstIn?->punch_time,
            'last_out' => $lastOut?->punch_time,
            // Auto check-out (Haroon, 2026-12-04): TRUE when today's
            // last out was system-generated at shift end - the tile
            // must say so, never show it as a fingerprint time.
            'last_out_auto' => $lastOut?->isAutoCheckout() ?? false,
            'status' => $status,
            'early_out' => $this->isEarlyOut($lastOut?->punch_time, $shift, $today),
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
            // Round 5 fix (Technical P1-3): index-usable month range,
            // not whereDate() comparisons - see adminDashboard().
            ->whereBetween('punch_time', [$monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay()])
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
        // Item 30: half-day leave dates must be known BEFORE the
        // present-day loop below (the $monthLeaves loop that also
        // builds this set runs after it).
        $halfLeaveDateSet = [];
        foreach (Leave::where('employee_id', $myEmployee->id)->whereIn('status', ['approved', 'head_approved'])->where('half_day', true)->where('from_date', '<=', $today->toDateString())->where('to_date', '>=', $monthStart->toDateString())->get() as $hl) {
            $halfLeaveDateSet[Carbon::parse($hl->from_date)->toDateString()] = true;
        }
        $byDay = [];
        // Round 4: keep the full per-day punch lists too - the month
        // table's Gross/Effective hours pair In->Out punches per day.
        $punchesByDay = $monthPunches->groupBy(fn ($p) => $this->shiftDayKey($p, $shift));
        foreach ($punchesByDay as $dayKey => $dayPunches) {
            if ($dayKey > $today->toDateString()) {
                continue;
            }
            $dayFirstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $dayLastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            $byDay[$dayKey] = ['first_in' => $dayFirstIn?->punch_time, 'last_out' => $dayLastOut?->punch_time, 'auto_checkout' => $dayLastOut?->isAutoCheckout() ?? false];
            if ($dayFirstIn) {
                // Item 30: a half-day leave day with punches is present
                // 0.5 (the other 0.5 is the leave, counted above).
                $presentDays += isset($halfLeaveDateSet[$dayKey]) ? 0.5 : 1;
                if ($this->isLate($dayFirstIn?->punch_time, $shift, Carbon::parse($dayKey))) {
                    $lateDays++;
                }
            }
        }

        $leaveDays = 0;
        $leaveDateSet = [];
        // Item 30: $halfLeaveDateSet was built above (before the
        // present-day loop); the loop below only re-marks the same dates.
        // HR Fix (Team A): holidays are not working days either.
        $monthHolidays = Holiday::datesBetween($monthStart->toDateString(), $today->toDateString());
        $monthLeaves = Leave::where('employee_id', $myEmployee->id)
            ->whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $monthStart->toDateString())
            ->get();
        foreach ($monthLeaves as $leave) {
            // P1-A (Round 4): compare Carbon-to-Carbon - max()/min()
            // on a Carbon vs a string always returns the Carbon /
            // the string, so the old clip never clipped and days after
            // the leave ended showed "On leave" in My Month.
            $from = $leave->from_date->greaterThan($monthStart) ? $leave->from_date->toDateString() : $monthStart->toDateString();
            $to = $leave->to_date->lessThan($today) ? $leave->to_date->toDateString() : $today->toDateString();
            // Leave ke din - WorkSchedule ek hi hisaab: sirf is
            // employee ke working days ginte hain (off day / holiday /
            // joining se pehle ka din leave mein nahi). Half-day = 0.5.
            $working = WorkSchedule::workingDaysInRange($myEmployee, $from, $to, (bool) $leave->half_day, $monthHolidays);
            for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
                if (WorkSchedule::isWorkingDay($myEmployee, $d, $monthHolidays)) {
                    $leaveDateSet[$d->toDateString()] = true;
                    if ($leave->half_day) {
                        $halfLeaveDateSet[$d->toDateString()] = true;
                    }
                }
            }
            $leaveDays += $working;
        }

        // Employee fix (2026-12-03): richer My Month - absent /
        // early-out / missing-out counts. A working day counts as
        // absent only once it has ended (past days, or today after
        // the shift end time); weekends and approved-leave days are
        // never absent, and today before shift end is "not yet", not
        // absent. Missing-out likewise only counts once the day has
        // ended, so a still-working today is not flagged.
        $absentDays = 0;
        $earlyOutDays = 0;
        $missingOutDays = 0;
        for ($d = $monthStart->copy(); $d->lte($today); $d->addDay()) {
            // Absent sirf working day par - off day, holiday aur
            // joining se pehle ka din kabhi Absent nahi (WorkSchedule).
            if (! WorkSchedule::isWorkingDay($myEmployee, $d, $monthHolidays)) {
                continue;
            }
            $key = $d->toDateString();
            if (isset($leaveDateSet[$key])) {
                continue;
            }
            // Cleanup audit (2026-12-05, E-1): day-ended per shift-day
            // (night shift-day ends tomorrow at end_time), not today's
            // end_time reused for every day.
            $dayEnded = $this->myShiftDayEnded($d, $shift);
            $day = $byDay[$key] ?? null;
            if (! ($day['first_in'] ?? null)) {
                if ($dayEnded) {
                    $absentDays++;
                }
                continue;
            }
            if ($this->isEarlyOut($day['last_out'] ?? null, $shift, $d)) {
                $earlyOutDays++;
            }
            if (! ($day['last_out'] ?? null) && $dayEnded) {
                $missingOutDays++;
            }
        }

        // Fix (Role Test Employee): My Month was counts only - no per-day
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
            // Off din ka poora kaam OT hai (WorkSchedule) - shift end
            // se koi lena-dena nahi; working day par pehle wala
            // after-shift hisaab hi rehta hai.
            if (WorkSchedule::isOffDay($myEmployee, $d)) {
                $dayOtMinutes = WorkSchedule::weekendWorkMinutes($myEmployee, $d, $punchesByDay[$key] ?? collect());
            } elseif ($shift && $dayLastOut && $shift->end_time) {
                // Full-function audit 2026-12-05: after-shift minutes
                // shared rule se (WorkSchedule::afterShiftMinutes) -
                // end_time ko Out ki apni date par lagane se night
                // shift (20:00-04:00) par shaam 23:00 wala Out ~19
                // ghante ka farzi OT banata tha.
                $dayOtMinutes = WorkSchedule::afterShiftMinutes($dayLastOut, $d, $shift);
            } else {
                $dayOtMinutes = 0;
            }
            $otMinutesTotal += $dayOtMinutes;
            // Round 4 (Market: Effective vs Gross hours) - paired
            // In->Out spans only; gross is null on a missing Out.
            $dayHours = \App\Services\DayHours::calculate($punchesByDay[$key] ?? collect());
            // Cleanup audit (2026-12-05, E-1): day-ended per shift-day
            // (night shift-day ends tomorrow at end_time).
            $dayEnded = $this->myShiftDayEnded($d, $shift);
            $dayStatus = WorkSchedule::dayStatus($myEmployee, $d, [
                'has_punch' => (bool) $dayFirstIn,
                'is_late' => $this->isLate($dayFirstIn, $shift, $d),
                'on_leave' => isset($leaveDateSet[$key]),
                'half_leave' => isset($halfLeaveDateSet[$key]),
                'day_ended' => $dayEnded,
                'holidays' => $monthHolidays,
            ]);
            $monthDays[] = [
                'date' => $key,
                'status' => $dayStatus,
                'first_in' => $dayFirstIn ? Carbon::parse($dayFirstIn)->format('h:i A') : null,
                'last_out' => $dayLastOut ? Carbon::parse($dayLastOut)->format('h:i A') : null,
                // Auto check-out (Haroon, 2026-12-04): $day comes from
                // $byDay, which already carries 'auto_checkout' - the
                // string $dayLastOut here has no model to ask.
                'auto_checkout' => $day['auto_checkout'] ?? false,
                'ot_hours' => round($dayOtMinutes / 60, 1),
                'gross_hours' => $dayHours['gross'],
                'effective_hours' => $dayHours['effective'],
                'missing_out' => $dayHours['missing_out'],
            ];
        }

        // Round 4 (Market: attendance calendar grid) - the full current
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
                // Item 29: a missing past/today day must NEVER default
                // to 'Absent' - derive it (Weekend / Holiday / '-'
                // unknown) instead of inventing an absence.
                $dayKind = WorkSchedule::dayKind($myEmployee, $d, $monthHolidays);
                $fallbackStatus = $dayKind === 'off' ? 'Weekend'
                    : ($dayKind === 'holiday' ? 'Holiday' : '-');
                $calendarDays[] = $daysByDate[$key] ?? [
                    'date' => $key,
                    'status' => $fallbackStatus,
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

    // Item 25: dayHours() lived here AND in ReportController
    // (verbatim copies that drifted). The single implementation is
    // now App\Services\DayHours::calculate() - see mySummary() above.

    /**
     * Round 4 (Market: exceptions queue) - today's exceptions for
     * Admin + HR, derived ONLY from records already on file. Called
     * by adminDashboard() and hrDashboard() only - department
     * managers never reach this (their dashboard has no exceptions
     * section and this method is never called for them).
     *
     * Categories, in display order (Item 26: pending decisions
     * first, 5 per category, 20 total - the old no-punch-first order
     * starved the queue on busy mornings):
     *  1. Pending punch-correction requests (status 'pending').
     *  2. Pending leaves awaiting a decision (status 'pending').
     *  3. No punch yet today (har employee ka APNA working day
     *     only: us ka off day / holiday nahi) - active, not on
     *     approved leave, and only AFTER the employee's shift
     *     start + grace (Item 27).
     *  4. Late arrivals - first In after the employee's shift late
     *     time + grace (same isLate() rule as todayStats()).
     *  5. Missing Out - last punch today is an In, and now is past
     *     the shift's earliest exit (min_exit_time, else end_time);
     *     night shifts are skipped (their Out is tomorrow morning).
     *  6. Low leave balance - any type under 3 days left (same
     *     threshold as the HR "Balances running low" list), active
     *     employees only (Item 4).
     *
     * Each item: ['type', 'employee' (?Employee), 'detail',
     * 'url'] - the url is the real record/list the item belongs
     * to. Returns ['items' => Collection (first 20), 'total' => int
     * (uncapped count)]. Empty list = nothing exceptional.
     */
    protected function exceptionsFor($activeEmployees, $todayPunches, Carbon $today, $shift, ?array $onLeaveIds = null, $lowBalanceRows = null): array
    {
        // Item 26: per-category buckets, capped at 5 each and merged
        // with PENDING DECISIONS FIRST - the old code appended
        // no-punch/late first and sliced the first 20, so a busy
        // morning filled every slot with no-punch rows and no pending
        // leave/correction ever appeared. Item 27: "No punch" is only
        // flagged after that employee's shift start (+ grace) - never
        // early morning, and never for night-shift staff before their
        // evening shift. Item 4: the low-balance scan excludes
        // inactive (left) employees (their balances are history).
        $todayStr = $today->toDateString();
        // Round 5 fix (Technical P2-5): the caller (admin/HR dashboard)
        // already queried the on-leave ids once - reuse them instead of
        // running the identical query a third time per page load.
        $onLeaveIds = $onLeaveIds ?? Leave::whereIn('status', ['approved', 'head_approved'])
            ->where('from_date', '<=', $todayStr)
            ->where('to_date', '>=', $todayStr)
            ->pluck('employee_id')
            ->all();
        $byCode = $todayPunches->groupBy('employee_id');
        // Reliability (Team 6, 2026-12-12): employees ko code se ek
        // dafa index kar lo aur leave ids hash set mein rakho. Pehle
        // har punch group ke liye firstWhere poori employees list
        // scan karta tha. Yeh sirf lookup tez karta hai, exception
        // ka rule ya order NAHI badalta.
        $employeesByCode = $activeEmployees->keyBy('employee_id');
        $onLeaveSet = array_flip(array_map('intval', $onLeaveIds));
        $noPunch = []; $late = []; $missingOut = []; $corrections = []; $pendingLeaves = []; $lowBalance = [];

        // Q9 (security audit 2026-12-08): aaj ki holidays EK dafa lo
        // aur neeche pass karo - warna isWorkingDay() har employee
        // par alag Holiday query chalata hai (N+1).
        $todayHolidays = Holiday::datesBetween($todayStr, $todayStr);

        // 1. No punch yet today (har employee ka APNA working day,
        // after shift start).
        foreach ($activeEmployees as $e) {
            // Aaj is employee ka working day nahi (off day / holiday /
            // joining se pehle) to "No punch" nahi banta.
            if (! WorkSchedule::isWorkingDay($e, $today, $todayHolidays)) {
                continue;
            }
            if ($byCode->has($e->employee_id) || isset($onLeaveSet[(int) $e->id])) {
                continue;
            }
            $empShift = $e->shift ?? $shift;
            // Item 27: shift start (+ grace) must have passed.
            // No shift on file => 09:00 fallback for the gate only
            // (never an invented shift for late/OT judgement).
            $startTime = $empShift?->start_time ?? '09:00';
            $startAt = $today->copy()->setTimeFromTimeString($startTime)
                ->addMinutes((int) ($empShift?->grace_minutes ?? 0));
            if (Carbon::now()->lt($startAt)) {
                continue;
            }
            $noPunch[] = [
                'type' => 'No punch',
                'employee' => $e,
                'detail' => 'No punch yet today and not on approved leave.',
                'url' => route('employees.show', $e),
            ];
        }

        // 2. Late arrivals + 3. Missing Out.
        foreach ($byCode as $code => $dayPunches) {
            $employee = $employeesByCode->get($code);
            if (! $employee) {
                continue;
            }
            $empShift = $employee->shift ?? $shift;
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $last = $dayPunches->sortBy('punch_time')->last();
            $punchesUrl = route('punches.index', ['employee_id' => $code, 'date' => $todayStr]);
            if ($firstIn && $this->isLate($firstIn->punch_time, $empShift, $today)) {
                // H-9: "kitne minute late" wahi threshold se jo
                // isLate() ne use kiya (shift-day anchored) - punch
                // ki apni date par lagane se 00:30 wala In ~20 ghante
                // late dikhta.
                $lateAt = WorkSchedule::lateThreshold($empShift, $today) ?? Carbon::parse($firstIn->punch_time)->copy()
                    ->setTimeFromTimeString($empShift->late_time)
                    ->addMinutes((int) ($empShift->grace_minutes ?? 0));
                $mins = $lateAt->diffInMinutes(Carbon::parse($firstIn->punch_time));
                $late[] = [
                    'type' => 'Late',
                    'employee' => $employee,
                    'detail' => 'First in '.Carbon::parse($firstIn->punch_time)->format('h:i A').' - '.$mins.' min late.',
                    'url' => $punchesUrl,
                ];
            }
            if ($last && $last->punch_type === 'in' && ! ($empShift?->is_night_shift ?? false)) {
                $minExit = $empShift?->min_exit_time ?? $empShift?->end_time;
                if ($minExit && Carbon::now()->gte($today->copy()->setTimeFromTimeString($minExit))) {
                    $missingOut[] = [
                        'type' => 'Missing Out',
                        'employee' => $employee,
                        'detail' => 'Checked in at '.Carbon::parse($last->punch_time)->format('h:i A').' - no check-out yet, after earliest exit '.Carbon::parse($minExit)->format('H:i').'.',
                        'url' => $punchesUrl,
                    ];
                }
            }
        }

        // 4. Pending punch-correction requests.
        foreach (PunchCorrectionRequest::with('employee')->where('status', 'pending')->orderByDesc('date')->take(5)->get() as $r) {
            $corrections[] = [
                'type' => 'Punch correction',
                'employee' => $r->employee,
                'detail' => 'Correction requested for '.Carbon::parse($r->date)->format('d M Y').' - claimed In '.($r->claimed_in ? $r->claimed_in->format('H:i') : '-').', Out '.($r->claimed_out ? $r->claimed_out->format('H:i') : '-').'.',
                'url' => route('punch-corrections.index', ['status' => 'pending']),
            ];
        }

        // 5. Pending leaves awaiting a decision.
        foreach (Leave::with('employee.user')->where('status', 'pending')->latest()->take(5)->get() as $l) {
            $pendingLeaves[] = [
                'type' => 'Pending leave',
                'employee' => $l->employee,
                'detail' => ucfirst($l->type).' leave, '.Carbon::parse($l->from_date)->format('d M Y').' – '.Carbon::parse($l->to_date)->format('d M Y').' - awaiting decision.',
                'url' => route('leaves.index', ['status' => 'pending']),
            ];
        }

        // 6. Low leave balance (under 3 days left, any type) - active
        // employees only (item 4).
        // Round 5 fix (Team 2 P2-16 / Technical P2-5): the old code ran
        // a SECOND full-year balance scan here, identical to the HR
        // dashboard's own lowBalances scan above - same rows, twice per
        // load. Filtered in the DB now (remaining < 3) and capped at 200
        // rows; the queue only ever shows 5 of this category anyway.
        // Master Report 7 (Technical P1-6): the HR dashboard STILL ran
        // this same query twice per render - its own lowBalances scan
        // (limit 50) plus this one (limit 200). The caller may now pass
        // its already-fetched rows in ($lowBalanceRows, grouped by
        // employee_id, same shape); only the admin path (no caller rows)
        // queries here.
        $lowBalanceGroups = $lowBalanceRows
            ?? LeaveBalance::with('employee')->where('year', $today->year)->whereHas('employee', fn ($q) => $q->where('is_active', true))->whereRaw('entitled - used < 3')->where('entitled', '>', 0)->limit(200)->get()->groupBy('employee_id');
        foreach ($lowBalanceGroups as $rows) {
            foreach ($rows as $b) {
                if ($b->remaining() < 3 && $b->entitled > 0) {
                    $lowBalance[] = [
                        'type' => 'Low balance',
                        'employee' => $b->employee,
                        'detail' => ucfirst($b->type).' leave: '.$b->remaining().' of '.$b->entitled.' days left.',
                        'url' => route('leave-balances.index'),
                    ];
                }
            }
        }

        // Item 26: pending decisions first, 5 per category, 20 total.
        $ordered = array_merge(
            array_slice($corrections, 0, 5),
            array_slice($pendingLeaves, 0, 5),
            array_slice($noPunch, 0, 5),
            array_slice($late, 0, 5),
            array_slice($missingOut, 0, 5),
            array_slice($lowBalance, 0, 5)
        );
        $total = count($corrections) + count($pendingLeaves) + count($noPunch) + count($late) + count($missingOut) + count($lowBalance);

        return [
            'items' => collect(array_slice($ordered, 0, 20)),
            'total' => $total,
        ];
    }

    /**
     * Today's attendance over ALL active employees (Zoho "daily
     * attendance status" pattern): present / late / early out /
     * on leave / absent. Absent = active employees jin ke liye aaj
     * working day hai, minus present, minus on leave (WorkSchedule).
     * Present = has an 'in' punch today (an out-only day is not
     * present - Panel Round 2, P1 #4). Early out (Panel Round 2,
     * P1 #2) is counted here for the first time.
     */
    protected function todayStats($todayPunches, $activeEmployees, Carbon $today, $defaultShift, ?array $departmentEmployeeIds = null, ?array $onLeaveIds = null): array
    {
        $lateCount = 0;
        $earlyOutCount = 0;
        $presentIds = collect();

        // Item 31: on-leave employee ids FIRST - an employee on
        // approved leave who also punched in must NOT be double-
        // counted (leave takes precedence for the absent count; the
        // punch itself is still shown in the in/out counts below).
        // Round 5 fix (Technical P2-5): the caller passes the ids it
        // already queried once - only query here when none were passed.
        $onLeaveIds = $onLeaveIds ?? Leave::whereIn('status', ['approved', 'head_approved'])
            ->when($departmentEmployeeIds !== null, fn ($q) => $q->whereIn('employee_id', $departmentEmployeeIds))
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->pluck('employee_id')
            ->all();
        // On-leave KPI: sirf woh employees jin ke liye aaj working day
        // hai (off day / holiday par leave ka din count nahi hota).
        // Jo id active list mein nahi (masalan inactive employee) us
        // ka purana hisaab rehta hai - count hoti hai.
        // Q9 (security audit 2026-12-08): aaj ki holidays EK dafa lo
        // aur neeche pass karo - warna isWorkingDay() har employee
        // par alag Holiday query chalata hai (N+1).
        $todayHolidays = Holiday::datesBetween($today->toDateString(), $today->toDateString());
        // Reliability (Team 6, 2026-12-12): employees ko id aur code
        // dono se index kar lo, leave ids hash set mein. Pehle har
        // punch group aur har leave id ke liye firstWhere poori list
        // scan karta tha, aur absent wala loop har employee par do
        // in_array scan chalata tha. Counts wahi rehte hain, sirf
        // lookup tez hai. Yeh koi count NAHI badalta.
        $employeesById = $activeEmployees->keyBy('id');
        $employeesByCode = $activeEmployees->keyBy('employee_id');
        $onLeaveSet = array_flip(array_map('intval', $onLeaveIds));
        $onLeaveCount = collect(array_unique($onLeaveIds))->filter(function ($id) use ($employeesById, $today, $todayHolidays) {
            $emp = $employeesById->get((int) $id);
            if (! $emp) {
                return true;
            }

            return WorkSchedule::isWorkingDay($emp, $today, $todayHolidays);
        })->count();

        foreach ($todayPunches->groupBy('employee_id') as $empCode => $dayPunches) {
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            if (! $firstIn) {
                continue;
            }
            $employee = $employeesByCode->get($empCode);
            // Item 31: on-leave + punched => counted as on leave,
            // not as present (and not late / early-out either).
            if ($employee && isset($onLeaveSet[(int) $employee->id])) {
                continue;
            }
            $presentIds->push($empCode);
            $shift = $employee?->shift ?? $defaultShift;
            if ($this->isLate($firstIn?->punch_time, $shift, $today)) {
                $lateCount++;
            }
            if ($this->isEarlyOut($lastOut?->punch_time, $shift, $today)) {
                $earlyOutCount++;
            }
        }

        $present = $presentIds->unique()->count();
        // Absent - schedule-aware: sirf ACTIVE employees jin ke liye
        // aaj working day hai, jin ka koi in-punch nahi aur jo leave
        // par nahi (off day / holiday / joining se pehle kabhi absent
        // nahi). Weekend-work punch present mein hi rehta hai.
        $absent = 0;
        $presentCodeSet = array_flip($presentIds->unique()->values()->all());
        foreach ($activeEmployees as $employee) {
            if (! WorkSchedule::isWorkingDay($employee, $today, $todayHolidays)) {
                continue;
            }
            if (isset($onLeaveSet[(int) $employee->id])) {
                continue;
            }
            if (isset($presentCodeSet[$employee->employee_id])) {
                continue;
            }
            $absent++;
        }

        // HR Fix (Team A): the collection may include tomorrow's
        // pre-noon Out punches (night-shift pairing) - the in/out/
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
            // (migration 210100) - counted separately so the admin
            // dashboard's source line still adds up to today's total.
            'manual' => $todayOnly->where('source', 'manual')->count(),
            'correction' => $todayOnly->where('source', 'correction')->count(),
            // Auto check-out (Haroon, 2026-12-04): 'auto' check-outs
            // counted separately so the source line still adds up to
            // today's total - never mixed into biometric.
            'auto' => $todayOnly->where('source', 'auto')->count(),
        ];
    }

    /**
     * True when a first-in time is after the shift's late_time + grace.
     * Employee fix (2026-12-03): the late threshold is built on the
     * PUNCH's own date - the old code parsed late_time bare, which is
     * always today, so a late first-in on any past day compared
     * against today's threshold and late_days was ~always 0.
     * H-9 (2026-12-07): $shiftDay milay to late_time us shift-day
     * par anchor hota hai (night shift: 00:30 wala In pichli shaam
     * 20:00 shift ke liye Late hai). Na milay to purana hisaab.
     */
    protected function isLate($firstIn, $shift, Carbon|string|null $shiftDay = null): bool
    {
        // Rule WorkSchedule mein hai - ye sirf delegation hai.
        return WorkSchedule::isLate($firstIn, $shift, $shiftDay);
    }

    /**
     * Night-shift day key (HR Fix, Team A) - the rule, in one place.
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
        // Rule WorkSchedule mein hai - ye sirf delegation hai.
        return WorkSchedule::shiftDayKey($punch, $shift);
    }

    /**
     * Kya is shift-day ka waqt khatam ho chuka hai? Day shift: usi
     * date ke end_time par; night shift: AGLE din ke end_time par
     * (20:00-04:00 shift-day kal subah 04:00 khatam hota hai, aaj
     * subah 04:00 par nahi - warna night staff subah 10 baje hi
     * 'Absent' dikhta, jabke uski shift raat 20:00 se shuru hoti
     * hai). Koi shift/end_time na ho to sirf guzra hua calendar din
     * ended mana jata hai. Same rule as
     * EmployeeController::recordShiftDayEnded() (E-1 fix, 956decad).
     */
    protected function myShiftDayEnded(Carbon $date, $shift): bool
    {
        $end = WorkSchedule::shiftDayEnd($date, $shift);
        if ($end === null) {
            return ! $date->copy()->startOfDay()->isSameDay(Carbon::today());
        }

        return Carbon::now()->gte($end);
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
        // Round 5 fix (Technical P1-3): index-usable range for tomorrow's
        // pre-noon Outs, not whereDate() + whereTime() - see adminDashboard().
        $nextDay = $today->copy()->addDay();
        $tomorrowOuts = AttendancePunch::whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
            ->where('punch_type', 'out')
            ->whereHas('employee.shift', fn ($q) => $q->where('is_night_shift', true))
            ->orderBy('punch_time')
            ->get();

        return $todayPunches->merge($tomorrowOuts);
    }

    /** True when a last-out time is before the shift's min exit time. */
    protected function isEarlyOut($lastOut, $shift, $shiftDay = null): bool
    {
        // Rule WorkSchedule mein hai - ye sirf delegation hai.
        // $shiftDay milay to night-shift min_exit us shift-day ki
        // timeline par lagta hai (WorkSchedule::isEarlyOut).
        return WorkSchedule::isEarlyOut($lastOut, $shift, $shiftDay);
    }
}
