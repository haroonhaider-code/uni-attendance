<?php
// Yeh file leaves ka poora flow handle karti hai — apply, edit, delete, two-step approval (Department Head phir HR), reject, cancel — aur har decision par balance (Casual 15 / Earned 10 / Sick 10) sync karti hai; LeaveBalance, Holiday aur AuditLog se judi hai.

namespace App\Http\Controllers;

use App\Exceptions\BalanceExhaustedException;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\User;
use App\Notifications\LeaveDecisionNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * LeaveController — leaves ka poora flow: list, apply, edit, delete, two-step
 * approval (Department Head -> HR), reject aur cancel. Har decision balance
 * (Casual 15 / Earned 10 / Sick 10) aur audit log se sync hoti hai; routes
 * leaves.* se call hota hai.
 */
class LeaveController extends Controller
{
    /**
     * Leaves ki list — approvers (Gate 'approve-leaves') SAB leaves dekhte
     * hain, department manager sirf apni department ki, baaki sab sirf apni.
     * ?status= se filter hota hai; balance card aur head_approved final queue
     * bhi yahin banti hai. leaves.index view return karta hai.
     */
    public function index(Request $request)
    {
// ?status= bina validate kiye use hota tha — aik ghalat value chup chaap
// sab kuch filter kar deti thi. Sirf paanch asli statuses filter karte hain;
// koi aur value ho to ignore kar do (koi filter nahi).
// Two-step approval: 'head_approved' ab aik asli status hai — "Awaiting final
// approval" ke tor par filter hota hai, plain pending mein kabhi mix nahi hota.
        $status = $request->input('status');
        if ($status !== null && ! in_array($status, ['pending', 'head_approved', 'approved', 'rejected', 'cancelled'], true)) {
            $status = null;
        }
        $user = auth()->user();
        $isAdmin = $user->isAdmin();
// HR andha tha — index() sirf isAdmin() use karta tha, is liye aik HR approver
// (approve-leaves gate) sirf apni leaves dekhta tha aur doosron ki approve
// kabhi kar hi nahi sakta tha. Capability Gate hai, isAdmin() nahi: approvers
// SAB leaves dekhte hain, baaki sab sirf apni.
        $canApprove = Gate::allows('approve-leaves');
        $myEmployee = $user->employee;
// UNLINKED login apne users.employee_id (NULL) se kuch own nahi karta — lekin
// leave phir bhi us ki ho sakti hai: actorEmployeeId() employee record ko
// login ki email se bhi resolve karta hai, is liye unlinked owner apni leaves
// yahan dekh (aur delete/show/edit kar) sakta hai, khali list ki bajaye.
// Balance card bhi wohi resolved record use karta hai, is liye kabhi
// ghalat 0/0/0 nahi dikhata.
        $actorEmployeeId = $this->actorEmployeeId();
        $actorEmployee = $myEmployee ?? ($actorEmployeeId > 0 ? Employee::find($actorEmployeeId) : null);
// Department Manager sirf APNI department ki leaves dekhta hai — scope status
// filter se pehle lagta hai, is liye doosri department ki leave kabhi match
// hi nahi ho sakti.
        $managedDepartmentId = $user->isDepartmentManager() ? $user->managedDepartmentId() : null;

        $leaves = Leave::with(['employee', 'decidedBy'])
// Non-approver sirf apni leaves dekhta hai (actorEmployeeId() se resolved,
// is liye unlinked owner ko bhi us employee record ki leaves milti hain jo
// us ki email se match karta hai).
            ->when(! $canApprove, function ($query) use ($actorEmployeeId) {
                $query->where('employee_id', $actorEmployeeId > 0 ? $actorEmployeeId : 0);
            })
            ->when($user->isDepartmentManager() && $managedDepartmentId !== null, function ($query) use ($managedDepartmentId) {
                $query->whereHas('employee', fn ($q) => $q->where('department_id', $managedDepartmentId));
            })
            ->when($user->isDepartmentManager() && $managedDepartmentId === null, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderByDesc('from_date')
            ->paginate(20)
            ->withQueryString();

// Balance card ka data: admin ko current year ke har employee ke balances
// milte hain; employee ko sirf apni teen rows.
        $year = Carbon::now()->year;
        $myBalances = $actorEmployee ? LeaveBalance::forEmployee($actorEmployee->id, $year) : collect();
// Approvers (admin + HR) ko har employee ke balances milte hain; department
// manager ko SIRF apni department ke.
// Capped (500 rows) — har leaves-list load par har employee ke balances ka
// unbounded get() nahi: aik chup chaap adhoora balance card us capped card
// se bura hai jo khud maan le ke truncate hua hai — poori list Leave
// Entitlements page par hai.
        $allBalancesQuery = LeaveBalance::with('employee')->where('year', $year)
            ->when($user->isDepartmentManager() && $managedDepartmentId !== null, fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $managedDepartmentId)))
            ->when($user->isDepartmentManager() && $managedDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'));
// Distinct employees gino, balance rows nahi (har employee ki 3 rows tak
// hoti hain), taake blade ka "employees" note sahi rahe.
        $allBalancesTotal = $canApprove ? (clone $allBalancesQuery)->distinct()->count('employee_id') : 0;
        $allBalances = $canApprove
            ? (clone $allBalancesQuery)
                ->orderBy('employee_id')->limit(500)->get()->groupBy('employee_id')
            : collect();

// Two-step approval: HR/admin ki final queue — head_approved leaves jo final
// approval ka wait kar rahi hain. Department manager yeh queue KABHI nahi
// dekhta (us ka step head_approved hote hi khatam; Final Approve button sirf
// HR/admin ka hai, Gate 'final-approve-leaves'). Neeche main table mein
// head_approved rows phir bhi apne badge ke saath list hoti hain.
        $showFinalQueue = $user->isAdmin() || $user->isHr();
        $headApprovedLeaves = $showFinalQueue
            ? Leave::with(['employee', 'decidedBy'])
                ->where('status', 'head_approved')
                ->orderByDesc('from_date')
                ->take(20)
                ->get()
            : collect();
        $headApprovedCount = $showFinalQueue
            ? Leave::where('status', 'head_approved')->count()
            : 0;

        return view('leaves.index', [
            'leaves' => $leaves,
            'status' => $status,
            'isAdmin' => $isAdmin,
            'canApprove' => $canApprove,
            'headApprovedLeaves' => $headApprovedLeaves,
            'headApprovedCount' => $headApprovedCount,
            'showFinalQueue' => $showFinalQueue,
            'myBalances' => $myBalances,
            'myPendingByType' => $actorEmployee ? $this->pendingByType($actorEmployee->id, $year) : ['casual' => 0.0, 'earned' => 0.0, 'sick' => 0.0],
            'allBalances' => $allBalances,
            'allBalancesTotal' => $allBalancesTotal,
            'allBalancesShown' => $allBalances->count(),
            'year' => $year,
// Unlinked login jis ki email employee record se match karti hai, ownership
// ke liye LINKED mana jata hai (actorEmployeeId fallback), is liye "not
// linked" banner yeh daawa nahi kar sakta ke us ki leaves nahi aayengi.
            'noLinkedEmployee' => ! $canApprove && ! $actorEmployee,
// View ka per-row $isOwner check wohi resolved id use kare jo controller
// use karta hai, warna unlinked owner ko apne Edit / Delete / Cancel
// buttons kabhi nahi milenge.
            'actorEmployeeId' => $actorEmployeeId,
        ]);
    }

    /**
     * Leave apply karne ka form — approver (Gate 'manage-leaves') kisi aur ki
     * taraf se bhi file kar sakta hai (department manager sirf apni department
     * ke liye); aam employee sirf apne liye. Selected employee ke balances,
     * pending/approved leaves aur upcoming holidays ke saath leaves.create view
     * return karta hai.
     */
    public function create()
    {
        $user = auth()->user();
        $isAdmin = $user->isAdmin();
        $myEmployee = $user->employee;
// BEHAVIOUR CHANGE (Haroon veto kar sakta hai): HR ab doosre employee ki
// taraf se leave file kar sakta hai, bilkul punch corrections ki tarah
// (Gate 'manage-leaves': admin/HR/department manager). Department manager
// apni department tak scoped rehta hai. Kisi aur ki taraf se file ki gayi
// leave store() mein filer ke saath audit-log hoti hai. Aam employee ab
// bhi sirf apne liye apply karta hai.
        $canFileForOthers = Gate::allows('manage-leaves');
        $employees = $canFileForOthers
            ? ($user->isDepartmentManager()
                ? Employee::where('department_id', $user->managedDepartmentId() ?? 0)->orderBy('name')->get()
                : Employee::orderBy('name')->get())
            : ($myEmployee ? collect([$myEmployee]) : collect());
// GET /leaves/create?employee_id=<kuch bhi>: raw query value
// LeaveBalance::forEmployee() ko milti thi, jo firstOrCreates balance rows
// karta hai — GET par DB write, aur ghalat employee id par 500 (FK
// violation). Sirf woh id qabool karo jo waqai exist karti hai; baaki sab
// "none selected" ban jata hai. (LeaveBalance::forEmployee() khud bhi ab
// unknown employees ko refuse karta hai, doosra lock.)
        $requestedEmployeeId = request()->input('employee_id');
        $selectedEmployeeId = $canFileForOthers
            ? ($requestedEmployeeId && Employee::where('id', (int) $requestedEmployeeId)->exists() ? (int) $requestedEmployeeId : null)
            : ($myEmployee?->id);

// Upar wala dropdown department manager ki apni department tak scoped hai,
// lekin ?employee_id= KISI BHI employee ke liye qabool ho jata tha — manager
// doosri department ke employee ke balances aur pending/approved leaves is
// form par load kar sakta tha (read-only leak; "Load balances" button sirf
// isi route ka GET hai, is liye woh bhi isi check mein cover hai). store()
// wala hi scope rule: department manager sirf apni department load kare;
// admin/HR unscoped rehte hain. Out-of-scope id = 403.
        if ($user->isDepartmentManager() && $selectedEmployeeId) {
            $targetForScope = Employee::where('id', (int) $selectedEmployeeId)->first();
            if (! $targetForScope || (int) $targetForScope->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only view leaves for your own department.');
            }
        }

// LeaveBalance::forEmployee() ab READ-ONLY lookup hai — yeh GET koi balance
// row nahi banata (missing rows sirf 0 / "—" dikhati hain). Rows sirf explicit
// paths par banti hain: store()/approve() mein remainingFor()/ensureFor() se.
        $balances = $selectedEmployeeId
            ? LeaveBalance::forEmployee((int) $selectedEmployeeId, Carbon::now()->year)
            : collect();

// Form selected employee ki live pending/approved leaves aur holidays table
// se upcoming holidays dikhata hai — sirf maujooda data, kabhi invented nahi
// — taake applicant dates chunne se pehle overlaps aur weekends/holidays
// dekh le. Two-step approval: head_approved leaves bhi live reservations hain.
        $existingLeaves = $selectedEmployeeId
            ? Leave::where('employee_id', (int) $selectedEmployeeId)
                ->whereIn('status', ['pending', 'head_approved', 'approved'])
                ->where('to_date', '>=', Carbon::today()->toDateString())
                ->orderBy('from_date')->take(10)->get()
            : collect();
        $upcomingHolidays = Holiday::where('date', '>=', Carbon::today()->toDateString())
            ->orderBy('date')->take(10)->get();

        return view('leaves.create', [
            'employees' => $employees,
// Per type liye gaye approved days (reference ke liye rakhe gaye) aur woh
// remaining balance jo view ab taken-only ki bajaye dikhata hai.
            'takenByType' => $this->takenByType($selectedEmployeeId),
            'pendingByType' => $this->pendingByType($selectedEmployeeId),
            'balances' => $balances,
            'selectedEmployeeId' => $selectedEmployeeId,
            'isAdmin' => $isAdmin,
            'canFileForOthers' => $canFileForOthers,
            'myEmployee' => $myEmployee,
            'existingLeaves' => $existingLeaves,
            'upcomingHolidays' => $upcomingHolidays,
        ]);
    }

    /**
     * Nayi leave file karta hai — hamesha 'pending' status ke saath. Overlap,
     * zero-working-day range aur per-year balance (pending reservations minus
     * kar ke) check karta hai; transaction + employee row lock ke saath create
     * karta hai, audit-log karta hai aur Department Head + HR/admin ko notify
     * karta hai. leaves.index par redirect karta hai.
     */
    public function store(Request $request)
    {
        $user = auth()->user();
// Gate 'manage-leaves' (admin/HR/department manager) doosre employee ki taraf
// se leave file kar sakta hai — behaviour-change note create() mein dekho
// (Haroon veto kar sakta hai).
        $canFileForOthers = Gate::allows('manage-leaves');

// Unlinked-user ki friendly error validate() se PEHLE aani chahiye —
// validate() khali employee_id par pehle fail ho jata tha, is liye yeh
// message kabhi dikhta hi nahi tha (dead code).
// Ownership actorEmployeeId() se resolve karo (linked id, warna email se
// match hone wala employee record) — hydrated $user->employee_id unlinked
// owner ke liye NULL hota hai aur us ki apni filing refuse kar deta.
        if (! $canFileForOthers && $this->actorEmployeeId() <= 0) {
            return back()->withInput()->withErrors([
                'employee_id' => 'Your account is not linked to any employee yet — ask an admin to link it first.',
            ]);
        }

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
            'half_day' => 'nullable|boolean',
// Half-day AM/PM: din ka kaun sa half employee off hai.
            'half_period' => 'nullable|in:first_half,second_half',
        ]);

// manage-leaves ke baghair koi bhi sirf apne linked record ke liye apply kar
// sakta hai, form ne jo bhi bheja ho. actorEmployeeId() (linked id, warna
// email se match hone wala record), kabhi hydrated $user->employee_id nahi —
// unlinked owner warna NULL ke against file kar deta.
        if (! $canFileForOthers) {
            $data['employee_id'] = $this->actorEmployeeId();
        }
// Department manager sirf apni department ke liye file kare (punch
// corrections wala hi scope rule).
        if ($user->isDepartmentManager()) {
            $targetForScope = Employee::find($data['employee_id']);
            if (! $targetForScope || (int) $targetForScope->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only file leaves for your own department.');
            }
        }

// Half-day leave sirf aik hi din ki hoti hai.
        $data['half_day'] = $request->boolean('half_day');
        if ($data['half_day'] && $data['from_date'] !== $data['to_date']) {
            return back()->withInput()->withErrors([
                'to_date' => 'Half-day leave is only for a single day — From and To must be the same date.',
            ]);
        }
// Half-day AM/PM: half-day leave ko batana zaroori hai ke kaun sa half; full-day
// leave koi half_period store nahi karti (kabhi stale value nahi).
        if ($data['half_day'] && empty($data['half_period'])) {
            return back()->withInput()->withErrors([
                'half_period' => 'Choose which half of the day — First half (morning) or Second half (afternoon).',
            ]);
        }
        if (! $data['half_day']) {
            $data['half_period'] = null;
        }

// Deactivated employee ke liye koi leave nahi — jaane wale ka record history
// ke liye rehta hai, lekin us ke against kuch naya file nahi hota (manual-punch
// aur correction flows wala hi rule).
        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive — leave cannot be applied for them.',
            ]);
        }

        if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], null, $data['half_day'], $data['half_period'])) {
            return back()->withInput()->withErrors([
                'from_date' => 'This employee already has a pending/approved leave on these dates (overlap).',
            ]);
        }

// Balance check: maange gaye din remaining balance mein fit hone chahiye,
// MINUS woh din jo usi type ki doosri pending leaves ne pehle se reserve
// kiye hon — pending leaves apne din reserve karti hain, is liye do pending
// 10-day casual leaves ab 15-day entitlement ke against dono file nahi ho
// sakti ke doosri approval baad mein fail ho.
        // Schedule (2026-12-05): leave days count per THIS employee's own schedule.
        $targetEmployee = Employee::find($data['employee_id']);
        $days = $this->leaveDays($data['from_date'], $data['to_date'], $data['half_day'], $targetEmployee);
// ZERO working days wali range leave hi nahi hai — weekend (Sat/Sun) ya
// holiday par half-day 0.0 ginta hai, aur weekend-only range bhi. Saaf error
// ke saath reject karo, chup chaap 0-day leave banane ki bajaye.
        if ($days <= 0) {
            return back()->withInput()->withErrors([
                'from_date' => $data['half_day']
                    ? 'A half-day leave cannot fall on an off day or a holiday — half-day only applies on a working day.'
                    : 'This range has no working day — leave cannot fall only on off days or holidays.',
            ]);
        }
// Cross-year: har calendar year ka slice us saal ke remaining balance mein
// fit hona chahiye, MINUS us saal mein usi type ki doosri pending leaves ne
// jo din reserve kiye hon — Dec->Jan leave apne saare din from_date year
// par nahi daal sakti.
        foreach ($this->splitWorkingDaysByYear($data['from_date'], $data['to_date'], $data['half_day'], $targetEmployee) as $sliceYear => $sliceDays) {
            $remaining = LeaveBalance::remainingFor($data['employee_id'], $data['type'], $sliceYear);
            $reserved = $this->pendingDays($data['employee_id'], $data['type'], $sliceYear);
            $available = $remaining - $reserved;
            if ($sliceDays > $available) {
                return back()->withInput()->withErrors([
                    'to_date' => $reserved > 0
                        ? "In year {$sliceYear}, only {$remaining} day(s) of this type's balance remain, of which {$reserved} day(s) are already reserved for pending leave(s) — {$available} day(s) are available, and you requested {$sliceDays} day(s)."
                        : "In year {$sliceYear}, only {$remaining} day(s) of this type's balance remain, and you requested {$sliceDays} day(s).",
                ]);
            }
        }

// Nayi leave hamesha pending hoti hai — approve/reject list ke dedicated
// buttons se hota hai (approve()/reject()), kabhi silent edit se nahi.
// 'status' ab mass-assignable NAHI hai (Leave::$fillable) — neeche
// explicitly set hota hai.
// Upar wale pre-checks check-then-act hain — do filings aik saath dono pass
// kar sakti hain. Create khud transaction mein chalta hai: pehle employee
// row lock hoti hai (yeh lock har driver par is employee ki concurrent
// filings ko serialise karta hai — PostgreSQL exclusion constraint sirf PG
// ka hai), overlap lock ke neeche dobara check hota hai, aur PG exclusion
// violation (SQLSTATE class 23) pakdi ja kar friendly overlap error ke
// tor par dikhayi jati hai, unhandled 500 ki bajaye.
        try {
            $leave = DB::transaction(function () use ($data) {
                Employee::where('id', $data['employee_id'])->lockForUpdate()->first();
                if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], null, $data['half_day'], $data['half_period'])) {
                    return null;
                }
// BALANCE check transaction ke ANDAR dobara chalao (lock ke baad) — do
// concurrent filings aik hi entitlement ke against pre-check se pehle dono
// pass kar gayi thi, aur doosri ne woh din reserve kar liye jo exist hi
// nahi karte. Null return karne se wohi friendly balance error milti hai
// jo neeche pre-check deta hai.
                foreach ($this->splitWorkingDaysByYear($data['from_date'], $data['to_date'], $data['half_day'], $targetEmployee) as $sliceYear => $sliceDays) {
                    $remaining = LeaveBalance::remainingFor($data['employee_id'], $data['type'], $sliceYear);
                    $reserved = $this->pendingDays($data['employee_id'], $data['type'], $sliceYear);
                    if ($sliceDays > $remaining - $reserved) {
                        return null;
                    }
                }
                $leave = Leave::create($data);
                $leave->status = 'pending';
                $leave->save();

                return $leave;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'from_date' => 'This employee already has a pending/approved leave on these dates (overlap).',
                ]);
            }
            throw $e;
        }
        if (! $leave) {
// Transaction ne null EITHER overlap ki wajah se diya YA lock ke neeche
// balance fail hone ki wajah se — dobara check karo ke kaun sa tha, taake
// error message imaandaar ho.
            if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], null, $data['half_day'], $data['half_period'])) {
                return back()->withInput()->withErrors([
                    'from_date' => 'This employee already has a pending/approved leave on these dates (overlap).',
                ]);
            }

            return back()->withInput()->withErrors([
                'to_date' => 'Balance exhausted — another leave was just filed against this balance and there are not enough days left for this one. Please reload and check the remaining balance.',
            ]);
        }

// Kisi AUR ki taraf se file ki gayi leave filer ke saath audit-log hoti hai,
// taake Haroon dekh sake ke kis ne file ki thi.
        $auditNew = $leave->toArray();
        if ((int) $leave->employee_id !== (int) ($user->employee_id ?? 0)) {
            $auditNew['filed_on_behalf_by_user_id'] = $user->id;
            $auditNew['filed_on_behalf_by'] = $user->name.' ('.$user->effectiveRole().')';
        }
        AuditLog::record('leave.created', $leave, null, $auditNew);

// Two-step approval: file ki gayi leave applicant ki department ke Department
// Head (step 1 un ka hai) aur HR/admin ko notify karti hai (woh pending leave
// direct approve kar sakte hain). Best-effort — notification fail ho jaye to
// bhi filing rollback nahi hoti.
        $this->notifyLeaveFiled($leave);

        return redirect()->route('leaves.index')
            ->with('success', 'Leave applied.');
    }

// GET /leaves/{id} READ-ONLY detail page render karta hai. Purana code har
// leave ko edit() par redirect karta tha, aur edit() decided leave ke owner
// ko 403 deta hai (aur rejected/cancelled leaves par sab ko) — is liye apni
// approved/rejected leave ka owner detail page ki bajaye 403 paata tha.
// Editing leaves.edit par hi rehti hai.
    /**
     * Aik leave ka READ-ONLY detail page — owner, approver ya department scope
     * ke andar wala user dekh sakta hai. leaves.show view return karta hai;
     * editing yahan nahi hoti.
     */
    public function show(Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);

        return view('leaves.show', [
            'leave' => $leave->load(['employee', 'decidedBy']),
// leaves/show par Edit gate leaves/index jaisa hai (owner / approver /
// status) — us ko bhi resolved owner id chahiye, authorizeLeaveEdit()
// jaisa.
            'isOwner' => $this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $leave->employee_id,
        ]);
    }

    /**
     * Leave edit karne ka form — sirf pending leave (ya admin/HR ki approved
     * leave correction); rejected/cancelled final hain aur owner apni decided
     * leave edit nahi kar sakta. leaves.edit view return karta hai.
     */
    public function edit(Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);
        $this->authorizeLeaveEdit($leave);

// Pending-only guard sab ke liye, update() jaisa. Rejected/cancelled leave
// sab ke liye final hai (admin bhi) — us ka edit form direct URL se bhi nahi
// khulna chahiye. Approved leave admin date correction ke liye khol sakta
// hai (jo update() mein use dobara pending kar deta hai), lekin owner KABHI
// nahi — owner ka apni approved leave edit karna self-decision hai, jo
// update() mein bhi blocked hai.
        if (in_array($leave->status, ['rejected', 'cancelled'], true)) {
            abort(403, 'A rejected/cancelled leave cannot be edited — a decided leave is final.');
        }
        if ($leave->status !== 'pending'
            && $this->actorEmployeeId() > 0
            && $this->actorEmployeeId() === (int) $leave->employee_id) {
            abort(403, 'You cannot edit your own decided leave — ask another admin to do it.');
        }
        if (! auth()->user()->canManageLeaves() && $leave->status !== 'pending') {
            abort(403, 'Only a pending leave can be edited — a decided leave is final.');
        }

// Staff-list leak fix: non-admin ko kabhi poori employee list nahi milti —
// sirf us ka apna linked record. View bhi non-admins se Employee aur Status
// fields chhupa deti hai.
        $user = auth()->user();
        $isAdmin = $user->isAdmin();

        return view('leaves.edit', [
            'leave' => $leave,
            'employees' => $isAdmin
                ? Employee::orderBy('name')->get()
                : ($user->employee ? collect([$user->employee]) : collect()),
            'isAdmin' => $isAdmin,
// Edit form wohi remaining/entitled/used balance box dikhata hai jo create
// dikhata hai, taake dates badalne wala dekh sake ke nayi dates fit hoti
// hain ya nahi, update() reject karne se pehle (guarded, ?? 0, create jaisa).
            'balances' => LeaveBalance::forEmployee((int) $leave->employee_id, Carbon::now()->year),
            'pendingByType' => $this->pendingByType($leave->employee_id, Carbon::now()->year),
            'takenByType' => $this->takenByType($leave->employee_id),
        ]);
    }

    /**
     * Leave update karta hai — dates/type/employee badalne par approved ya
     * head_approved leave wapas pending ho jati hai (decision clear, fresh
     * approval chahiye); balance `used` status change ke saath sync hota hai.
     * Transaction + leave/employee row locks ke saath chalta hai; leaves.index
     * par redirect karta hai.
     */
    public function update(Request $request, Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);
        $this->authorizeLeaveEdit($leave);

// Owner (admin ho ya na ho) apni KHUD ki leave ka employee_id KABHI nahi
// badal sakta, kisi bhi status mein. Usay colleague par badal kar phir
// approve karna self-approval bypass tha (blockSelfDecision
// leave.employee_id se compare karta hai, jo tab tak rewrite ho chuka hota).
// Apni leave par koi bhi employee_id change yahan 403 hai, validation se pehle.
// (Owner comparison actorEmployeeId() use karta hai — resolved id, email
// fallback ke saath unlinked login ke liye — kabhi hydrated users.employee_id
// nahi, jo unlinked owner ke liye NULL hota hai aur use apni leave transfer
// karne ya apni approved leave neeche wale guards se aage edit karne deta.)
        if ($this->actorEmployeeId() > 0
            && $this->actorEmployeeId() === (int) $leave->employee_id
            && (int) $request->input('employee_id', $leave->employee_id) !== (int) $leave->employee_id) {
            abort(403, 'You cannot transfer your leave to another employee.');
        }

// Non-admin sirf pending leave edit kar sakta hai — decided (approved/
// rejected) leave final hai. Decided leave delete/edit kar ke din wapas
// jeetna yahan band hai, sirf view mein nahi.
        if (! auth()->user()->canManageLeaves() && $leave->status !== 'pending') {
            abort(403, 'Only a pending leave can be edited — a decided leave is final.');
        }

// Decided leaves sab ke liye final hain: rejected/cancelled kabhi wapas
// edit nahi ho sakti (admin bhi).
        if (in_array($leave->status, ['rejected', 'cancelled'], true)) {
            abort(403, 'A rejected/cancelled leave cannot be edited — a decided leave is final.');
        }

// OWNER self-edit block: admin apni KHUD ki approved leave ki dates/type
// Edit se NAHI badal sakta, halanke doosre admin ki approved leave correct
// ki ja sakti hai (neeche re-pend hoti hai). Owner ko cancel + fresh apply
// karna hoga, ya doosra admin correction kare.
        if ($leave->status !== 'pending'
            && $this->actorEmployeeId() > 0
            && $this->actorEmployeeId() === (int) $leave->employee_id) {
            abort(403, 'You cannot edit the dates/type of your own approved leave — cancel it and apply for a new leave, or ask another admin to do it.');
        }

// 'status' yahan bilkul validate NAHI hota — edit form mein Status dropdown
// ab hai hi nahi (read-only badge, koi status field hi nahi — purana comment
// jo hidden status input ka daawa karta tha stale tha, woh input Round 4
// mein remove ho gaya tha). Edit se leave kabhi decide nahi ho sakti;
// approval sirf gated approve()/reject() buttons se hoti hai. Koi bhi
// submitted 'status' value validate() drop kar deta hai aur ignore hoti hai,
// jo Round 2 wala Edit se self-approval bypass poori tarah band kar deta
// hai, sirf gate karne ki bajaye.
        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
            'half_day' => 'nullable|boolean',
            'half_period' => 'nullable|in:first_half,second_half',
        ]);

// Non-admin leave ko doosre employee par move nahi kar sakta, form ne jo
// bhi bheja ho.
        if (! auth()->user()->isAdmin()) {
            $data['employee_id'] = $leave->employee_id;
        }

// Leave ko deactivated employee par move nahi kiya ja sakta.
        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive — the leave cannot be moved to them.',
            ]);
        }

// Half-day leave sirf aik hi din ki hoti hai.
        $data['half_day'] = $request->boolean('half_day');
        if ($data['half_day'] && $data['from_date'] !== $data['to_date']) {
            return back()->withInput()->withErrors([
                'to_date' => 'Half-day leave is only for a single day — From and To must be the same date.',
            ]);
        }
        if ($data['half_day'] && empty($data['half_period'])) {
            return back()->withInput()->withErrors([
                'half_period' => 'Choose which half of the day — First half (morning) or Second half (afternoon).',
            ]);
        }
        if (! $data['half_day']) {
            $data['half_period'] = null;
        }

        $oldStatus = $leave->status;

// APPROVED leave ki ADMIN correction: dates, type ya employee badalne se woh
// wapas PENDING ho jati hai, decision poori tarah clear ho kar, taake use
// fresh approval chahiye ho — admin decided leave ko chup chaap rewrite
// nahi kar sakta. Neeche wala approved -> non-approved adjustUsed() branch
// consumed din release kar deta hai. Sirf reason chhune se approved hi rehti hai.
// Two-step approval: HEAD-APPROVED leave bhi isi tarah correct hoti hai —
// Head ka step-1 decision clear ho jata hai aur leave wapas pending ho kar
// poora two-step flow dobara shuru karta hai. (Abhi kuch consume nahi hua
// tha, is liye balance release ki zaroorat nahi — reserved din pending leave
// ke tor par reserved hi rehte hain.)
        $rependApproved = false;
// Approved leave ki HR correction bhi use re-pend kar deti hai, bilkul admin
// correction ki tarah.
        if (auth()->user()->canManageLeaves() && in_array($oldStatus, ['approved', 'head_approved'], true)) {
            $datesOrTypeChanged = $data['type'] !== $leave->type
                || Carbon::parse($data['from_date'])->toDateString() !== Carbon::parse($leave->from_date)->toDateString()
                || Carbon::parse($data['to_date'])->toDateString() !== Carbon::parse($leave->to_date)->toDateString()
                || (int) $data['employee_id'] !== (int) $leave->employee_id
                || $data['half_day'] !== (bool) $leave->half_day;
            if ($datesOrTypeChanged) {
// 'status' aur decision fields ab mass-assignable NAHI hain (Leave::$fillable)
// — update() unhein $leave->update($data) ke baad neeche explicitly clear
// karta hai.
                $rependApproved = true;
            }
        }

        if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], $leave->id, $data['half_day'], $data['half_period'])) {
            return back()->withInput()->withErrors([
                'from_date' => 'This employee already has a pending/approved leave on these dates (overlap).',
            ]);
        }

// store() wali hi 0-working-day rejection — weekend half-day (ya weekend-only
// range) save nahi honi chahiye. (Approved-leave corrections neeche wala
// balance check skip karti hain, is liye yeh check har status ke liye
// chalna chahiye.)
        if ($this->leaveDays($data['from_date'], $data['to_date'], $data['half_day'], $leave->employee) <= 0) {
            return back()->withInput()->withErrors([
                'from_date' => $data['half_day']
                    ? 'A half-day leave cannot fall on an off day or a holiday — half-day only applies on a working day.'
                    : 'This range has no working day — leave cannot fall only on off days or holidays.',
            ]);
        }

// PENDING leave edit karna available balance se zyada grow nahi kar sakta
// (remaining minus doosri pending leaves ke reserved din). Approved-leave
// admin corrections yeh skip karti hain — un ke din neeche re-pend se release
// hote hain aur approve time par dobara check hote hain.
// Two-step approval: head_approved leave ke din RESERVED hain, consumed nahi
// — wohi check us par bhi lagta hai.
        if (in_array($leave->status, ['pending', 'head_approved'], true)) {
// Purana check poori edited range ko sirf from_date year par charge karta
// tha — Dec->Jan edit yahan pass ho kar approve time par fail ho sakta tha.
// Har calendar year ka slice us saal ke balance ke against check karo, store()
// ki tarah.
            foreach ($this->splitWorkingDaysByYear($data['from_date'], $data['to_date'], $data['half_day'], $leave->employee) as $editYear => $sliceDays) {
                $editRemaining = LeaveBalance::remainingFor($data['employee_id'], $data['type'], $editYear);
                $editReserved = $this->pendingDays($data['employee_id'], $data['type'], $editYear, $leave->id);
                $editAvailable = $editRemaining - $editReserved;
                if ($sliceDays > $editAvailable) {
                    return back()->withInput()->withErrors([
                        'to_date' => $editReserved > 0
                            ? "In year {$editYear}, only {$editRemaining} day(s) of this type's balance remain, of which {$editReserved} day(s) are already reserved for pending leave(s) — {$editAvailable} day(s) are available, and you requested {$sliceDays} day(s)."
                            : "In year {$editYear}, only {$editRemaining} day(s) of this type's balance remain, and you requested {$sliceDays} day(s).",
                    ]);
                }
            }
        }

        $oldType = $leave->type;
// $oldYear/$oldDays sirf remove ki gayi approved->approved branch parhti
// thi — ab compute nahi hote.
        $old = $leave->toArray();

// Status change aur neeche wala balance sync aik saath land hone chahiye,
// kabhi aadha nahi — poori mutation AIK transaction mein chalti hai (update()
// pehle transactional nahi thi). Employee row pehle lock hoti hai, jo is
// employee ki concurrent edits ko har driver par serialise karti hai. Agar
// balance cap adjustUsed() ke andar trip kare (BalanceExhaustedException),
// transaction rollback ho jata hai aur user ko 500 ki bajaye friendly error
// milti hai.
        try {
            return DB::transaction(function () use ($leave, $data, $old, $oldStatus, $oldType, $rependApproved) {
// Leave row khud kabhi lock nahi hoti thi aur us ka status transaction ke
// andar dobara parha nahi jata tha — approve()/reject()/cancel() ko P1-B
// pattern mil gaya tha, update() ko nahi. Stale pre-checks aur is commit ke
// darmiyan aane wali approval APPROVED row ki dates rewrite kar deti thi
// jab ke `used` abhi purani dates ko reflect karta tha. Pehle leave row lock
// karo aur status yahan dobara check karo: beech mein aane wala koi bhi
// decision edit ko abort kar deta hai (editor reload kare aur decided leave
// dekhe). Wohi lock neeche wale $rependApproved / adjustUsedSplit branches
// ko bhi asli status parhata hai, stale route-bound wala nahi.
                $lockedLeave = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
                if ($lockedLeave->status !== $oldStatus) {
                    return back()->withErrors(['leave' => 'This leave was just decided by someone else — please reload the list and check its current status before editing.']);
                }
                $leave->refresh();
// DONO employee rows lock karo (purani aur nayi — leave move ho sakti hai):
// release purane employee ko target karti hai, naya balance naye employee
// ka hai. Id ke order mein lock karo taake do concurrent edits lock order
// par deadlock na karein.
                Employee::whereIn('id', array_unique([(int) $leave->employee_id, (int) $data['employee_id']]))->orderBy('id')->lockForUpdate()->get();
// Overlap transaction ke ANDAR dobara check karo — do concurrent edits
// overlapping dates par pre-check se pehle dono pass kar gayi thi, aur kisi
// ne lock ke neeche dobara check nahi kiya (store() ke bar-aks). Hit hone
// par ValidationException throw hoti hai, jise Laravel wohi friendly
// back-with-errors response bana deta hai.
                if ($this->hasOverlap((int) $data['employee_id'], $data['from_date'], $data['to_date'], $leave->id, $data['half_day'] ?? false, $data['half_period'] ?? null)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['from_date' => 'This employee already has a pending/approved leave on these dates (overlap).']);
                }
// Pending edits ka balance check sirf transaction se PEHLE chalta tha — aik
// hi employee ki do alag pending leaves ki do concurrent edits dono pass kar
// ke over-reserve kar sakti thi. Yahan dobara check karo, employee + leave
// locks ke neeche, bilkul store() ki tarah (per calendar-year slice, minus
// doosri pending reservations). Two-step approval: head_approved leave ke
// liye bhi wohi — us ke din reserved hain, consumed nahi.
                if (in_array($leave->status, ['pending', 'head_approved'], true)) {
                    foreach ($this->splitWorkingDaysByYear($data['from_date'], $data['to_date'], $data['half_day'], $leave->employee) as $editYear => $sliceDays) {
                        $editRemaining = LeaveBalance::remainingFor($data['employee_id'], $data['type'], $editYear);
                        $editReserved = $this->pendingDays($data['employee_id'], $data['type'], $editYear, $leave->id);
                        if ($sliceDays > $editRemaining - $editReserved) {
                            throw \Illuminate\Validation\ValidationException::withMessages(['to_date' => "In year {$editYear}, only {$editRemaining} day(s) of this type's balance remain and this edit is {$sliceDays} day(s) (another edit may have just reserved the balance). Please reload and check."]);
                        }
                    }
                }
                $leave->update($data);
                if ($rependApproved) {
                    $leave->status = 'pending';
                    $leave->decided_by = null;
                    $leave->decided_at = null;
                    $leave->decision_note = null;
// HEAD decision bhi clear hone wale decision ka hissa hai — re-pended leave
// poora two-step flow dobara shuru karta hai, is liye stale head approver/
// note zinda nahi rehna chahiye (purana head warna aisi leave approve karta
// dikhai deta jo us ne nayi shakal mein kabhi dekhi hi nahi).
                    $leave->head_decided_by = null;
                    $leave->head_decided_at = null;
                    $leave->head_decision_note = null;
                    $leave->save();
                }

// `used` ko status change par sync karo: approved -> other purane type/year
// se din release karta hai, other -> approved naye type/year par consume
// karta hai.
// Cross-year fix: releases/consumptions purani range aur nayi range mein
// calendar year ke hisaab se split hote hain, taake Dec->Jan leave apne
// saare din aik saal par kabhi charge na kare.
// Teesri purani branch (approved -> approved, type/dates badle hon) REMOVE
// kar di gayi — woh dead code THI aur ghalat bhi. Approved leave par koi
// bhi date/type/employee/half-day change upar $rependApproved set kar deta
// hai, is liye yahan $leave->status 'pending' hota hai aur pehli branch
// purane din release kar deti hai; sirf reason chhune se type/dates
// unchanged rehte hain, is liye branch ki apni condition bhi false thi.
// Woh $leave->employee_id (NAYA employee) se release bhi karti thi,
// $old['employee_id'] ki bajaye — dead code mein baitha ghalat release.
// Release ab sirf pehli branch se hoti hai.
                if ($oldStatus === 'approved' && $leave->status !== 'approved') {
// PURANE employee ($old) se release karo — $leave ab naya employee_id
// rakhta hai agar leave move hui ho.
                    $this->adjustUsedSplit($old['employee_id'], $oldType, $old['from_date'], $old['to_date'], (bool) $old['half_day'], -1);
                } elseif ($oldStatus !== 'approved' && $leave->status === 'approved') {
                    $this->adjustUsedSplit($leave->employee_id, $leave->type, $leave->from_date, $leave->to_date, (bool) $leave->half_day, +1);
                }

                AuditLog::record('leave.updated', $leave, $old, $leave->fresh()->toArray());

                return redirect()->route('leaves.index')
                    ->with('success', $rependApproved
                        ? 'Leave updated — the approved leave is pending again and needs fresh approval.'
                        : 'Leave updated.');
            });
        } catch (BalanceExhaustedException $e) {
            return back()->withInput()->withErrors(['to_date' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
// Concurrent edit se PostgreSQL exclusion-constraint violation (SQLSTATE
// class 23) friendly overlap error honi chahiye, kabhi raw 500 nahi.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'from_date' => 'This employee already has a pending/approved leave on these dates (overlap).',
                ]);
            }
            throw $e;
        }
    }

    /**
     * Leave delete karta hai — sirf pending leave ka owner ya admin; approved
     * ya head_approved leave kabhi delete nahi hoti (Cancel karo). Transaction
     * + leave row lock ke saath delete karta hai, carry restore karta hai aur
     * audit-log karta hai; leaves.index par redirect karta hai.
     */
    public function destroy(Leave $leave)
    {
// Live-test fix #2 (REGRESSION): owner-delete 403 int-cast fix ke baad bhi
// zinda tha — woh fix is file mein maujood hai, phir bhi live test 403
// deta raha, is liye strict-!== diagnosis GHALAT thi. destroy() ab
// authorizeLeaveAccess() call hi nahi karta: woh generic gate destroy ki
// apni complete owner/admin rule ke saamne doosra, redundant decision
// point tha, aur 403 ka prime suspect hai. Ownership neeche actor ki linked
// employee id ki FRESH database read (actorEmployeeId()) se resolve hoti
// hai, kabhi in-memory user model se nahi — taake hydrated user par stale
// ya divergent employee_id owner ko dobara 403 na de. Allow/deny rule
// UNCHANGED hai: pending — owner ya admin; decided — sirf admin; approved
// — kabhi delete nahi (cancel karo).

// APPROVED leave KABHI delete nahi ho sakti — woh wapas sirf Cancel se jati
// hai, doosre approver ki decision note ke saath. HEAD-APPROVED leave ko bhi
// wohi treat karo — woh final approval ki taraf ja rahi decided leave hai,
// kabhi delete nahi (Cancel karo, jo carry restore karta hai).
        if (in_array($leave->status, ['approved', 'head_approved'], true)) {
            return back()->withErrors([
                'leave' => 'An approved leave cannot be deleted — cancel it instead (with a decision note, by another admin).',
            ]);
        }

// HR aur department managers doosre employee ki pending leave DELETE kar
// sakte the — authorizeLeaveAccess() har approver ko andar aane deta hai,
// aur purana code non-admins ko sirf non-pending leaves par rokta tha.
// Delete ab yeh hai: pending leave ka OWNER, ya ADMIN (koi bhi pending
// leave, ya rejected/cancelled clean-up ke tor par). HR / department
// managers leaves decide kar sakte hain, kisi aur ki delete kabhi nahi —
// woh Cancel use karte hain. Purani blockSelfDecision() call yahan owner
// ko apni KHUD ki pending leave delete karne par bhi ghalat 403 deti thi;
// woh allowed hai (sirf us ki apni request remove hoti hai aur koi balance
// din consume nahi hota).
// (isLeaveOwner(), neeche — actor ki apni identity ke signals mein se KOI
// bhi leave ki employee_id se match kare to woh owner hai, is liye aik
// divergent users.employee_id column owner ko kabhi 403 nahi de sakta.)
        $isOwner = $this->isLeaveOwner($leave);
        if ($leave->status === 'pending') {
            if (! $isOwner && ! auth()->user()->isAdmin()) {
                abort(403, 'Only the leave owner or an admin can delete a pending leave — HR and department managers cannot delete another employee\'s leave. Use Cancel instead.');
            }
        } elseif (! auth()->user()->isAdmin()) {
            abort(403, 'Only an admin can delete a rejected/cancelled leave — a decided leave is final for everyone else.');
        }

        $old = $leave->toArray();

// destroy() mutating leave actions mein AKELA tha jis mein transaction aur
// row lock NAHI tha — woh stale route-bound model se status parhta tha, phir
// delete kar deta tha. Upar wale check aur delete ke darmiyan aane wali
// approval APPROVED leave ko us ke consumed din release kiye baghair delete
// kar deti thi (balance hamesha ke liye over-consumed). Leave row ko
// transaction ke andar lock karo aur status wahan dobara check karo; beech
// mein aane wali approval delete ko refuse kar deti hai (cancel karo), aur
// audit row delete ke saath usi transaction mein land karti hai.
        return DB::transaction(function () use ($leave, $old) {
            $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
// LOCKED row par dobara check karo — head_approved bilkul approved ki tarah
// refuse hoti hai (Cancel karo); beech mein aane wali approval delete ko
// refuse kar deti hai aur consumed din intact rehte hain.
            if (in_array($locked->status, ['approved', 'head_approved'], true)) {
                return back()->withErrors([
                    'leave' => 'An approved leave cannot be deleted — it was just decided. Cancel it instead (with a decision note, by another admin).',
                ]);
            }
            $leave->refresh();
// PENDING leave delete karne se woh reservation free hoti hai jis ne rollover
// par earned carry ko suppress kiya tha — use restore karo, bilkul reject()/
// cancel() ki tarah, warna employee hamesha ke liye earned din kho deta hai.
// Doosre types / years ke liye no-op.
            $wasPending = $locked->status === 'pending';
            $deletedEmployeeId = (int) $locked->employee_id;
            $deletedType = $locked->type;
            $deletedYear = (int) Carbon::parse($locked->from_date)->format('Y');
            $leave->delete();
            if ($wasPending) {
                LeaveBalance::restoreCarryAfterRejection($deletedEmployeeId, $deletedType, $deletedYear);
            }

            AuditLog::record('leave.deleted', $leave, $old, null);

            return redirect()->route('leaves.index')
                ->with('success', 'Leave deleted.');
        });
    }

/**
 * Pending leave approve karna — two-step flow ka step 1.
 *
 * - Department Head (department_manager) apni department ki PENDING leave
 *   approve kare to status 'head_approved' hota hai ('approved' NAHI) aur
 *   koi balance consume NAHI hota — din bilkul pending leave ki tarah
 *   RESERVED rehte hain. Owner ko bataya jata hai ke Head ne approve kiya
 *   aur HR ko final approval ke liye bhej diya (kabhi sirf "approved" nahi),
 *   aur HR/admin ko final-approve karne ke liye notify kiya jata hai.
 * - HR/admin PENDING leave direct approve kare to seedha 'approved' hota
 *   hai, jaisa pehle tha, balance yahin consume hota hai.
 * - head_approved leave yahan KABHI approve nahi hoti — woh doosra step
 *   hai, finalApprove() (sirf HR/admin).
 * Kis ne decide kiya aur kab, record hota hai.
 */
    public function approve(Request $request, Leave $leave)
    {
        Gate::authorize('approve-leaves');
        $this->blockSelfDecision($leave);
// Department scope: doosri department ki leave 403 hai.
        $this->authorizeDepartmentDecision($leave);

// Decision time par pending-only + balance dobara check: 10 + 10 casual din
// ki do pending leaves 15-day entitlement se aage dono approve nahi honi
// chahiye. Pending leaves apne din reserve karti hain, is liye check
// remaining MINUS doosri pending leaves ke reserved din ke against hota hai
// — approve hone wali leave khud apni reservation se excluded hai.
        if ($leave->status !== 'pending') {
            return back()->withErrors(['leave' => $leave->status === 'head_approved'
                ? 'This leave was already approved by the Department Head — use Final Approve (HR) for the final decision, not Approve.'
                : 'Only a pending leave can be approved.']);
        }
// store() inactive employee ki filing refuse karta hai, lekin approve() ne
// kabhi check nahi kiya — leave pending rehte employee deactivate ho jaye to
// bhi approve ho sakti thi aur jaane wale ka balance consume ho jata tha.
// Yahan refuse karo, aur neeche transaction ke andar dobara check karo
// (decision ke saath race karne wali deactivation pre-check se slip nahi
// honi chahiye).
        $approveEmployee = Employee::find($leave->employee_id);
        if (! $approveEmployee || ! $approveEmployee->is_active) {
            return back()->withErrors(['leave' => 'This employee is inactive — the leave cannot be approved.']);
        }
// Approval path par DB overlap guard: aik hi dates ki doosri pending leave
// is ke baad approve ho sakti thi — yahan dobara check karo taake do
// overlapping leaves dono approved kabhi na hon. (PostgreSQL mein DB-level
// exclusion constraint bhi hai.)
// Live-test fix: hasOverlap() PENDING leaves bhi ginta hai, is liye do
// overlapping pending leaves mein se PEHLI approve karna refuse ho jata tha
// — doosri (abhi pending) leave pehli ko block karti thi, aur koi bhi kabhi
// approve nahi ho sakti thi. Approval ko sirf pehle se APPROVED leave block
// karni chahiye; pending overlap ki baari us waqt aati hai jab woh decide
// hoti hai (tab use yeh approved dikhai degi aur refuse ho jayegi).
// store()/update() ab bhi hasOverlap() use karte hain (pending +
// head_approved + approved): pending leave ke upar nayi leave file karna
// refuse hi rehta hai.
        if ($this->hasApprovedOverlap($leave->employee_id, $leave->from_date, $leave->to_date, $leave->id, (bool) $leave->half_day, $leave->half_period)) {
            return back()->withErrors(['leave' => 'This employee already has another approved leave on these dates (overlap) — handle that one first.']);
        }
        $approveDays = $this->leaveDays($leave->from_date, $leave->to_date, (bool) $leave->half_day, $leave->employee);
// Cross-year: har calendar year ka slice us saal ke remaining MINUS doosri
// pending reservations ke against check hota hai.
        foreach ($this->splitWorkingDaysByYear($leave->from_date, $leave->to_date, (bool) $leave->half_day, $leave->employee) as $sliceYear => $sliceDays) {
            $approveRemaining = LeaveBalance::remainingFor($leave->employee_id, $leave->type, $sliceYear);
            $approveReserved = $this->pendingDays($leave->employee_id, $leave->type, $sliceYear, $leave->id);
            $approveAvailable = $approveRemaining - $approveReserved;
            if ($sliceDays > $approveAvailable) {
                return back()->withErrors(['leave' => $approveReserved > 0
                    ? "Balance exhausted: in year {$sliceYear}, only {$approveRemaining} day(s) of this type remain, of which {$approveReserved} day(s) are already reserved for pending leave(s) — {$approveAvailable} day(s) are available, and this leave is {$sliceDays} day(s)."
                    : "Balance exhausted: in year {$sliceYear}, only {$approveRemaining} day(s) of this type remain, and this leave is {$sliceDays} day(s)."]);
            }
        }

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

// Upar wala balance check aur neeche wala balance update check-then-act the,
// bina transaction aur row lock ke — do approvers aik saath approve kar ke
// dono check pass kar ke balance over-consume kar sakte the. Decision +
// balance consumption ab AIK transaction mein chalte hain, aur adjustUsed()
// balance row lock karta hai (lockForUpdate), is liye doosri approval wait
// karti hai aur phir updated balance dobara parhti hai.
// Transaction ke andar wala dobara check bina row lock ke parhta tha, aur
// adjustUsed() mein lock ke baad entitled-cap dobara check nahi hota tha.
// Dono band hain: employee row pehle lock hoti hai (is employee ki concurrent
// decisions har driver par serialise hoti hain), aur adjustUsed() lock ke
// baad cap dobara check kar ke BalanceExhaustedException throw karta hai —
// yahan pakdi ja kar friendly error dikhayi jati hai, kabhi 500 nahi.
        try {
            return DB::transaction(function () use ($leave, $data) {
// P1-B: transaction ke andar LEAVE row khud lock karo aur status wahan
// dobara check karo (PunchCorrectionRequestController wala hi F-1 pattern).
// Purana code sirf employee row lock karta tha aur $leave->status stale
// route-bound model se parhta tha, is liye aik hi leave ki do concurrent
// approvals dono us ke din consume kar leti thi. Locked row hi sach hai.
                $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'pending') {
                    return back()->withErrors(['leave' => 'Only a pending leave can be approved — this leave was already decided.']);
                }
                $leave->refresh();
                Employee::where('id', $leave->employee_id)->lockForUpdate()->first();
// In-transaction half: upar wala is_active pre-check check-then-act hai —
// use employee lock ke neeche dobara check karo, taake decision ke saath
// race karne wali deactivation approval ko refuse kare, jaane wale ka
// balance consume karne ki bajaye.
                $lockedEmployee = Employee::where('id', $leave->employee_id)->first();
                if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                    return back()->withErrors(['leave' => 'This employee is inactive — the leave cannot be approved.']);
                }
// Transaction ke ANDAR overlap dobara check karo, employee lock ke baad. Do
// approvers aik hi waqt par do ALAG overlapping pending leaves approve kar
// rahe hon to dono upar wala pre-check pass kar lete hain; doosri is lock par
// serialise hoti hai aur use ab-approved leave yahan dekhni hi chahiye, warna
// dono approved ho jati hain. Neeche wala balance dobara check unchanged hai
// aur ab bhi chalta hai. Yahan bhi approved-only hai, upar wale pre-check
// ki tarah (update() hasOverlap() rakhta hai — pending + approved — kyunke
// edit se pending leave ke saath clash bhi nahi banna chahiye).
                if ($this->hasApprovedOverlap($leave->employee_id, $leave->from_date, $leave->to_date, $leave->id, (bool) $leave->half_day, $leave->half_period)) {
                    return back()->withErrors(['leave' => 'This employee already has another approved leave on these dates (overlap) — another approval just landed. Please reload the list and check.']);
                }
// Transaction ke ANDAR dobara check karo: upar wale pre-check ke baad aane
// wali concurrent approval yahan nazar aani chahiye, warna do approvals phir
// bhi aik hi balance over-consume kar sakti hain.
                foreach ($this->splitWorkingDaysByYear($leave->from_date, $leave->to_date, (bool) $leave->half_day, $leave->employee) as $sliceYear => $sliceDays) {
                    $remaining = LeaveBalance::remainingFor($leave->employee_id, $leave->type, $sliceYear);
                    $reserved = $this->pendingDays($leave->employee_id, $leave->type, $sliceYear, $leave->id);
                    if ($sliceDays > $remaining - $reserved) {
                        return back()->withErrors(['leave' => "Balance exhausted: in year {$sliceYear}, only {$remaining} day(s) of this type remain and this leave is {$sliceDays} day(s) (another approval may have just used the balance)."]);
                    }
                }
                $old = $leave->toArray();
// 'status' / decided_* ab mass-assignable NAHI hain (Leave::$fillable) —
// explicit assignment.
// (Purana $wasApproved flag lock ke BAAD $locked->status === 'approved'
// parhta tha jab ke lock pehle hi prove kar chuka tha ke status 'pending'
// hai — hamesha false, is liye `if (! $wasApproved)` guard bekaar tha.
// Single-consumption lock + upar wale dobara check par qaim hai, kisi flag
// par nahi. Remove kar diya, taake agla parhne wala gumrah na ho.)
//
// Two-step approval: KAUN decide karta hai, woh outcome tay karta hai.
// Department Head ki approval sirf step 1 hai — status 'head_approved', koi
// balance consumption NAHI (din pending leave ki tarah reserved rehte hain;
// pendingDays() head_approved ko bhi ginta hai). HR/admin ki approval final
// hai — status 'approved' aur balance YAHIN consume hota hai, jaisa pehle tha.
                $isHeadStep = auth()->user()->isDepartmentManager();
                $leave->status = $isHeadStep ? 'head_approved' : 'approved';
                $leave->decided_by = auth()->id();
                $leave->decided_at = now();
                $leave->decision_note = $data['decision_note'] ?? null;
                if ($isHeadStep) {
// Head decision head_decided_* mein rehti hai (naye columns) — finalApprove()
// decided_by/decided_at ko final approver se overwrite kar deta hai, is liye
// is ke baghair head approver ki identity usi waqt kho jati thi jab HR
// final-approve karta. Head note bhi isi wajah se alag rakha jata hai.
                    $leave->head_decided_by = auth()->id();
                    $leave->head_decided_at = now();
                    $leave->head_decision_note = $data['decision_note'] ?? null;
                }
                $leave->save();

                if ($isHeadStep) {
// Purana code employee ki active state YAHAN dobara check karta tha,
// $leave->save() ke BAAD — dead AUR nuqsan-deh: DB::transaction() ke andar
// se error return karne par bhi head approval COMMIT ho jati thi, is liye
// user ko "cannot be approved" dikhta tha jab ke leave head_approved thi.
// Wohi check save se PEHLE hi chalta hai ($lockedEmployee, in-transaction,
// employee lock ke neeche) aur head step ko bhi cover karta hai — is liye
// yeh block delete hai, move nahi hua.
                    AuditLog::record('leave.head_approved', $leave, $old, $leave->fresh()->toArray());
// Owner wording: "approved by your Department Head and sent to HR for final
// approval" — step 1 par KABHI sirf "approved" nahi.
                    $this->notifyLeaveOwner($leave, 'head_approved');
// HR/admin ko pata hona chahiye ke aik leave un ki final approval ka wait
// kar rahi hai.
                    $this->notifyHrAdminsOfHeadApproval($leave);

                    return redirect()->route('leaves.index')
                        ->with('success', 'Leave approved by Department Head — sent to HR for final approval.');
                }

// Approve karne se balance ke din consume hote hain, calendar year ke
// hisaab se split (cross-year fix).
                $this->adjustUsedSplit($leave->employee_id, $leave->type, $leave->from_date, $leave->to_date, (bool) $leave->half_day, +1);

                AuditLog::record('leave.approved', $leave, $old, $leave->fresh()->toArray());
                $this->notifyLeaveOwner($leave, 'approved');

                return redirect()->route('leaves.index')
                    ->with('success', 'Leave approved.');
            });
        } catch (BalanceExhaustedException $e) {
            return back()->withErrors(['leave' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
// Concurrent approval app-level overlap aur balance checks pass karne ke
// baad bhi DB unique/exclusion guard (PG exclusion constraint, ya balance
// unique index) trip kar sakti hai — pehle woh raw 500 ban jati thi.
// Friendly "already exists / already decided" error dikhao; koi aur DB
// error phir bhi throw hoti hai.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withErrors(['leave' => 'This leave could not be approved — another leave for the same dates was just approved, or the balance was just used by another approval. Please reload the list and check.']);
            }
            throw $e;
        }
    }

/**
 * Final approval — two-step flow ka step 2.
 *
 * Sirf HR/admin (Gate 'final-approve-leaves'): Department Head yahan 403
 * paata hai, apni department ke liye bhi — us ka step step 1 hai (approve()
 * -> head_approved), yeh kabhi nahi. head_approved leave ko 'approved' par
 * le jata hai aur SIRF tab balance consume karta hai, adjustUsedSplit(+1)
 * se. Balance is step par DOBARA check hota hai (remaining minus doosri
 * pending reservations, yeh leave excluded) — step 1 par fit hone wala
 * balance ab fit na bhi ho. approve() wala hi transaction + leave-row-lock
 * + overlap dobara check pattern, taake aik hi leave ki do final approvals
 * kabhi dono us ke din consume na kar sakein.
 */
    public function finalApprove(Request $request, Leave $leave)
    {
        Gate::authorize('final-approve-leaves');
        $this->blockSelfDecision($leave);

// Head approver kabhi final approval bhi nahi de sakta — aik shakhs leave
// ko dono steps se nahi le ja sakta (corrections aur shift changes wala hi
// rule). Aaj ke roles se unreachable hai (department manager ka effective
// role kabhi admin/HR nahi hota), lekin phir bhi yahan enforce hai taake
// future mein role change dono steps ko chup chaap aik mein na mila de.
        if ($leave->head_decided_by !== null && (int) $leave->head_decided_by === (int) auth()->id()) {
            return back()->withErrors(['leave' => 'You already approved this leave as Department Head — final approval must come from another HR approver or admin.']);
        }

        if ($leave->status !== 'head_approved') {
            return back()->withErrors(['leave' => $leave->status === 'pending'
                ? 'This leave is still pending — the Department Head approves it first, then HR final-approves it here.'
                : 'Only a head-approved leave can be final-approved.']);
        }
        $finalEmployee = Employee::find($leave->employee_id);
        if (! $finalEmployee || ! $finalEmployee->is_active) {
            return back()->withErrors(['leave' => 'This employee is inactive — the leave cannot be final-approved.']);
        }
        if ($this->hasApprovedOverlap($leave->employee_id, $leave->from_date, $leave->to_date, $leave->id, (bool) $leave->half_day, $leave->half_period)) {
            return back()->withErrors(['leave' => 'This employee already has another approved leave on these dates (overlap) — handle that one first.']);
        }
// Final time par balance dobara check: head approval ne sirf din RESERVE
// kiye the — tab se doosri approval ne balance consume kar liya ho sakta
// hai. approve() wale hi per-year slices.
        foreach ($this->splitWorkingDaysByYear($leave->from_date, $leave->to_date, (bool) $leave->half_day, $leave->employee) as $sliceYear => $sliceDays) {
            $finalRemaining = LeaveBalance::remainingFor($leave->employee_id, $leave->type, $sliceYear);
            $finalReserved = $this->pendingDays($leave->employee_id, $leave->type, $sliceYear, $leave->id);
            $finalAvailable = $finalRemaining - $finalReserved;
            if ($sliceDays > $finalAvailable) {
                return back()->withErrors(['leave' => $finalReserved > 0
                    ? "Balance exhausted: in year {$sliceYear}, only {$finalRemaining} day(s) of this type remain, of which {$finalReserved} day(s) are already reserved for pending leave(s) — {$finalAvailable} day(s) are available, and this leave is {$sliceDays} day(s)."
                    : "Balance exhausted: in year {$sliceYear}, only {$finalRemaining} day(s) of this type remain, and this leave is {$sliceDays} day(s)."]);
            }
        }

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        try {
            return DB::transaction(function () use ($leave, $data) {
                $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'head_approved') {
                    return back()->withErrors(['leave' => 'Only a head-approved leave can be final-approved — this leave was already decided.']);
                }
// Head != final check, transaction ke andar LOCKED row par dobara check
// (head approval jo final approval ke saath race kar rahi ho, upar wale
// pre-check se slip nahi honi chahiye).
                if ($locked->head_decided_by !== null && (int) $locked->head_decided_by === (int) auth()->id()) {
                    return back()->withErrors(['leave' => 'You already approved this leave as Department Head — final approval must come from another HR approver or admin.']);
                }
                $leave->refresh();
                Employee::where('id', $leave->employee_id)->lockForUpdate()->first();
                $lockedEmployee = Employee::where('id', $leave->employee_id)->first();
                if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                    return back()->withErrors(['leave' => 'This employee is inactive — the leave cannot be final-approved.']);
                }
                if ($this->hasApprovedOverlap($leave->employee_id, $leave->from_date, $leave->to_date, $leave->id, (bool) $leave->half_day, $leave->half_period)) {
                    return back()->withErrors(['leave' => 'This employee already has another approved leave on these dates (overlap) — another approval just landed. Please reload the list and check.']);
                }
                foreach ($this->splitWorkingDaysByYear($leave->from_date, $leave->to_date, (bool) $leave->half_day, $leave->employee) as $sliceYear => $sliceDays) {
                    $remaining = LeaveBalance::remainingFor($leave->employee_id, $leave->type, $sliceYear);
                    $reserved = $this->pendingDays($leave->employee_id, $leave->type, $sliceYear, $leave->id);
                    if ($sliceDays > $remaining - $reserved) {
                        return back()->withErrors(['leave' => "Balance exhausted: in year {$sliceYear}, only {$remaining} day(s) of this type remain and this leave is {$sliceDays} day(s) (another approval may have just used the balance)."]);
                    }
                }
                $old = $leave->toArray();
                $leave->status = 'approved';
                $leave->decided_by = auth()->id();
                $leave->decided_at = now();
                $leave->decision_note = $data['decision_note'] ?? null;
                $leave->save();

// Final approval balance ke din consume karti hai, calendar year ke hisaab
// se split (cross-year fix) — head approval ne kuch consume nahi kiya tha,
// is liye yeh akeli consumption hai.
                $this->adjustUsedSplit($leave->employee_id, $leave->type, $leave->from_date, $leave->to_date, (bool) $leave->half_day, +1);

                AuditLog::record('leave.final_approved', $leave, $old, $leave->fresh()->toArray());
// Final wording: leave AB approved hai.
                $this->notifyLeaveOwner($leave, 'approved');

                return redirect()->route('leaves.index')
                    ->with('success', 'Leave finally approved — balance days consumed.');
            });
        } catch (BalanceExhaustedException $e) {
            return back()->withErrors(['leave' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withErrors(['leave' => 'This leave could not be final-approved — another leave for the same dates was just approved, or the balance was just used by another approval. Please reload the list and check.']);
            }
            throw $e;
        }
    }

/**
 * PENDING ya HEAD-APPROVED leave reject karna — reason note lazmi hai.
 * Approved leave Cancel se wapas jati hai, Reject se kabhi nahi: approved
 * leave reject karne se us ke din chup chaap release ho jate aur decision
 * rewrite ho jata tha. Pending rejection kuch consume nahi karti, is liye
 * yahan koi balance release nahi hai.
 *
 * Two-step approval: HEAD-APPROVED leave sirf HR/admin reject kar sakta
 * hai (final step) — Department Head 403 paata hai, apni department ke
 * liye bhi: us ka decision step 1 par ho chuka tha. head_approved leave
 * reject karna final hai aur kuch consume nahi karta (head approval ne
 * sirf reserve kiya tha).
 */
    public function reject(Request $request, Leave $leave)
    {
        Gate::authorize('approve-leaves');
        $this->blockSelfDecision($leave);
// Department scope: doosri department ki leave 403 hai.
        $this->authorizeDepartmentDecision($leave);

        if (! in_array($leave->status, ['pending', 'head_approved'], true)) {
            return back()->withErrors(['leave' => 'Only a pending or head-approved leave can be rejected — an approved leave goes back via Cancel, not Reject.']);
        }
// Department Head ka decision sirf step 1 hai — leave head_approved hote hi
// use sirf HR/admin reject kar sakta hai (final step).
        if ($leave->status === 'head_approved' && auth()->user()->isDepartmentManager()) {
            abort(403, 'This leave was already approved by the Department Head — only HR can reject it now (final decision).');
        }

        $data = $request->validate([
            'decision_note' => 'required|string|max:1000',
        ]);

// reject() mein transaction aur lock bilkul NAHI tha — do concurrent rejects
// dono likh dete the, aur aik reject approve() ke pre-check aur us ke commit
// ke darmiyan land kar ke approved leave par 'leave.rejected' audit row
// chhor deta tha. Ab approve() wala hi leave-row-lock pattern hai.
        return DB::transaction(function () use ($leave, $data) {
            $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['pending', 'head_approved'], true)) {
                return back()->withErrors(['leave' => 'Only a pending or head-approved leave can be rejected — this leave was already decided.']);
            }
// Head rules + employee ki active state LOCKED row par dobara check karo,
// sirf pre-transaction nahi — rejection ke saath race karne wali head
// approval (ya deactivation) use refuse karni chahiye.
            if ($locked->status === 'head_approved' && auth()->user()->isDepartmentManager()) {
                return back()->withErrors(['leave' => 'This leave was already approved by the Department Head — only HR can reject it now (final decision).']);
            }
            $lockedEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
            if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                return back()->withErrors(['leave' => 'This employee is inactive — the leave cannot be rejected.']);
            }
            $leave->refresh();

            $old = $leave->toArray();
// 'status' / decided_* ab mass-assignable NAHI hain (Leave::$fillable) —
// explicit assignment.
            $leave->status = 'rejected';
            $leave->decided_by = auth()->id();
            $leave->decided_at = now();
            $leave->decision_note = $data['decision_note'];
            $leave->save();

// Year-end rollover ke BAAD reject hone wali pending leave ke din rollover
// time par earned carry se subtract ho gaye the — reservation khatam hote hi
// carry ab restore karo (casual/sick ke liye no-op, aur jab abhi koi rollover
// chala hi na ho).
            LeaveBalance::restoreCarryAfterRejection((int) $leave->employee_id, $leave->type, (int) Carbon::parse($leave->from_date)->format('Y'));

            AuditLog::record('leave.rejected', $leave, $old, $leave->fresh()->toArray());
            $this->notifyLeaveOwner($leave, 'rejected');

            return redirect()->route('leaves.index')
                ->with('success', 'Leave rejected.');
        });
    }

/**
 * Leave cancel karna.
 *
 * PENDING leave: owner ya approver (admin/HR) cancel kar sakta hai; koi
 * self-decision block nahi — apni pending request cancel karna sirf apni
 * request remove karta hai, aur koi balance din consume nahi karta.
 *
 * HEAD-APPROVED leave (two-step approval): bilkul pending leave ki tarah
 * cancel hoti hai — owner ya approver (apni department ka Department Head,
 * ya HR/admin) cancel kar sakta hai, aur kuch release nahi hota kyunke head
 * approval ne koi balance din consume nahi kiye the.
 *
 * APPROVED leave: SIRF admin (Gate 'approve-leaves') aur SIRF owner ke
 * ilawa koi aur — blockSelfDecision() lagta hai. Approved leave KABHI
 * reject nahi hoti; us ka wapas jaane ka akela rasta Cancel hai, mandatory
 * decision note ke saath, decided_by/decided_at set, status 'cancelled'
 * aur consumed balance din release. Pending-cancel ko note nahi chahiye
 * (default 'Cancelled by ...' hota hai).
 */
    public function cancel(Request $request, Leave $leave)
    {
        $user = auth()->user();
// Ownership actorEmployeeId() se — unlinked owner (email se match hone wala
// employee record) bhi apni pending leave cancel kar sakta hai.
        $isOwner = $this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $leave->employee_id;
        $canDecide = Gate::allows('approve-leaves');
// Department scope: department manager sirf apni department ki leaves cancel
// kar sakta hai (apni leave cancel karne wala owner hamesha pass karta hai —
// woh us ki apni department mein hi hai).
        if ($canDecide) {
            $this->authorizeDepartmentDecision($leave);
        }

        if (in_array($leave->status, ['pending', 'head_approved'], true)) {
            if (! $isOwner && ! $canDecide) {
                abort(403, 'You can only cancel your own leave.');
            }

// Pending-cancel mein bhi transaction / lock nahi tha — do concurrent cancels
// dono duplicate audit rows likh dete the.
            return DB::transaction(function () use ($leave, $user) {
                $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
                if (! in_array($locked->status, ['pending', 'head_approved'], true)) {
                    return back()->withErrors(['leave' => 'Only a pending or head-approved leave can be cancelled this way — this leave was already decided.']);
                }
                $leave->refresh();

                $old = $leave->toArray();
// 'status' / decided_* ab mass-assignable NAHI hain (Leave::$fillable) —
// explicit assignment.
                $leave->status = 'cancelled';
                $leave->decided_by = $user->id;
                $leave->decided_at = now();
                $leave->decision_note = 'Cancelled by ' . $user->name . ' (' . $user->effectiveRole() . ')';
                $leave->save();

// reject() wala hi carry restore — rollover ke baad cancel hone wali pending
// leave us reservation ko free karti hai jis ne earned carry ko suppress
// kiya tha.
                LeaveBalance::restoreCarryAfterRejection((int) $leave->employee_id, $leave->type, (int) Carbon::parse($leave->from_date)->format('Y'));

                AuditLog::record('leave.cancelled', $leave, $old, $leave->fresh()->toArray());
                $this->notifyLeaveOwner($leave, 'cancelled');

                return redirect()->route('leaves.index')
                    ->with('success', 'Leave cancelled.');
            });
        }

        if ($leave->status === 'approved') {
            Gate::authorize('approve-leaves');
// Admin apni KHUD ki approved leave cancel NAHI kar sakta — decided_by woh
// khud hota aur balance din wapas usi ko milte.
            $this->blockSelfDecision($leave);

            $data = $request->validate([
                'decision_note' => 'required|string|max:1000',
            ]);

// approve() wala hi transaction + row-lock rule: status change aur balance
// release aik saath land hone chahiye, kabhi aadhe nahi.
            return DB::transaction(function () use ($leave, $user, $data) {
// P1-B: LEAVE row lock karo aur 'approved' transaction ke andar dobara check
// karo — purana code yahan kuch lock nahi karta tha, is liye aik hi approved
// leave ki do concurrent cancels dono us ke din release kar deti thi (double
// release).
                $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'approved') {
                    return back()->withErrors(['leave' => 'Only an approved leave can be cancelled this way — this leave was already decided.']);
                }
                $leave->refresh();
                Employee::where('id', $leave->employee_id)->lockForUpdate()->first();
                $old = $leave->toArray();
// 'status' / decided_* ab mass-assignable NAHI hain (Leave::$fillable) —
// explicit assignment.
                $leave->status = 'cancelled';
                $leave->decided_by = $user->id;
                $leave->decided_at = now();
                $leave->decision_note = $data['decision_note'];
                $leave->save();
// Approved leave ne jo din consume kiye the, woh release karo, calendar year
// ke hisaab se split (cross-year fix).
                $this->adjustUsedSplit($leave->employee_id, $leave->type, $leave->from_date, $leave->to_date, (bool) $leave->half_day, -1);

// Pending branches wala hi carry restore — yeh leave rollover time par
// PENDING ho sakti thi (us ke din reserved, carry suppressed) aur approve
// us ke baad hi hui ho; cancel karne se din dobara free hote hain, is liye
// suppressed carry wapas aata hai.
                LeaveBalance::restoreCarryAfterRejection((int) $leave->employee_id, $leave->type, (int) Carbon::parse($leave->from_date)->format('Y'));

                AuditLog::record('leave.cancelled', $leave, $old, $leave->fresh()->toArray());
                $this->notifyLeaveOwner($leave, 'cancelled');

                return redirect()->route('leaves.index')
                    ->with('success', 'Approved leave cancelled — balance days have been returned.');
            });
        }

        return back()->withErrors(['leave' => 'Only a pending, head-approved or approved leave can be cancelled — a rejected/cancelled leave is final.']);
    }

/**
 * Leave decision ki in-app notification: yeh database notification hai, nav
 * bell aur notifications list mein dikhti hai — is ke liye email/SMTP nahi
 * chahiye. Leave owner ke linked login account ko notify karti hai; unlinked
 * employee ko bas koi notification nahi milti. Best-effort: notification
 * fail ho jaye to bhi decision rollback nahi hota.
 */
    protected function notifyLeaveOwner(Leave $leave, string $action): void
    {
        try {
            $owner = \App\Models\User::where('employee_id', $leave->employee_id)->first();
            if ($owner) {
                $owner->notify(new LeaveDecisionNotification($leave->fresh(), $action));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Leave decision notification failed: '.$e->getMessage());
        }
    }

/**
 * Filing notification (two-step approval): applicant ki department ke
 * Department Head aur HR/admin ko bataya jata hai ke leave file hui hai.
 * Filer khud skip hota hai (use pata hai). Best-effort: notification fail
 * ho jaye to bhi filing rollback nahi hoti.
 */
    protected function notifyLeaveFiled(Leave $leave): void
    {
        try {
            $departmentId = (int) ($leave->employee?->department_id ?? 0);
            foreach (User::with('employee')->get() as $user) {
                if ((int) $user->id === (int) auth()->id()) {
                    continue;
                }
                if (! $user->isActiveAccount()) {
                    continue;
                }
                $isHeadOfDept = $user->isDepartmentManager()
                    && $departmentId > 0
                    && $user->managedDepartmentId() === $departmentId;
                $isHrOrAdmin = $user->isAdmin() || $user->isHr();
                if ($isHeadOfDept || $isHrOrAdmin) {
                    $user->notify(new \App\Notifications\LeaveFiledNotification($leave->fresh()));
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Leave filed notification failed: '.$e->getMessage());
        }
    }

/**
 * Head-approval notification (two-step approval): HR/admin ko bataya jata
 * hai ke Department Head ne leave approve ki hai, taake unhein pata ho ke
 * woh un ki final approval ka wait kar rahi hai. notifyLeaveOwner() ki
 * tarah best-effort.
 */
    protected function notifyHrAdminsOfHeadApproval(Leave $leave): void
    {
        try {
            foreach (User::with('employee')->get() as $user) {
                if (! $user->isActiveAccount()) {
                    continue;
                }
                if ($user->isAdmin() || $user->isHr()) {
                    $user->notify(new \App\Notifications\LeaveHeadApprovedNotification($leave->fresh()));
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Leave head-approved notification failed: '.$e->getMessage());
        }
    }

/**
 * IDOR scope check: approver (admin YA HR — Gate 'approve-leaves') koi bhi
 * leave khol sakta hai; department manager sirf APNI department ki leaves
 * (direct URL / IDOR bhi), warna 403; baaki sab sirf apni leaves, warna 403.
 * (Purana isAdmin()-only check HR ko andha kar deta tha — HR woh leaves khol
 * hi nahi sakta tha jo use approve karni thi.)
 */
/**
 * Department manager sirf view + decide karta hai — woh apni department ki
 * leaves approve/reject/cancel kar sakta hai, lekin colleague ki leave KABHI
 * edit nahi kar sakta (dates, type ya employee). Editing admin/HR correction
 * hai, ya owner ki apni pending leave. Manager ki APNI pending leave edit
 * karna phir bhi allowed hai (kisi bhi employee wala hi owner path).
 */
    protected function authorizeLeaveEdit(Leave $leave): void
    {
        $user = auth()->user();
        if ($user->isDepartmentManager()
            && $this->actorEmployeeId() !== (int) $leave->employee_id) {
            abort(403, 'A department manager cannot edit another employee\'s leave — view and decide only. Ask an admin or HR to correct it.');
        }
    }

/**
 * Kya acting user is leave ka owner hai? (Owner-delete regression —
 * linked owner aur unlinked owner dono apni pending leave ke DELETE par 403
 * paate the.)
 *
 * ROOT CAUSE (commit history se verify hua): destroy() wala fix (authorize-
 * LeaveAccess hata diya, ownership fresh DB read se) aur email fallback
 * DONO is file mein abhi maujood hain — kisi baad wali parallel push ne
 * unhein overwrite nahi kiya. Regression is liye lost fix NAHI hai: woh
 * single-source design khud hai. destroy() sirf AIK identity signal par
 * bharosa karta tha — users.employee_id fresh DB se parha hua — aur email
 * fallback sirf tab chalta tha jab woh link NULL ho, kabhi tab nahi jab us
 * mein GHALAT non-zero value ho. Us aik column mein koi bhi divergence
 * (link jo seeder/sync ne dobara banaya hi nahi, ya migration ki duplicate-
 * link cleanup jis ne har employee par sirf pehle link ke ilawa sab ko NULL
 * kar diya) asli owner ko 403 de deta hai. Owner is liye login ke carry
 * kiye hue HAR identity signal se resolve hota hai, aur KOI bhi match owner
 * bana deta hai: fresh-DB linked id (actorEmployeeId(), email fallback ke
 * saath), hydrated users.employee_id, aur user->employee relation se milne
 * wala linked employee record. Har signal actor ka APNA record hai, is liye
 * union kisi doosre employee ki leave kabhi nahi de sakta — woh sirf aik
 * divergent column ko owner par veto karne se rokta hai. Allow/deny rule
 * UNCHANGED hai: pending — owner ya admin; decided — sirf admin; approved/
 * head_approved — kabhi delete nahi.
 */
    protected function isLeaveOwner(Leave $leave): bool
    {
        $target = (int) $leave->employee_id;
        if ($target <= 0) {
            return false;
        }
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        $candidates = array_filter([
            $this->actorEmployeeId(),
            (int) ($user->employee_id ?? 0),
            (int) ($user->employee?->id ?? 0),
        ]);

        return in_array($target, $candidates, true);
    }

/**
 * Acting user ki linked employee id, database se FRESH parhi hui (live-test
 * fix #2 — destroy() dekho). Is controller mein ownership decisions DB ki
 * sachchai use karti hain, in-memory user model ki employee_id kabhi nahi:
 * live owner-delete test do dafa 403 deta raha jab ke is controller ki har
 * in-memory comparison sahi parh rahi thi, is liye hydrated value par ab
 * ownership decision ke liye bharosa nahi hota.
 *
 * Jab users.employee_id NULL ho (unlinked login — UI se ban sakta hai, aur
 * seeder dobara run par re-link kabhi karta nahi tha), fallback woh employee
 * record hai jis ki email login ki email se match karti hai. Employees.email
 * unique hai, is liye match mein koi ambiguity nahi, aur fallback sirf
 * login ke APNE record ke liye ownership ADD karta hai — kisi aur ki leave
 * kabhi nahi deta. Jis login ka na link ho na match karne wala employee
 * record, use 0 milta hai aur woh kuch own nahi karta (fail closed, jaisa
 * pehle tha).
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

    /**
     * Aik leave kholne/edit karne ki access check: approver (Gate
     * 'approve-leaves') koi bhi leave khol sakta hai (department manager apni
     * department tak scoped); baaki sab sirf apni leave, warna 403. Kuch
     * return nahi karta — galat access par abort(403) karta hai.
     */
    protected function authorizeLeaveAccess(Leave $leave): void
    {
        if (Gate::allows('approve-leaves')) {
            if (auth()->user()->isDepartmentManager()) {
                $this->authorizeDepartmentDecision($leave);
            }

            return;
        }

// Live-test fix #2 (REGRESSION): int-cast fix maujood hai, phir bhi live
// owner-delete test 403 deta raha — is liye comparison ke types kabhi wajah
// nahi thi. Ownership ab FRESH database read (actorEmployeeId()) se resolve
// hoti hai, in-memory user model ki employee_id se nahi, is gate mein aur
// destroy() mein. Rule wohi hai, hydrated sachchai ki bajaye DB ki sachchai.
        if ($this->actorEmployeeId() !== (int) $leave->employee_id) {
            abort(403, 'You can only view/edit your own leave.');
        }
    }

/**
 * Leave DECISIONS (approve / reject / cancel) aur access ke liye department
 * scope: department manager doosri department ki leave decide, khol ya edit
 * kare to 403 milta hai. Admin aur global HR unscoped hain. blockSelfDecision()
 * us ke upar bhi lagta hai — department manager apni leave kabhi decide nahi
 * kar sakta.
 */
    protected function authorizeDepartmentDecision(Leave $leave): void
    {
        $user = auth()->user();
        if (! $user->isDepartmentManager()) {
            return;
        }

        $managed = $user->managedDepartmentId();
        if ($managed === null || (int) ($leave->employee?->department_id ?? 0) !== $managed) {
            abort(403, 'You can only approve/reject/cancel leaves of your own department.');
        }
    }

/**
 * Koi bhi apni leave request approve, reject, cancel ya delete nahi karta.
 * Self-decision 403 hai, bilkul cross-department decision
 * (authorizeDepartmentDecision) aur update() mein owner employee_id change
 * ki tarah — purana redirect-with-error har doosre scope denial se
 * inconsistent tha, aur apni leave par Approve/Reject buttons views mein ab
 * chhupe hote hain, is liye self-decision sirf direct request se hi aa sakti
 * hai. Abort karta hai, kuch return nahi karta.
 */
    protected function blockSelfDecision(Leave $leave): void
    {
// Ownership actorEmployeeId() se — resolved id, unlinked login ke liye email
// fallback ke saath. Unlinked approver jis ki email applicant ke employee
// record se match karti hai, phir bhi applicant hi hai, aur apni leave decide
// nahi kar sakta.
        $actorEmployeeId = $this->actorEmployeeId();
        if ($actorEmployeeId > 0 && $actorEmployeeId === (int) $leave->employee_id) {
            abort(403, 'You cannot approve, reject, cancel or delete your own leave — ask another admin to decide it.');
        }

// Leave ki CURRENT employee_id apply karne ke baad rewrite ho sakti hai —
// check karo ke ORIGINALLY kis ne apply kiya tha (leave.created audit entry
// pehli employee_id rakhti hai). Agar approver original applicant tha, to
// employee_id change ke baad bhi yeh self-decision hi hai. (update() ab
// owner ki kisi bhi employee_id change ko seedha 403 deta hai, is liye bypass
// dono taraf se band hai; yeh doosra lock hai.)
        $created = AuditLog::where('action', 'leave.created')
            ->where('auditable_type', Leave::class)
            ->where('auditable_id', $leave->id)
            ->orderByDesc('id')
            ->first();
        $originalEmployeeId = $created?->new_values['employee_id'] ?? null;
        if ($originalEmployeeId && $actorEmployeeId > 0
            && (int) $originalEmployeeId === $actorEmployeeId) {
            abort(403, 'You cannot decide your own leave — ask another admin to decide it. (Original applicant check)');
        }
    }

/**
 * Leave ke working days ki ginti (from_date..to_date), sirf Mon–Fri — Sat/Sun
 * kabhi count nahi hote (ReportController pehle se working days hi ginta
 * tha, is liye leave counts aur payroll report ab disagree nahi karte).
 * Float return karta hai kyunke half-day leave 0.5 ginti hai: half-day leave
 * aik hi din ki hoti hai, is liye woh 0.5 hoti hai jab woh din working day
 * ho, 0 jab woh weekend ya holiday par pare. Holidays table se holidays bhi
 * exclude hote hain.
 */
    /**
     * Schedule (2026-12-05): leave ke din is employee ke APNE
     * schedule se ginte hain (WorkSchedule) — off din par leave
     * balance kharch nahi hota. Employee na diya ho to purana
     * Mon-Fri rule (backward compatibility).
     */
    protected function leaveDays($from, $to, bool $halfDay = false, ?Employee $employee = null): float
    {
        if ($employee) {
            return \App\Services\WorkSchedule::workingDaysInRange($employee, $from, $to, $halfDay);
        }
        $start = Carbon::parse($from);
        $end = Carbon::parse($to);
        $holidays = Holiday::datesBetween($start->toDateString(), $end->toDateString());
        $days = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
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
 * Leave ke working days CALENDAR YEAR ke hisaab se split: [year => days].
 * 2026-12-30 se 2027-01-02 ki leave apne December ke din 2026 par aur
 * January ke din 2027 par charge karti hai — kabhi sab from_date year par
 * nahi (cross-year fix). Half-day aik hi din ki hoti hai: us din ke saal
 * mein 0.5 (weekend par pare to 0).
 */
    /**
     * Schedule (2026-12-05): employee diya ho to WorkSchedule se
     * (uske apne off days), warna purana Mon-Fri rule.
     */
    protected function splitWorkingDaysByYear($from, $to, bool $halfDay = false, ?Employee $employee = null): array
    {
        if ($employee) {
            return \App\Services\WorkSchedule::workingDaysByYear($employee, $from, $to, $halfDay);
        }
        $start = Carbon::parse($from);
        $end = Carbon::parse($to);
// Holidays bhi working days nahi hote.
        $holidays = Holiday::datesBetween($start->toDateString(), $end->toDateString());
        if ($halfDay) {
            return ($start->dayOfWeekIso <= 5 && ! $holidays->contains($start->toDateString())) ? [$start->year => 0.5] : [];
        }
        $perYear = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if ($d->dayOfWeekIso <= 5 && ! $holidays->contains($d->toDateString())) {
                $perYear[$d->year] = ($perYear[$d->year] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($perYear as $year => $days) {
            $out[$year] = (float) $days;
        }

        return $out;
    }

/** Used din consume ($sign = +1) ya release ($sign = -1) karo, calendar year ke hisaab se split. */
    protected function adjustUsedSplit(int $employeeId, string $type, $from, $to, bool $halfDay, int $sign): void
    {
        $employee = Employee::find($employeeId);
        foreach ($this->splitWorkingDaysByYear($from, $to, $halfDay, $employee) as $year => $days) {
            $this->adjustUsed($employeeId, $type, $year, $sign * $days);
        }
    }

/** Used din add ($days > 0) ya release ($days < 0) karo, kabhi 0 se neeche nahi. Float: half-day steps 0.5 hote hain. */
    protected function adjustUsed(int $employeeId, string $type, int $year, float $days): void
    {
// Balance row caller ki transaction ke andar lock karo (lockForUpdate) taake
// do concurrent approvals aik hi `used` value parh kar balance over-consume
// na kar sakein. Purana code locked read miss hone par ensureFor() call karta
// tha — woh create lock ke BAHAR chalta tha, is liye do concurrent approvals
// phir bhi row create/race kar sakti thi. ensureFor() ab khud race-safe hai
// (insertOrIgnore), aur row kisi bhi write se pehle lock ke NEECHE dobara
// parhi jati hai, is liye neeche wala entitled-cap dobara check hamesha
// latest committed `used` value dekhta hai.
        $balance = LeaveBalance::where('employee_id', $employeeId)
            ->where('type', $type)->where('year', $year)
            ->lockForUpdate()->first();
        if (! $balance) {
            LeaveBalance::ensureFor($employeeId, $type, $year);
            $balance = LeaveBalance::where('employee_id', $employeeId)
                ->where('type', $type)->where('year', $year)
                ->lockForUpdate()->firstOrFail();
        }
        $newUsed = max(0, (float) $balance->used + $days);
// Lock ke BAAD entitled-cap dobara check — din consume karne se `used` kabhi
// `entitled` se aage nahi jana chahiye, chahe caller ke pre-check aur is lock
// ke darmiyan concurrent approval aa gayi ho. Din release karna (negative
// $days) hamesha safe hai.
        if ($days > 0 && $newUsed > (float) $balance->entitled) {
            throw new BalanceExhaustedException(
                "Balance exhausted: {$type} {$year} has {$balance->entitled} day(s) entitled and {$balance->used} day(s) already used — this decision needs {$days} more day(s) (another approval may have just used the balance)."
            );
        }
        $balance->update(['used' => $newUsed]);
    }

/**
 * True jab employee ki pehle se approved, pending ya head-approved leave
 * diye gaye dates se overlap karti ho. $ignoreId edit hone wali leave ko
 * skip karta hai. store()/update() (filing aur editing) use karte hain:
 * nayi ya edited leave ka pending leave se bhi clash nahi hona chahiye.
 * Two-step approval: head_approved leave abhi bhi LIVE reservation hai —
 * us ki dates par nayi filing bilkul pending leave ki tarah refuse hoti hai.
 *
 * Do complementary HALF-DAY leaves AIK hi din par (first_half + second_half)
 * overlap NAHI hain — 0.5 + 0.5 = aik poora din, aur employee ko doosra half
 * file karne ke liye cancel kar ke full day dobara file nahi karna chahiye.
 * Koi aur combination phir bhi overlap hai (full day vs kuch bhi, aik hi half
 * do dafa, multi-day ranges). Nayi leave ka $halfDay / $halfPeriod pass karo
 * taake check complementary half ko asli clash se pehchan sake.
 * NOTE (PostgreSQL): app yeh pair allow karta hai, aur migration ke baad
 * database constraint bhi allow karta hai — exclusion ab half-day-aware
 * tsrange use karta hai (first_half [00:00, 12:00), second_half [12:00,
 * 24:00)), is liye complementary halves ab DB guard trip nahi karte, jab ke
 * full-day aur same-half overlaps wahan bhi blocked rehte hain.
 */
    protected function hasOverlap(int $employeeId, string $from, string $to, $ignoreId = null, bool $halfDay = false, ?string $halfPeriod = null): bool
    {
// $from/$to Carbon ke tor par aa sakte hain (approve() / finalApprove()
// $leave->from_date / $leave->to_date pass karte hain, jinhein Leave date
// accessors Carbon startOfDay return karte hain) — query phir '2026-12-08
// 00:00:00' bind karti hai jab ke SQLite DATE '2026-12-08' store karta hai,
// aur TEXT '2026-12-08' >= '2026-12-08 00:00:00' FALSE hota hai, is liye
// boundary-touching overlap (doosri leave pehli ke aakhri din se shuru ho)
// chup chaap miss ho jata tha. Pehle Y-m-d par normalise karo; store() /
// update() pehle se plain 'Y-m-d' strings pass karte hain, is liye un ke
// liye yeh no-op hai. (PostgreSQL DATE vs TIMESTAMP sahi cast karta hai, is
// liye yeh sirf SQLite laptop run mein kaata tha.)
        $from = Carbon::parse($from)->toDateString();
        $to = Carbon::parse($to)->toDateString();
        $overlapping = Leave::where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'head_approved', 'approved'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('from_date', '<=', $to)
            ->where('to_date', '>=', $from)
            ->get();
        foreach ($overlapping as $existing) {
            if ($this->isComplementaryHalf($existing, $from, $to, $halfDay, $halfPeriod)) {
                continue;
            }

            return true;
        }

        return false;
    }

/**
 * Approved-only overlap (approval path — approve() dekho): true jab employee
 * ki pehle se APPROVED leave diye gaye dates se overlap karti ho ($ignoreId
 * ko ignore kar ke, aam tor par approve hone wali leave). Pending leaves
 * approval ko block NAHI karti — warna do overlapping pending leaves mein
 * se pehli kabhi approve nahi ho sakti thi (pending wali pehli ko block
 * karti hai, approved pehli phir doosri ko block karti hai — live-test
 * failure #5). Filing/editing ab bhi hasOverlap() use karta hai (pending +
 * approved). hasOverlap() wala hi complementary-half rule yahan bhi lagta
 * hai: approved first_half usi din ke second_half ko approve karne se nahi
 * rokta (aur vice versa).
 */
    protected function hasApprovedOverlap(int $employeeId, string $from, string $to, $ignoreId = null, bool $halfDay = false, ?string $halfPeriod = null): bool
    {
// Y-m-d par normalise karo — hasOverlap() upar dekho. approve() /
// finalApprove() $leave->from_date / $leave->to_date Carbon ke tor par pass
// karte hain (Leave date accessors Carbon startOfDay return karte hain), is
// liye is ke baghair query '2026-12-08 00:00:00' ko stored DATE '2026-12-08'
// ke against bind karti hai aur boundary overlap miss ho jata hai: pehli
// leave 2026-12-07→2026-12-08 (approved), doosri 2026-12-08→2026-12-09 —
// stored to_date '2026-12-08' >= bound '2026-12-08 00:00:00' SQLite TEXT
// comparison mein FALSE hai, is liye doosri approval ko koi approved overlap
// nazar nahi aata tha aur woh 'leave' session error ke baghair succeed ho
// jati thi. Is fix ke baad approve() ka pre-check aur in-transaction dobara
// check dono pehli approved leave dekhte hain aur doosri ko 'leave' error
// ke saath refuse karte hain, use pending chhor kar.
        $from = Carbon::parse($from)->toDateString();
        $to = Carbon::parse($to)->toDateString();
        $overlapping = Leave::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('from_date', '<=', $to)
            ->where('to_date', '>=', $from)
            ->get();
        foreach ($overlapping as $existing) {
            if ($this->isComplementaryHalf($existing, $from, $to, $halfDay, $halfPeriod)) {
                continue;
            }

            return true;
        }

        return false;
    }

/**
 * True jab $existing aur nayi leave AIK din ke do halves hon: dono aik hi
 * din ki half-day leaves hon, aik hi date par, opposite half_periods ke
 * saath (first_half vs second_half). Baaki sab asli overlap hai.
 */
    protected function isComplementaryHalf($existing, string $from, string $to, bool $halfDay, ?string $halfPeriod): bool
    {
        if (! $halfDay || ! $halfPeriod || ! $existing->half_day || ! $existing->half_period) {
            return false;
        }
// Normalise: callers strings pass karte hain (store/update) ya Carbon
// instances (approve, date cast ke zariye) — Y-m-d strings compare karo.
        $fromStr = Carbon::parse($from)->toDateString();
        $toStr = Carbon::parse($to)->toDateString();
        if ($fromStr !== $toStr) {
            return false;
        }
        $existingFrom = Carbon::parse($existing->from_date)->toDateString();
        $existingTo = Carbon::parse($existing->to_date)->toDateString();
        if ($existingFrom !== $existingTo || $existingFrom !== $fromStr) {
            return false;
        }

        return ($halfPeriod === 'first_half' && $existing->half_period === 'second_half')
            || ($halfPeriod === 'second_half' && $existing->half_period === 'first_half');
    }

/**
 * PENDING aur HEAD-APPROVED leaves se reserved din. Pending leave apply
 * hote hi apne working days balance ke against reserve kar leti hai, taake
 * doosri leave entitlement se aage file ya approve na ho sake aur approve
 * time par hi fail na ho. Head_approved leave bhi WAHI reserve karti hai —
 * Head ki approval ne kuch consume nahi kiya tha, is liye us ke din tab tak
 * reserved rehte hain jab tak HR final-approve (consume) ya reject/cancel
 * (free) na kare. Koi schema change nahi: reservation pending + head_approved
 * rows se live compute hoti hai (approved din LeaveBalance::used mein hote
 * hain). $ignoreId aik leave ko exclude karta hai (edit/approve hone wali).
 */
    protected function pendingDays(int $employeeId, string $type, int $year, $ignoreId = null): float
    {
        $employee = Employee::find($employeeId);
// Purana code whereYear(from_date) se filter karta tha aur phir leave ke
// POORE working days us saal par charge karta tha — Dec->Jan pending leave
// apne saare din from-year mein reserve karti thi aur to-year mein kuch
// nahi. Ab leave sirf tab gini jati hai jab woh saal se overlap kare, aur
// sirf us saal ka slice us ke working days se reserve hota hai.
        $days = 0.0;
        $leaves = Leave::where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'head_approved'])
            ->where('type', $type)
            ->where('from_date', '<=', Carbon::create($year, 12, 31)->toDateString())
            ->where('to_date', '>=', Carbon::create($year, 1, 1)->toDateString())
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->get();
        foreach ($leaves as $leave) {
            $days += $this->splitWorkingDaysByYear($leave->from_date, $leave->to_date, (bool) $leave->half_day, $employee)[$year] ?? 0.0;
        }

        return $days;
    }

/** Aik employee/year ke liye per leave type pending-reserved din. */
    protected function pendingByType($employeeId, ?int $year = null): array
    {
        $pending = ['casual' => 0.0, 'earned' => 0.0, 'sick' => 0.0];
        if (! $employeeId) {
            return $pending;
        }
        $year = $year ?? Carbon::now()->year;
        foreach (array_keys($pending) as $type) {
            $pending[$type] = $this->pendingDays((int) $employeeId, $type, $year);
        }

        return $pending;
    }

/**
 * Aik employee ke liye per leave type approved liye gaye din, current year.
 * Reference ke liye rakha gaya hai — create view ab remaining balance
 * (entitled minus used) dikhata hai.
 */
    protected function takenByType($employeeId): array
    {
        $employee = Employee::find($employeeId);
        $taken = ['casual' => 0, 'earned' => 0, 'sick' => 0];
        if (! $employeeId) {
            return $taken;
        }

        $year = Carbon::now()->year;
// Store/update ki tarah calendar year ke hisaab se split — purana code
// whereYear(from_date) se filter karta tha aur leave ke POORE working days
// us saal par charge karta tha, is liye Dec 30 -> Jan 2 leave from-year ko
// zyada aur to-year ko 0 dikhati thi.
        $leaves = Leave::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->where('from_date', '<=', Carbon::create($year, 12, 31)->toDateString())
            ->where('to_date', '>=', Carbon::create($year, 1, 1)->toDateString())
            ->get();

        foreach ($leaves as $leave) {
            $days = $this->splitWorkingDaysByYear($leave->from_date, $leave->to_date, (bool) $leave->half_day, $employee)[$year] ?? 0.0;
            $taken[$leave->type] = ($taken[$leave->type] ?? 0) + $days;
        }

        return $taken;
    }
}
