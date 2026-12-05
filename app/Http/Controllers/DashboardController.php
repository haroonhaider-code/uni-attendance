<?php
// Yeh file /dashboard route ko handle karti hai — aik route, paanch role dashboards (admin, HR, department manager, IT, employee); har role ko sirf wohi data milta hai jo us ke kaam ko chahiye, aur har number yahan date-scoped query se aata hai.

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * DashboardController — aik route (/dashboard), paanch dashboards — controller
 * login ke effective role ke hisaab se dispatch karta hai, aur har role ki
 * query set mein sirf wohi hota hai jo us role ke kaam ko chahiye (RBAC).
 *
 *   admin / super_admin -> dashboard.blade.php      (sab kuch)
 *   hr                   -> dashboard-hr.blade.php  (attendance, leaves,
 *                                                    reports/payroll view)
 *   department_manager   -> dashboard-department-manager.blade.php
 *                          (apni view, "Department Manager" heading —
 *                          kabhi HR dashboard nahi; har query sirf
 *                          manager ki APNI department tak scoped)
 *   it                   -> dashboard-it.blade.php  (devices, backup,
 *                                                    system health)
 *   employee             -> dashboard-employee.blade.php (sirf apna record)
 *
 * Har dashboard ka har number yahan date-scoped query se aata hai. Views
 * khud koi counting nahi karte aur koi number invent nahi karte. Khaas tor
 * par admin view $todayStats (is controller) use karti hai — v4 view use
 * ignore kar ke "today" kisi bhi date ke aakhri 10 punches se dobara nikalti
 * thi; woh theek hai: donut/KPIs $todayStats parhte hain.
 */
class DashboardController extends Controller
{
    /**
     * /dashboard — login ke effective role ke hisaab se sahi dashboard par
     * bhejta hai: admin, HR, department manager (apni view), IT, ya employee
     * (sirf apna record). Department manager kabhi admin ya employee dashboard
     * par nahi jata.
     */
    public function index()
    {
        $today = Carbon::today();
        $user = auth()->user();
        $role = $user?->effectiveRole() ?? 'employee';

        return match ($role) {
            'admin', 'super_admin' => $this->adminDashboard($user, $today),
            'hr' => $this->hrDashboard($user, $today),
        // Department Manager (2026-12-03): us ki APNI dispatch arm — admin
        // dashboard ya plain employee dashboard par fall through kabhi nahi.
            'department_manager' => $this->departmentManagerDashboard($user, $today),
            'it' => $this->itDashboard($user, $today),
            default => $this->employeeDashboard($user, $today),
        };
    }

    /**
     * The acting user's linked employee id, read FRESH from the
     * database — same resolver as LeaveController::actorEmployeeId()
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

        return $email
            ? (int) (Employee::where('email', $email)->value('id') ?? 0)
            : 0;
    }

    // ADMIN — sab kuch (attendance summary, device status, approved/rejected/
    // pending requests, real-time punches — plus daily-status pie aur
    // early/late report).
    /**
     * Admin dashboard — sab kuch: aaj ki stats, who-is-in-now, no-punch list,
     * pending aur head-approved leaves, aaj leave par, 7-din trend, first/last,
     * department counts, devices, exceptions queue aur admin ka apna summary.
     * Koi silent Shift::first() fallback nahi — $shift null hota hai.
     */
    protected function adminDashboard($user, Carbon $today)
    {
        // Item 11: chhup kar Shift::first() fallback nahi — jis employee ki koi
        // shift nahi, us ki koi shift NAHI hai (late/early-out un ke liye judge
        // nahi hote). View ko saari shifts $shifts ke tor par milti hain aur
        // woh unhein list karti hai; $shift null hai, kabhi "the" campus shift nahi.
        $shift = null;
        $shifts = Shift::orderBy('name')->get();
        // with('shift') ke saath — todayStats() har employee ki shift parhta hai;
        // is ke baghair har employee par aik query hoti (N+1).
        $activeEmployees = Employee::with('shift')->where('is_active', true)->get();

        // Who-is-in-now $pp->employee?->photoUrl() call karta hai, jo linked
        // login par fallback karta hai — 'user' eager-load karo.
        $todayPunches = AttendancePunch::with('employee.user')
            // whereDate('punch_time') date(punch_time) = ? bana deta hai, is liye
            // punch_time index kabhi use nahi hota aur har dashboard load poori
            // table dobara scan karta hai. Din ki range whereBetween se index use
            // kar sakti hai (ReportController::compute() wala pattern).
            ->whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get();

        // Active employees jin ka aaj koi punch nahi aur jo approved leave par
        // nahi hain. Purana code har employee par aik Leave::exists() query
        // chalata tha (N+1). Aaj ko cover karne wale approved-leave employee ids
        // ab AIK dafa fetch hote hain aur memory mein check hote hain.
        // Yeh list ab todayStats()/exceptionsFor() se PEHLE compute hoti hai aur
        // pass ki jati hai — dono wohi on-leave query andar dobara chalate the,
        // is liye aik admin load aik hi sawal teen dafa poochta tha.
        $onLeaveEmployeeIds = Leave::where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->pluck('employee_id')
            ->all();
        $todayStats = $this->todayStats($this->todayStatsPunches($todayPunches, $today), $activeEmployees, $today, $shift, null, $onLeaveEmployeeIds);

        // Who is in now: har employee ka aaj ka aakhri punch 'in' hai.
        $inNow = $todayPunches->groupBy('employee_id')
            ->map(fn ($dayPunches) => $dayPunches->sortBy('punch_time')->last())
            ->filter(fn ($last) => $last->punch_type === 'in')
            ->sortBy(fn ($p) => $p->punch_time)
            ->values();

        // (Aaj ko cover karne wale approved-leave ids oopar aik dafa fetch hue
        // aur todayStats()/exceptionsFor() dobara use karte hain.)
        $noPunchToday = $activeEmployees->filter(function ($e) use ($todayPunches, $onLeaveEmployeeIds) {
            if ($todayPunches->contains('employee_id', $e->employee_id)) {
                return false;
            }

            return ! in_array($e->id, $onLeaveEmployeeIds, false);
        })->values();

        $pendingLeaves = Leave::with('employee.user')
            ->where('status', 'pending')
            ->latest()
            ->take(10)
            ->get();

        // Two-step approval (2026-12-04): leaves jinhein Department Head approve
        // kar chuka hai, HR/admin ki final approval ka wait hai. ALAG queue ke
        // tor par dikhai jati hain, pending mein mix kabhi nahi.
        $headApprovedLeaves = Leave::with(['employee.user', 'decidedBy'])
            ->where('status', 'head_approved')
            ->latest()
            ->take(10)
            ->get();

        $onLeaveToday = Leave::with('employee.user')
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->orderBy('from_date')
            ->get();

        // Aakhri 7 din, date-scoped. Har din aik row: in / out / total. Jin
        // dinon mein koi punch nahi, woh 0 ke tor par shamil hain.
        $weekByDate = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i)->toDateString();
            $weekByDate[$d] = ['in' => 0, 'out' => 0, 'total' => 0];
        }
        foreach (AttendancePunch::whereBetween('punch_time', [$today->copy()->subDays(6)->startOfDay(), $today->copy()->endOfDay()])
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

        // AAJ ki first in / last out har employee ke liye, naam ke saath
        // ("First & Last Access" pattern).
        $firstLast = $todayPunches->groupBy('employee_id')->map(function ($dayPunches) {
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();

            return [
                'employee' => $firstIn?->employee ?? $lastOut?->employee,
                'first_in' => $firstIn?->punch_time,
                'last_out' => $lastOut?->punch_time,
                // Auto check-out (Haroon, 2026-12-04): TRUE jab employee ki aakhri
                // out shift end par system-generated ho — tile ko yeh kehna
                // chahiye, use fingerprint time ke tor par kabhi nahi dikhana.
                'last_out_auto' => $lastOut?->isAutoCheckout() ?? false,
            ];
        })->sortBy(fn ($row) => $row['employee']?->name ?? '')->values();

        $myEmployee = $user?->employee;
        $summary = $myEmployee ? $this->mySummary($myEmployee, $today, $shift) : null;

        // Live-test perf note (2026-12-04, dashboard ~58s): purana byDept block
        // mapWithKeys ke andar har department par aik Department::find() query
        // chalata tha (N+1). Department ke naam yahan aik dafa load hote hain.
        // 58s ka spike "koi code cause nahi" nahi tha: aik admin load ~30
        // sequential statements bhejta tha, kai full scans (neeche wale
        // whereDate() filters punch_time index kabhi use nahi karte the), aur
        // har statement 5s SQLite busy_timeout tak wait kar sakti thi — kisi
        // writer ke peeche (session/cache writes usi SQLite file par hain, aur
        // php artisan serve single-threaded hai, is liye CSS/JS/favicon wali
        // lines mein bhi wahi ~58s nazar aata tha, page request ke peeche queue
        // mein). Is round mein: date filters index-use karne wali whereBetween
        // ranges hain, aur on-leave ids aik dafa query kar ke todayStats()/
        // exceptionsFor() ko pass kiye jate hain, teen dafa ke bajaye. Haroon
        // ke laptop par aik `serve` process se dobara measure karo, bina
        // concurrent writer; university server par PostgreSQL se is qisam ka
        // masla khatam ho jata hai.
        $departmentNames = Department::pluck('name', 'id');

        // Device Offline Alert (2026-12-04): devices jin ka aakhri contact un
        // ke threshold se purana hai — sirf last_seen_at se, kabhi ping nahi.
        // Chhoti table hai, is liye filter pehle se load hue columns par PHP
        // mein chalta hai.
        $offlineDevices = Device::where('is_active', true)->whereNotNull('last_seen_at')->get()->filter(fn (Device $d) => $d->isOffline())->values();

        return view('dashboard', [
            'today' => $today,
            'shift' => $shift,
            // Har shift jo campus par hai, "Shifts on campus" card ke liye.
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
            // "Employees by department" sirf ACTIVE staff ginta hai, bilkul
            // paas wali KPI strip ki tarah — purana code SAARE employees ginta
            // tha (inactive sameet), is liye aik hi page par do totals
            // disagree karte the.
            // Grouped COUNT query hai, har active employee ka unbounded get()
            // nahi sirf unhein department se ginne ke liye.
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
            // Employees table $e->photoUrl() call karti hai, jo linked login par
            // fallback karta hai — 'user' eager-load karo.
            'employees' => Employee::with(['department', 'shift', 'user'])->latest()->take(10)->get(),
            'leaves' => Leave::with('employee.user')->latest()->take(10)->get(),
            'punches' => AttendancePunch::with('employee.user')->latest('punch_time')->take(10)->get(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'month' => $today->format('Y-m'),
            // Exceptions queue — Admin + HR sirf; department managers kabhi nahi,
            // woh apna dashboard use karte hain.
            'exceptions' => $this->exceptionsFor($activeEmployees, $todayPunches, $today, $shift, $onLeaveEmployeeIds),
            // Admin dashboard pehle unlinked admin ko kabhi warn nahi karta tha
            // (har doosra dashboard karta hai) — admin ki apni attendance seedha
            // nazar hi nahi aati thi, bina kisi wajah.
            'noLinkedEmployee' => ! $myEmployee,
            // Self-decision checks in the view (Approve buttons on your
            // own leave) use this — linked id, else the email-matched
            // employee record — never the raw users.employee_id.
            'actorEmployeeId' => $this->actorEmployeeId(),
            // Data-freshness stamp: page kab render hua aur file par sab se taaza
            // punch — har dashboard par hero ke neeche dikhta hai, yahan pehle
            // se load hue data se.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => AttendancePunch::orderByDesc('punch_time')->first()?->punch_time,
        ]);
    }

    // HR — attendance, leaves, reports/payroll view (approvals pehle, phir kaun
    // off hai, phir balances). Koi devices nahi, koi departments/shifts
    // management nahi, koi audit log nahi, koi employee create/edit/delete nahi.
    /**
     * HR dashboard — attendance, leaves, reports/payroll view: approvals
     * pehle, phir kaun off hai, phir low balances. Koi devices nahi, koi
     * departments/shifts management nahi, koi audit log nahi, koi employee
     * create/edit/delete nahi.
     */
    protected function hrDashboard($user, Carbon $today)
    {
        // Item 11: chhup kar Shift::first() fallback nahi (dekhein adminDashboard).
        $shift = null;
        // with('shift') ke saath — admin dashboard wali N+1.
        $activeEmployees = Employee::with('shift')->where('is_active', true)->get();

        $todayPunches = AttendancePunch::with('employee.user')
            // Index-use karne wali din ki range, whereDate() nahi — dekhein
            // adminDashboard().
            ->whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get();

        $pendingLeaves = Leave::with('employee.user')
            ->where('status', 'pending')
            ->latest()
            ->take(10)
            ->get();

        // Two-step approval (2026-12-04): leaves jinhein Department Head approve
        // kar chuka hai, HR ki final approval ka wait hai. ALAG queue ke tor par
        // dikhai jati hain, pending mein mix kabhi nahi.
        $headApprovedLeaves = Leave::with(['employee.user', 'decidedBy'])
            ->where('status', 'head_approved')
            ->latest()
            ->take(10)
            ->get();

        $onLeaveToday = Leave::with('employee.user')
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->orderBy('from_date')
            ->get();

        // Balances kam ho rahe hain (kisi bhi type mein 3 din se kam bacha) — HR
        // ki action list, poora payroll dump nahi.
        // Purana code poore saal ke balances get()->groupBy() se load kar ke PHP
        // mein filter karta tha — ab bounded hai: DB khud remaining < 3 filter
        // karta hai (remaining() = entitled - used), 50 rows par capped; view
        // sirf pehle 10 dikhata hai.
        $lowBalances = [];
        // Inactive (ja chuke) employees exclude hain — un ke balances history
        // hain, live "low balance" action item nahi.
        // Yeh query pehle har HR render par DO dafa chalti thi — aik dafa yahan
        // (limit 50) aur aik dafa exceptionsFor() ke andar (limit 200). Grouped
        // rows ab aik dafa fetch hoti hain aur neeche exceptionsFor() ko pass ki
        // jati hain (wahi pattern jo $hrOnLeaveIds ka hai).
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

        // On-leave ids aik dafa, todayStats()/exceptionsFor() ko pass kiye gaye —
        // dekhein adminDashboard().
        $hrOnLeaveIds = Leave::where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->pluck('employee_id')
            ->all();

        return view('dashboard-hr', [
            'today' => $today,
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
            // own leave) use this — linked id, else the email-matched
            // employee record — never the raw users.employee_id.
            'actorEmployeeId' => $this->actorEmployeeId(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'myEmployee' => $myEmployee,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            'month' => $today->format('Y-m'),
            // Exceptions queue — admin wala builder; department managers is view
            // tak kabhi nahi pahunchte.
            'exceptions' => $this->exceptionsFor($activeEmployees, $todayPunches, $today, $shift, $hrOnLeaveIds, $lowBalanceRows),
            // Data-freshness stamp — dekhein adminDashboard.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => $todayPunches->sortBy('punch_time')->last()?->punch_time,
        ]);
    }

    // DEPARTMENT MANAGER — us ki APNI dashboard-department-manager view (v7,
    // 2026-12-03; pehle HR view reuse hoti thi), har number sirf manager ki
    // APNI department tak scoped: today stats, pending leaves, kaun leave par
    // hai, low balances. Kisi doosri department ke employees, punches ya leaves
    // kahin nazar nahi aate — todayStats() ke on-leave count aur night-shift
    // kal-wali-Out merge sameet (dono department codes/ids se filter hote hain).
    // Unlinked manager (koi department nahi) ko khaali department dikhta hai.
    /**
     * Department manager dashboard — us ki APNI view, har number sirf us ki
     * apni department tak scoped: today stats, pending leaves, kaun leave par
     * hai, low balances. Kisi doosri department ka kuch nazar nahi aata.
     * Unlinked manager ko khaali department dikhta hai.
     */
    protected function departmentManagerDashboard($user, Carbon $today)
    {
        // Item 11: chhup kar Shift::first() fallback nahi (dekhein adminDashboard).
        $shift = null;
        $managedDepartmentId = $user->managedDepartmentId();
        $activeEmployees = Employee::with('shift')->where('is_active', true)
            ->when($managedDepartmentId !== null, fn ($q) => $q->where('department_id', $managedDepartmentId))
            ->when($managedDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->get();
        $deptEmployeeIds = $activeEmployees->pluck('id')->all();
        $deptEmployeeCodes = $activeEmployees->pluck('employee_id')->all();

        $todayPunches = AttendancePunch::with('employee.user')
            // Index-use karne wali din ki range, whereDate() nahi — dekhein
            // adminDashboard().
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
            ->where('status', 'approved')
            ->whereIn('employee_id', $deptEmployeeIds)
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->orderBy('from_date')
            ->get();

        // Balances kam ho rahe hain (kisi bhi type mein 3 din se kam bacha) —
        // sirf apni department.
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

        // Night-shift pairing, is department tak wapas filter kar ke:
        // todayStatsPunches() kal ki pre-noon Out punches SAB night-shift
        // employees ki merge karta hai, is liye doosri departments ki outs
        // ginne se pehle drop karni hoti hain (todayStats() present isi
        // collection se ginta hai).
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
            // Self-decision checks in the view (Approve buttons on your
            // own leave, and the leave-reason redaction) use this —
            // linked id, else the email-matched employee record —
            // never the raw users.employee_id.
            'actorEmployeeId' => $this->actorEmployeeId(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'myEmployee' => $myEmployee,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            'month' => $today->format('Y-m'),
            'managedDepartment' => $managedDepartmentId ? Department::find($managedDepartmentId) : null,
            'isDepartmentManager' => true,
            // Data-freshness stamp — dekhein adminDashboard.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => $todayPunches->sortBy('punch_time')->last()?->punch_time,
        ]);
    }

    // IT — sirf devices, backup, system health. Device records ke ilawa koi
    // employee naam nahi, koi leaves nahi, koi reports/payroll nahi, kisi
    // doosre staff ki attendance nahi. IT wala phir bhi apna TODAY record
    // dekhta hai (My Today strip).
    /**
     * IT dashboard — sirf devices, backup aur system health. Device records
     * ke ilawa koi employee naam nahi, koi leaves nahi, koi reports/payroll
     * nahi. IT wala phir bhi apna TODAY record aur apne balances dekhta hai.
     */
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
            // AIK Device query, list, counts aur connection breakdown ke liye
            // dobara use hoti hai (pehle do full get() loads + teen count
            // queries thin).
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
            // self-decision checks, if any are added, must use this —
            // linked id, else the email-matched employee record —
            // never the raw users.employee_id).
            'actorEmployeeId' => $this->actorEmployeeId(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            // Apne leave balances, HR aur DM dashboards jaisi — IT dashboard
            // pehle na myEmployee pass karta tha na myBalances, is liye IT user
            // ke apne balances sirf Leaves page se milte the.
            'myEmployee' => $myEmployee,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            // Data-freshness stamp — dekhein adminDashboard. IT apne koi punches
            // load nahi karta, is liye file par sab se taaza punch yahan parha
            // jata hai (aik indexed query, maujooda data hi).
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => AttendancePunch::orderByDesc('punch_time')->first()?->punch_time,
        ]);
    }

    // EMPLOYEE — sirf apna record. Yahan koi admin query chalti hi nahi.
    /**
     * Employee dashboard — sirf apna record: My Today, My Month, apne balances,
     * apni leaves aur apne aakhri 10 punches. Yahan koi admin query chalti hi nahi.
     */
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
            // Passed for consistency with the other dashboards (the
            // employee dashboard shows no Approve buttons, but any
            // self-decision check must use this — linked id, else the
            // email-matched employee record — never the raw
            // users.employee_id).
            'actorEmployeeId' => $this->actorEmployeeId(),
            'myToday' => $summary['myToday'] ?? null,
            'myMonth' => $summary['myMonth'] ?? null,
            'myBalances' => $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $today->year) : collect(),
            'myLeaves' => $myEmployee
                ? Leave::with('decidedBy')->where('employee_id', $myEmployee->id)->latest()->take(10)->get()
                : collect(),
            'myPunches' => $myPunches,
            // Data-freshness stamp — dekhein adminDashboard.
            'dataAsOf' => Carbon::now()->format('H:i'),
            'latestPunchAt' => $myPunches->first()?->punch_time,
        ]);
    }

    /**
     * Aik employee ki apni summary — My Today / My Month ka ONLY source.
     * Sirf us employee ke apne punches aur leaves query karta hai.
     * Sirf "out" punch wala din (bina "in" ke) present din NAHI hai —
     * present dinon ke liye 'in' punch chahiye. My Today early_out (aakhri
     * out, shift ki min exit se pehle) aur missing_out (in hai, out abhi
     * nahi) bhi batata hai.
     */
    protected function mySummary(Employee $myEmployee, Carbon $today, $defaultShift = null): array
    {
        // Item 11: chhup kar Shift::first() fallback nahi — null ka matlab hai
        // "koi shift assign nahi", aur late/early-out judge nahi hote.
        $defaultShift = $defaultShift ?? null;
        $shift = $myEmployee->shift ?? $defaultShift;

        // Night shift: aaj ki shift kal subah ki Out punch par khatam ho sakti
        // hai — kal ki pre-noon Out punches bhi lo, taa ke My Today aakhri out
        // dikhaye, missing_out ke bajaye.
        $mine = AttendancePunch::where('employee_id', $myEmployee->employee_id)
            ->where(function ($q) use ($today, $shift) {
                // Index-use karne wali din ki range, whereDate() nahi — dekhein
                // adminDashboard().
                $q->whereBetween('punch_time', [$today->copy()->startOfDay(), $today->copy()->endOfDay()]);
                if ($shift?->is_night_shift) {
                    $q->orWhere(function ($q2) use ($today) {
                        $nextDay = $today->copy()->addDay();
                        $q2->whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
                            ->where('punch_type', 'out');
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
        // Weekend ko, ya shift khatam hone se pehle wale working day ko, kabhi
        // "Absent" na kaho. Bina punch wala weekend "Weekend" hai; bina punch
        // wala working day shift end time guzarne tak "Not yet" hai, aur sirf
        // us ke baad "Absent" hai. Weekend wala punch phir bhi Present/Late
        // gina jata hai — employee ne us din kaam kiya tha. Koi shift/end_time
        // file par na ho to "Not yet" fallback hai, din ko ghalat "Absent"
        // brand karne ke bajaye.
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
            // Sirf 'out' punch wala din (bina 'in' ke) present NAHI hai —
            // Present ke liye pehli 'in' punch chahiye.
            $status = 'Absent';
        } elseif ($this->isLate($firstIn?->punch_time, $shift)) {
            $status = 'Late';
        } else {
            $status = 'Present';
        }

        // Effective vs Gross hours — sirf aaj ke punches se; Out missing ho to
        // gross null hota hai.
        $todayHours = \App\Services\DayHours::calculate($mine);

        $myToday = [
            'employee' => $myEmployee,
            'shift' => $shift,
            'first_in' => $firstIn?->punch_time,
            'last_out' => $lastOut?->punch_time,
            // Auto check-out (Haroon, 2026-12-04): TRUE jab aaj ki aakhri out
            // shift end par system-generated ho — tile ko yeh kehna chahiye,
            // use fingerprint time ke tor par kabhi nahi dikhana.
            'last_out_auto' => $lastOut?->isAutoCheckout() ?? false,
            'status' => $status,
            'early_out' => $this->isEarlyOut($lastOut?->punch_time, $shift),
            'missing_out' => $firstIn && ! $lastOut,
            'gross_hours' => $todayHours['gross'],
            'effective_hours' => $todayHours['effective'],
        ];

        $monthStart = $today->copy()->startOfMonth();
        // Night shift: aik extra din fetch karo taa ke aakhri din ki Out punch
        // (kal subah) apni In se pair ho sake.
        $monthEnd = $shift?->is_night_shift ? $today->copy()->addDay() : $today;
        $monthPunches = AttendancePunch::where('employee_id', $myEmployee->employee_id)
            // Index-use karne wali mahine ki range, whereDate() comparisons
            // nahi — dekhein adminDashboard().
            ->whereBetween('punch_time', [$monthStart->copy()->startOfDay(), $monthEnd->copy()->endOfDay()])
            ->orderBy('punch_time')
            ->get();
        $lateDays = 0;
        $presentDays = 0;
        // Har din ki first-in / last-out, neeche wale absent / early-out /
        // missing-out counts ke liye. SHIFT date se group hai, calendar date
        // se nahi: night-shift Out dopehar se pehle pichle din ki shift ki
        // hoti hai (dekhein shiftDayKey()), is liye $byDay keys shift dates
        // hain aur neeche wala absent loop theek pair karta hai. Future shift
        // dates (kal ki In) skip hoti hain.
        // Half-day leave dates present-day loop se PEHLE maloom honi chahiye
        // (neeche wala $monthLeaves loop jo yeh set bhi banata hai, us ke baad
        // chalta hai).
        $halfLeaveDateSet = [];
        foreach (Leave::where('employee_id', $myEmployee->id)->where('status', 'approved')->where('half_day', true)->where('from_date', '<=', $today->toDateString())->where('to_date', '>=', $monthStart->toDateString())->get() as $hl) {
            $halfLeaveDateSet[Carbon::parse($hl->from_date)->toDateString()] = true;
        }
        $byDay = [];
        // Poori per-day punch lists bhi rakho — month table ki Gross/Effective
        // hours har din In->Out punches ko pair karti hain.
        $punchesByDay = $monthPunches->groupBy(fn ($p) => $this->shiftDayKey($p, $shift));
        foreach ($punchesByDay as $dayKey => $dayPunches) {
            if ($dayKey > $today->toDateString()) {
                continue;
            }
            $dayFirstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $dayLastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            $byDay[$dayKey] = ['first_in' => $dayFirstIn?->punch_time, 'last_out' => $dayLastOut?->punch_time, 'auto_checkout' => $dayLastOut?->isAutoCheckout() ?? false];
            if ($dayFirstIn) {
                // Half-day leave wala din jis mein punches hon, woh present 0.5
                // hai (baaki 0.5 leave hai, oopar gini gayi).
                $presentDays += isset($halfLeaveDateSet[$dayKey]) ? 0.5 : 1;
                if ($this->isLate($dayFirstIn?->punch_time, $shift)) {
                    $lateDays++;
                }
            }
        }

        $leaveDays = 0;
        $leaveDateSet = [];
        // $halfLeaveDateSet oopar ban chuka hai (present-day loop se pehle);
        // neeche wala loop wahi dates dobara mark karta hai. Holidays bhi
        // working days nahi hain.
        $monthHolidays = Holiday::datesBetween($monthStart->toDateString(), $today->toDateString());
        $monthLeaves = Leave::where('employee_id', $myEmployee->id)
            ->where('status', 'approved')
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $monthStart->toDateString())
            ->get();
        foreach ($monthLeaves as $leave) {
            // Carbon-to-Carbon compare karo — Carbon vs string par max()/min()
            // hamesha Carbon / string hi deta hai, is liye purana clip kabhi clip
            // nahi karta tha aur leave khatam hone ke baad wale din My Month mein
            // "On leave" dikhte the.
            $from = $leave->from_date->greaterThan($monthStart) ? $leave->from_date->toDateString() : $monthStart->toDateString();
            $to = $leave->to_date->lessThan($today) ? $leave->to_date->toDateString() : $today->toDateString();
            // Sirf working days (Mon–Fri), LeaveController::leaveDays() aur
            // ReportController ki tarah — purana diffInDays+1 weekends bhi gin
            // leta tha. Half-day = 0.5.
            $working = 0;
            for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
                if ($d->dayOfWeekIso <= 5 && ! $monthHolidays->contains($d->toDateString())) {
                    $working++;
                    $leaveDateSet[$d->toDateString()] = true;
                    if ($leave->half_day) {
                        $halfLeaveDateSet[$d->toDateString()] = true;
                    }
                }
            }
            $leaveDays += $leave->half_day ? ($working > 0 ? 0.5 : 0) : $working;
        }

        // My Month zyada rich hai — absent / early-out / missing-out counts.
        // Working day absent sirf tab gina jata hai jab woh khatam ho chuka ho
        // (guzre din, ya aaj shift end time ke baad); weekends aur
        // approved-leave din kabhi absent nahi hote, aur shift end se pehle
        // wala aaj "not yet" hai, absent nahi. Missing-out bhi sirf tab gina
        // jata hai jab din khatam ho chuka ho, taa ke abhi kaam karta hua aaj
        // flag na ho.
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

        // My Month pehle sirf counts thi — koi per-day list nahi aur koi OT nahi.
        // Per-day list yahan banti hai (mahine mein ab tak ka har din aik row)
        // status, first-in, last-out aur OT hours ke saath, plus mahine ke
        // total OT hours.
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
            // Effective vs Gross hours — paired In->Out spans hi; Out missing
            // ho to gross null hota hai.
            $dayHours = \App\Services\DayHours::calculate($punchesByDay[$key] ?? collect());
            if ($d->dayOfWeekIso >= 6) {
                $dayStatus = $dayFirstIn ? ($this->isLate($dayFirstIn, $shift) ? 'Late' : 'Present') : 'Weekend';
            } elseif ($monthHolidays->contains($key)) {
                $dayStatus = $dayFirstIn ? ($this->isLate($dayFirstIn, $shift) ? 'Late' : 'Present') : 'Holiday';
            } elseif (isset($leaveDateSet[$key])) {
                // Half-day leave wala din JIS MEIN punches hon, woh kaam kiya hua
                // half-day Present dikhta hai; poora leave din, ya bina punch wala
                // half-day leave din, 'On leave' rehta hai.
                $dayStatus = ($dayFirstIn && isset($halfLeaveDateSet[$key])) ? ($this->isLate($dayFirstIn, $shift) ? 'Late' : 'Present') : 'On leave';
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
                // Auto check-out (Haroon, 2026-12-04): $day $byDay se aata hai, jo
                // 'auto_checkout' pehle se rakhta hai — yahan string $dayLastOut
                // ke paas poochne ko koi model nahi hai.
                'auto_checkout' => $day['auto_checkout'] ?? false,
                'ot_hours' => round($dayOtMinutes / 60, 1),
                'gross_hours' => $dayHours['gross'],
                'effective_hours' => $dayHours['effective'],
                'missing_out' => $dayHours['missing_out'],
            ];
        }

        // Attendance calendar grid — poora current month, sirf ab tak ke din
        // nahi: past/aaj ke din oopar wali $monthDays entries dobara use karte
        // hain (wahi status logic, doosri derivation nahi); future din 'Future'
        // hain aur blank render hote hain.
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
                // Missing past/aaj ka din kabhi default 'Absent' nahi hona
                // chahiye — use derive karo (Weekend / Holiday / '—' unknown),
                // absence invent karne ke bajaye.
                $fallbackStatus = $d->dayOfWeekIso >= 6 ? 'Weekend'
                    : ($monthHolidays->contains($key) ? 'Holiday' : '—');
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

    // dayHours() yahan AUR ReportController mein bhi tha (verbatim copies jo
    // drift kar gayi thin). Aik hi implementation ab
    // App\Services\DayHours::calculate() hai — dekhein mySummary() oopar.

    /**
     * Exceptions queue — aaj ke exceptions, Admin + HR ke liye, sirf file par
     * maujooda records se. Sirf adminDashboard() aur hrDashboard() call karte
     * hain — department managers kabhi yahan nahi pahunchte (un ke dashboard
     * mein exceptions section nahi hai aur yeh method un ke liye kabhi call
     * nahi hoti).
     *
     * Categories, display order mein (pending decisions pehle, har category
     * mein 5, total 20 — purani no-punch-pehle order busy subah par queue
     * ko bhar deti thi):
     *  1. Pending punch-correction requests (status 'pending').
     *  2. Pending leaves jin ka decision baaki hai (status 'pending').
     *  3. Aaj abhi tak koi punch nahi (sirf working day: Mon–Fri, holiday
     *     nahi) — active, approved leave par nahi, aur sirf employee ki
     *     shift start + grace ke BAAD.
     *  4. Late arrivals — pehli In, employee ki shift late time + grace ke
     *     baad (todayStats() wali isLate() rule).
     *  5. Missing Out — aaj ka aakhri punch In hai, aur ab shift ki earliest
     *     exit (min_exit_time, warna end_time) se aage hai; night shifts skip
     *     hain (un ki Out kal subah hoti hai).
     *  6. Low leave balance — kisi bhi type mein 3 din se kam bacha hai (HR
     *     ki "Balances running low" list wala threshold), sirf active
     *     employees.
     *
     * Har item: ['type', 'employee' (?Employee), 'detail', 'url'] — url woh
     * asal record/list hai jis se item jura hai. Returns ['items' =>
     * Collection (pehle 20), 'total' => int (uncapped count)]. Khaali list
     * ka matlab hai kuch exceptional nahi hai.
     */
    protected function exceptionsFor($activeEmployees, $todayPunches, Carbon $today, $shift, ?array $onLeaveIds = null, $lowBalanceRows = null): array
    {
        // Har category ka alag bucket, har aik mein 5, aur PENDING DECISIONS
        // PEHLE merge hote hain — purana code no-punch/late pehle append kar
        // ke pehle 20 slice karta tha, is liye busy subah har slot no-punch
        // rows se bhar jati thi aur koi pending leave/correction kabhi nazar
        // nahi aati thi. "No punch" sirf us employee ki shift start (+ grace)
        // ke baad flag hota hai — subah jaldi kabhi nahi, aur night-shift staff
        // ke liye un ki shaam ki shift se pehle kabhi nahi. Low-balance scan
        // inactive (ja chuke) employees ko exclude karta hai (un ke balances
        // history hain).
        $todayStr = $today->toDateString();
        $isWorkingDay = $today->dayOfWeekIso <= 5 && ! Holiday::isHoliday($today);
        // Caller (admin/HR dashboard) on-leave ids pehle hi aik dafa query kar
        // chuka hai — unhein dobara use karo, har page load par wahi query
        // teesri dafa chalane ke bajaye.
        $onLeaveIds = $onLeaveIds ?? Leave::where('status', 'approved')
            ->where('from_date', '<=', $todayStr)
            ->where('to_date', '>=', $todayStr)
            ->pluck('employee_id')
            ->all();
        $byCode = $todayPunches->groupBy('employee_id');
        $noPunch = []; $late = []; $missingOut = []; $corrections = []; $pendingLeaves = []; $lowBalance = [];

        // 1. Aaj abhi tak koi punch nahi (sirf working day, shift start ke baad).
        if ($isWorkingDay) {
            foreach ($activeEmployees as $e) {
                if ($byCode->has($e->employee_id) || in_array($e->id, $onLeaveIds, false)) {
                    continue;
                }
                $empShift = $e->shift ?? $shift;
                // Shift start (+ grace) guzar chuki honi chahiye. File par koi
                // shift na ho to sirf is gate ke liye 09:00 fallback hai (late/OT
                // judge karne ke liye invent ki hui shift kabhi nahi).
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
                $late[] = [
                    'type' => 'Late',
                    'employee' => $employee,
                    'detail' => 'First in '.Carbon::parse($firstIn->punch_time)->format('h:i A').' — '.$mins.' min late.',
                    'url' => $punchesUrl,
                ];
            }
            if ($last && $last->punch_type === 'in' && ! ($empShift?->is_night_shift ?? false)) {
                $minExit = $empShift?->min_exit_time ?? $empShift?->end_time;
                if ($minExit && Carbon::now()->gte($today->copy()->setTimeFromTimeString($minExit))) {
                    $missingOut[] = [
                        'type' => 'Missing Out',
                        'employee' => $employee,
                        'detail' => 'Checked in at '.Carbon::parse($last->punch_time)->format('h:i A').' — no check-out yet, after earliest exit '.Carbon::parse($minExit)->format('H:i').'.',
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
                'detail' => 'Correction requested for '.Carbon::parse($r->date)->format('d M Y').' — claimed In '.($r->claimed_in ? $r->claimed_in->format('H:i') : '—').', Out '.($r->claimed_out ? $r->claimed_out->format('H:i') : '—').'.',
                'url' => route('punch-corrections.index', ['status' => 'pending']),
            ];
        }

        // 5. Pending leaves jin ka decision baaki hai.
        foreach (Leave::with('employee.user')->where('status', 'pending')->latest()->take(5)->get() as $l) {
            $pendingLeaves[] = [
                'type' => 'Pending leave',
                'employee' => $l->employee,
                'detail' => ucfirst($l->type).' leave, '.Carbon::parse($l->from_date)->format('d M Y').' – '.Carbon::parse($l->to_date)->format('d M Y').' — awaiting decision.',
                'url' => route('leaves.index', ['status' => 'pending']),
            ];
        }

        // 6. Low leave balance (3 din se kam bacha, kisi bhi type) — sirf active
        // employees.
        // Purana code yahan DOOSRA full-year balance scan chalata tha, HR
        // dashboard ke apne lowBalances scan jaisa hi — wahi rows, har load
        // par do dafa. Ab DB mein filter hai (remaining < 3) aur 200 rows par
        // capped; queue mein is category ki waise bhi sirf 5 dikhti hain.
        // HR dashboard phir bhi yeh query do dafa chalata tha — apna lowBalances
        // scan (limit 50) plus yeh (limit 200). Caller ab apni pehle se fetch
        // ki hui rows pass kar sakta hai ($lowBalanceRows, employee_id se
        // grouped, wahi shape); sirf admin path (caller rows nahi) yahan
        // query karta hai.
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

        // Pending decisions pehle, har category mein 5, total 20.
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
     * Aaj ki attendance, SAARE active employees par: present / late / early
     * out / on leave / absent. Absent = active - present - on leave.
     * Present = aaj 'in' punch hai (sirf out wala din present nahi hai).
     * Early out yahan pehli dafa gina jata hai.
     */
    protected function todayStats($todayPunches, $activeEmployees, Carbon $today, $defaultShift, ?array $departmentEmployeeIds = null, ?array $onLeaveIds = null): array
    {
        $lateCount = 0;
        $earlyOutCount = 0;
        $presentIds = collect();

        // On-leave employee ids PEHLE — approved leave par jo employee aaj
        // punch bhi kar le, woh double-count NAHI hona chahiye (absent count
        // ke liye leave ko tarjeeh hai; punch khud neeche wale in/out counts
        // mein phir bhi dikhta hai). Caller ids pehle hi query kar ke pass
        // karta hai — sirf tab query karo jab koi pass na hue hon.
        $onLeaveIds = $onLeaveIds ?? Leave::where('status', 'approved')
            ->when($departmentEmployeeIds !== null, fn ($q) => $q->whereIn('employee_id', $departmentEmployeeIds))
            ->where('from_date', '<=', $today->toDateString())
            ->where('to_date', '>=', $today->toDateString())
            ->pluck('employee_id')
            ->all();
        $onLeaveCount = count(array_unique($onLeaveIds));

        foreach ($todayPunches->groupBy('employee_id') as $empCode => $dayPunches) {
            $firstIn = $dayPunches->where('punch_type', 'in')->sortBy('punch_time')->first();
            $lastOut = $dayPunches->where('punch_type', 'out')->sortByDesc('punch_time')->first();
            if (! $firstIn) {
                continue;
            }
            $employee = $activeEmployees->firstWhere('employee_id', $empCode);
            // On-leave + punched => on leave gina jata hai, present nahi (aur
            // late / early-out bhi nahi).
            if ($employee && in_array($employee->id, $onLeaveIds, false)) {
                continue;
            }
            $presentIds->push($empCode);
            $shift = $employee?->shift ?? $defaultShift;
            if ($this->isLate($firstIn?->punch_time, $shift)) {
                $lateCount++;
            }
            if ($this->isEarlyOut($lastOut?->punch_time, $shift)) {
                $earlyOutCount++;
            }
        }

        $present = $presentIds->unique()->count();
        $absent = max(0, $activeEmployees->count() - $present - $onLeaveCount);

        // Collection mein kal ki pre-noon Out punches bhi ho sakti hain
        // (night-shift pairing) — neeche wale in/out/source counts sirf AAJ ke
        // hain, is liye night-shift Out late/early-out ke liye pair hoti hai
        // lekin aaj ki out ke tor par count nahi hoti.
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
            // Manual HR punches aur approved correction punches ki ab apni source
            // values hain (migration 210100) — alag gine jate hain taa ke admin
            // dashboard ki source line aaj ke total se milti rahe.
            'manual' => $todayOnly->where('source', 'manual')->count(),
            'correction' => $todayOnly->where('source', 'correction')->count(),
            // Auto check-out (Haroon, 2026-12-04): 'auto' check-outs alag gine
            // jate hain taa ke source line aaj ke total se milti rahe — biometric
            // mein mix kabhi nahi.
            'auto' => $todayOnly->where('source', 'auto')->count(),
        ];
    }

    /**
     * True jab pehli-in time shift ki late_time + grace ke baad ho.
     * Late threshold PUNCH ki apni date par banta hai — purana code late_time
     * ko bare parse karta tha, jo hamesha aaj hota hai, is liye kisi bhi guzre
     * din ki late first-in aaj ke threshold se compare hoti thi aur late_days
     * taqreeban hamesha 0 hota tha.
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
     * Night-shift day key — yeh rule, aik jagah.
     *
     * Night shift aadhi raat se guzarti hai: In raat der se, Out agli subah
     * jaldi. Night shift par dopehar se pehle wali 'Out' punch PICHLE din ki
     * shift ki hoti hai, is liye woh us din ki 'In' se pair hoti hai, agle
     * din ke out-only din ke tor par count hone ke bajaye (jo ghalat
     * missing-out / absent dikhata). Day shifts punch ki apni calendar date
     * use karti hain. Cutoff dopehar hai: night shift ki end_time subah ka
     * waqt hai, aur dopehar ya us ke baad wali Out apni date par rehti hai.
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
     * todayStats() ke liye night-shift pairing: aaj ke punches PLUS kal ki
     * pre-noon Out punches, night-shift employees ki, taa ke aaj ki night
     * shift ki Out pair ho jaye, missing-out ginne ke bajaye. Callers apne
     * $todayPunches (sirf aaj) in-now / first-last lists ke liye rakhte hain.
     */
    protected function todayStatsPunches($todayPunches, Carbon $today)
    {
        // Kal ki pre-noon Outs ke liye index-use karne wali range,
        // whereDate() + whereTime() nahi — dekhein adminDashboard().
        $nextDay = $today->copy()->addDay();
        $tomorrowOuts = AttendancePunch::whereBetween('punch_time', [$nextDay->copy()->startOfDay(), $nextDay->copy()->setTime(12, 0, 0)])
            ->where('punch_type', 'out')
            ->whereHas('employee.shift', fn ($q) => $q->where('is_night_shift', true))
            ->orderBy('punch_time')
            ->get();

        return $todayPunches->merge($tomorrowOuts);
    }

    /** True jab aakhri-out time shift ki min exit time se pehle ho. */
    protected function isEarlyOut($lastOut, $shift): bool
    {
        if (! $lastOut || ! $shift || ! $shift->min_exit_time) {
            return false;
        }

        $minExit = Carbon::parse($lastOut)->copy()->setTimeFromTimeString($shift->min_exit_time);

        return Carbon::parse($lastOut)->lt($minExit);
    }
}
