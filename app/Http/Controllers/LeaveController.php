<?php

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
use Illuminate\Support\Facades\Log;

class LeaveController extends Controller
{
    public function index(Request $request)
    {
        // Round 3 (Team 1 P2): ?status= was used unvalidated - an
        // unknown value silently filtered everything out. Only the five
        // real statuses filter; anything else is ignored (no filter).
        // Two-step approval (2026-12-04, P0-2): 'head_approved' is a
        // real status now - filterable as "Awaiting final approval",
        // never mixed into plain pending.
        $status = $request->input('status');
        if ($status !== null && ! in_array($status, ['pending', 'head_approved', 'approved', 'rejected', 'cancelled'], true)) {
            $status = null;
        }
        // D4: employee + date filters - validated first, like punches
        // (a bad ?date= redirects with an error, never a wrong list).
        // ?decide= (Haroon, 2026-12-07): detail page se aane par us
        // leave ka panel khula hota hai. Ghalat id ho to kuch nahi
        // khulta, view mein decidable check hai.
        $request->validate([
            'employee_id' => 'nullable|string|max:50',
            'date' => 'nullable|date',
            'decide' => 'nullable|integer|min:1',
        ]);
        $filterEmployeeCode = $request->input('employee_id');
        // Team 3 review 2026-12-15: 'date' rule kai formats qubool
        // karta hai (2026/11/05 waghera); query mein plain DATE
        // comparison hai, is liye pehle Y-m-d mein normalize karo -
        // warna PostgreSQL ghalat format par error deta hai jabke
        // SQLite khamoshi se text compare kar leta tha.
        $filterDate = $request->input('date')
            ? Carbon::parse($request->input('date'))->toDateString()
            : null;
        $user = auth()->user();
        $isAdmin = $user->isAdmin();
        // P0 #1 (Technical audit): HR was blind - index() used isAdmin()
        // only, so an HR approver (approve-leaves gate) saw only their
        // own leaves and could never approve others. The capability is
        // the Gate, not isAdmin(): approvers see ALL leaves, everyone
        // else sees only their own.
        $canApprove = Gate::allows('approve-leaves');
        $myEmployee = $user->employee;
        // Master Report 7 (Technical P1-1): an UNLINKED login owns
        // nothing by its users.employee_id (NULL) - but the leave may
        // still be theirs: actorEmployeeId() also resolves the
        // employee record by the login's email, so an unlinked owner
        // sees (and can delete/show/edit) their own leaves here
        // instead of an empty list. The balance card uses the same
        // resolved record, so it never shows a misleading 0/0/0.
        $actorEmployeeId = $this->actorEmployeeId();
        $actorEmployee = $myEmployee ?? ($actorEmployeeId > 0 ? Employee::find($actorEmployeeId) : null);
        // Department Manager (2026-12-03): sees ONLY their own
        // department's leaves - the scope applies before the status
        // filter, so another department's leave can never match.
        // Acting Head (Haroon, 2026-12-06, Phase 3): same scope,
        // for every department they head (own + delegated).
        $headDepartmentIds = $user->headDepartmentIds();
        $isHeadScoped = $user->isDepartmentManager() || $user->hasActiveDelegation();

        $leaves = Leave::with(['employee', 'decidedBy', 'headDecidedBy'])
            // Non-approver, non-Head sees only their own leaves
            // (resolved via actorEmployeeId(), so an unlinked owner
            // still sees the leaves of the employee record matching
            // their email). A Head reads their own department's
            // leaves even when the approve toggle is OFF - the
            // toggle removes only the decision, never the view.
            // The department scope below still applies to them.
            ->when(! $canApprove && ! $isHeadScoped, function ($query) use ($actorEmployeeId) {
                $query->where('employee_id', $actorEmployeeId > 0 ? $actorEmployeeId : 0);
            })
            ->when($isHeadScoped && $headDepartmentIds !== [], function ($query) use ($headDepartmentIds) {
                $query->whereHas('employee', fn ($q) => $q->whereIn('department_id', $headDepartmentIds));
            })
            ->when($isHeadScoped && $headDepartmentIds === [], fn ($query) => $query->whereRaw('1 = 0'))
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            // D4: employee filter - the input is the employee CODE
            // (e.g. 7044); resolve it to the row id. An unknown code
            // matches nothing (never silently shows all leaves). A
            // plain employee is already forced to their own rows above,
            // so this only ever narrows an approver/Head list.
            ->when($filterEmployeeCode, function ($query) use ($filterEmployeeCode) {
                $id = Employee::where('employee_id', $filterEmployeeCode)->value('id');
                $id ? $query->where('employee_id', $id) : $query->whereRaw('1 = 0');
            })
            // D4: date filter - leaves covering that day.
            // Team 3 review 2026-12-15: from_date/to_date khud DATE
            // columns hain aur $filterDate Y-m-d hai, is liye plain
            // comparison wahi result deti hai; whereDate() un par
            // date() function laga kar index ka rasta band karta tha.
            ->when($filterDate, function ($query) use ($filterDate) {
                $query->where('from_date', '<=', $filterDate)
                    ->where('to_date', '>=', $filterDate);
            })
            ->orderByDesc('from_date')
            ->paginate(20)
            ->withQueryString();

        // Balance card data: admin sees every employee's balances for
        // the current year; an employee sees only their own three rows.
        $year = Carbon::now()->year;
        $myBalances = $actorEmployee ? LeaveBalance::forEmployee($actorEmployee->id, $year) : collect();
        // Approvers (admin + HR) see every employee's balances; a
        // department manager sees ONLY their own department's.
        // Item 9: capped (500 rows) instead of an unbounded get() of
        // every employee's balances on every leaves-list load. The
        // card says so when it truncates (Round 5 fix, Technical
        // P2-4): a silently incomplete balances card is worse than a
        // capped one that admits it - the full list lives on the
        // Leave Entitlements page.
        $allBalancesQuery = LeaveBalance::with('employee')->where('year', $year)
            ->when($isHeadScoped && $headDepartmentIds !== [], fn ($q) => $q->whereHas('employee', fn ($e) => $e->whereIn('department_id', $headDepartmentIds)))
            ->when($isHeadScoped && $headDepartmentIds === [], fn ($q) => $q->whereRaw('1 = 0'));
        // Panel Round 9 N-1: count distinct employees, not balance rows
        // (up to 3 rows per employee), so the blade "employees" note is accurate.
        // A Head reads their own department's balances even when
        // the approve toggle is OFF (same view rule as the list
        // above); everyone else needs the approve gate.
        $canSeeBalances = $canApprove || $isHeadScoped;
        $allBalancesTotal = $canSeeBalances ? (clone $allBalancesQuery)->distinct()->count('employee_id') : 0;
        $allBalances = $canSeeBalances
            ? (clone $allBalancesQuery)
                ->orderBy('employee_id')->limit(500)->get()->groupBy('employee_id')
            : collect();

        // Legacy head_approved queue (Haroon, 2026-12-07): the
        // HR/admin final queue - head_approved leaves awaiting
        // final approval. A department manager NEVER sees this
        // queue (their approval is final now; the Final Approve
        // button is HR/admin only, Gate 'final-approve-leaves').
        // The main table below still lists head_approved rows
        // with their own badge.
        $showFinalQueue = $user->isAdmin() || $user->isHr();
        $headApprovedLeaves = $showFinalQueue
            ? Leave::with(['employee', 'decidedBy', 'headDecidedBy'])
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
            'decideId' => (int) ($request->input('decide') ?? 0),
            'filterEmployeeCode' => $filterEmployeeCode,
            'filterDate' => $filterDate,
            // D4: datalist for the employee filter - approvers see all
            // staff, a Head only their own departments, nobody else
            // (a plain employee never gets the input).
            'filterEmployees' => ($canApprove || $isHeadScoped)
                ? Employee::orderBy('name')
                    ->when($isHeadScoped && $headDepartmentIds !== [], fn ($q) => $q->whereIn('department_id', $headDepartmentIds))
                    ->when($isHeadScoped && $headDepartmentIds === [], fn ($q) => $q->whereRaw('1 = 0'))
                    ->get(['employee_id', 'name'])
                : collect(),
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
            // Master Report 7 (Technical P1-1): an unlinked login whose
            // email matches an employee record IS linked for ownership
            // purposes (actorEmployeeId fallback), so the "not linked"
            // banner must not claim their leaves will not appear.
            'noLinkedEmployee' => ! $canApprove && ! $actorEmployee,
            // Master Report 7 (Technical P1-1): the view's per-row
            // $isOwner check must use the same resolved id as the
            // controller, or an unlinked owner never sees their own
            // Edit / Delete / Cancel buttons.
            'actorEmployeeId' => $actorEmployeeId,
        ]);
    }

    public function create()
    {
        $user = auth()->user();
        $isAdmin = $user->isAdmin();
        $myEmployee = $user->employee;
        // Item 5 (BEHAVIOUR CHANGE - Haroon can veto): HR may now file
        // a leave ON BEHALF of another employee, exactly like punch
        // corrections already allow (Gate 'manage-leaves': admin/HR/
        // department manager). A department manager is scoped to
        // their own department. Filed-on-behalf leaves are audit-
        // logged with the filer in store(). An ordinary employee still
        // applies only for themselves.
        $canFileForOthers = Gate::allows('manage-leaves');
        $employees = $canFileForOthers
            ? ($user->isDepartmentManager()
                ? Employee::where('department_id', $user->managedDepartmentId() ?? 0)->orderBy('name')->get()
                : Employee::orderBy('name')->get())
            : ($myEmployee ? collect([$myEmployee]) : collect());
        // P1 (GET /leaves/create?employee_id=<anything>): the raw query
        // value was passed to LeaveBalance::forEmployee(), which
        // firstOrCreates balance rows - a DB write on GET, and a 500 for
        // a non-existent employee id (FK violation). Only accept an id
        // that actually exists; anything else becomes "none selected".
        // (LeaveBalance::forEmployee() itself also refuses unknown
        // employees now, as a second lock.)
        $requestedEmployeeId = request()->input('employee_id');
        $selectedEmployeeId = $canFileForOthers
            ? ($requestedEmployeeId && Employee::where('id', (int) $requestedEmployeeId)->exists() ? (int) $requestedEmployeeId : null)
            : ($myEmployee?->id);

        // Round 7 (Role Testing Round 3, R-1): the dropdown above is
        // scoped to a department manager's own department, but
        // ?employee_id= was accepted for ANY employee - a manager
        // could load another department's employee balances and
        // pending/approved leaves on this form (read-only leak; the
        // "Load balances" button is just a GET to this same route, so
        // it is covered by this check too). Same scope rule as
        // store(): a department manager loads only their own
        // department; admin/HR stay unscoped. Out-of-scope id = 403.
        if ($user->isDepartmentManager() && $selectedEmployeeId) {
            $targetForScope = Employee::where('id', (int) $selectedEmployeeId)->first();
            if (! $targetForScope || (int) $targetForScope->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only view leaves for your own department.');
            }
        }

        // P2-06: LeaveBalance::forEmployee() is now a READ-ONLY lookup -
        // this GET creates no balance rows (missing rows simply show
        // as 0 / "-"). Rows are created only on explicit paths:
        // store()/approve() via remainingFor()/ensureFor().
        $balances = $selectedEmployeeId
            ? LeaveBalance::forEmployee((int) $selectedEmployeeId, Carbon::now()->year)
            : collect();

        // Round 3 (Market: leave-apply overlap display): the form shows
        // the selected employee's live pending/approved leaves and the
        // upcoming holidays from the holidays table - existing data only,
        // never invented - so the applicant can see overlaps and
        // weekends/holidays before picking dates. Two-step approval
        // (2026-12-04): head_approved leaves are live reservations too.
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
            // Approved days taken per type (kept for reference) and the
            // remaining balance the view now shows instead of taken-only.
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

    public function store(Request $request)
    {
        $user = auth()->user();
        // Item 5: Gate 'manage-leaves' (admin/HR/department manager)
        // may file a leave on behalf of another employee - see
        // create() for the behaviour-change note (Haroon can veto).
        $canFileForOthers = Gate::allows('manage-leaves');

        // Round 5 (Panel Round 4, P3 note): the unlinked-user friendly
        // error MUST come BEFORE validate() - validate() fails first on
        // the empty employee_id, so this message never showed (dead code).
        // Master Report 8 P1-29: resolve ownership via actorEmployeeId()
        // (linked id, else the email-matched employee record) - the
        // hydrated $user->employee_id is NULL for an unlinked owner and
        // would refuse their own filing.
        if (! $canFileForOthers && $this->actorEmployeeId() <= 0) {
            return back()->withInput()->withErrors([
                'employee_id' => 'Your account is not linked to any employee yet - ask an admin to link it first.',
            ]);
        }

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            // Team 7 adversarial (2026-12-15): reason par max nahi tha -
            // 100k character ki reason chupke se save ho jati thi.
            // Correction reason wali hi had (1000) yahan bhi.
            'reason' => 'nullable|string|max:1000',
            'half_day' => 'nullable|boolean',
            // Half-day AM/PM (Panel P1): which half of the day the employee is off.
            'half_period' => 'nullable|in:first_half,second_half',
        ]);

        // Anyone without manage-leaves can only apply for their own
        // linked record, whatever the form sent. Master Report 8
        // P1-29: actorEmployeeId() (linked id, else the email-matched
        // record), never the hydrated $user->employee_id - an
        // unlinked owner would otherwise file against NULL.
        if (! $canFileForOthers) {
            $data['employee_id'] = $this->actorEmployeeId();
        }
        // Item 5: a department manager files only for their own
        // department (same scope rule as punch corrections).
        if ($user->isDepartmentManager()) {
            $targetForScope = Employee::find($data['employee_id']);
            if (! $targetForScope || (int) $targetForScope->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only file leaves for your own department.');
            }
        }

        // Round 5 P1 #16: half-day leave is one single day only.
        $data['half_day'] = $request->boolean('half_day');
        if ($data['half_day'] && $data['from_date'] !== $data['to_date']) {
            return back()->withInput()->withErrors([
                'to_date' => 'Half-day leave is only for a single day - From and To must be the same date.',
            ]);
        }
        // Half-day AM/PM: a half-day leave must say which half; a full-day
        // leave stores no half_period at all (never a stale value).
        if ($data['half_day'] && empty($data['half_period'])) {
            return back()->withInput()->withErrors([
                'half_period' => 'Choose which half of the day - First half (morning) or Second half (afternoon).',
            ]);
        }
        if (! $data['half_day']) {
            $data['half_period'] = null;
        }

        // Round 3 (Team 1 P2): no leave for a deactivated employee -
        // a leaver's record stays for history, but nothing new is filed
        // against it (same rule as the manual-punch and correction
        // flows).
        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive - leave cannot be applied for them.',
            ]);
        }

        if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], null, $data['half_day'], $data['half_period'])) {
            return back()->withInput()->withErrors([
                'from_date' => 'This employee already has a pending/approved leave on these dates (overlap).',
            ]);
        }

        // Balance check: requested days must fit the remaining balance
        // MINUS days already reserved by other pending leaves of the
        // same type (Employee fix 2026-12-03 - pending leaves reserve
        // their days, so two pending 10-day casual leaves can no
        // longer both be filed against a 15-day entitlement and have
        // the second approval fail late).
        // Schedule (2026-12-05): leave days count per THIS employee's own schedule.
        $targetEmployee = Employee::find($data['employee_id']);
        $days = $this->leaveDays($data['from_date'], $data['to_date'], $data['half_day'], $targetEmployee);
        // HR Fix (Team A): a range with ZERO working days is not a
        // leave at all - a half-day on a weekend (Sat/Sun) or holiday
        // counts 0.0, and so does a weekend-only range. Reject it with
        // a clear error instead of silently creating a 0-day leave.
        if ($days <= 0) {
            return back()->withInput()->withErrors([
                'from_date' => $data['half_day']
                    ? 'A half-day leave cannot fall on an off day or a holiday - half-day only applies on a working day.'
                    : 'This range has no working day - leave cannot fall only on off days or holidays.',
            ]);
        }
        // P1 cross-year: each calendar year's slice must fit that
        // year's remaining balance MINUS days already reserved by
        // other pending leaves of the same type in that year - a
        // Dec->Jan leave must not charge all its days to from_date year.
        foreach ($this->splitWorkingDaysByYear($data['from_date'], $data['to_date'], $data['half_day'], $targetEmployee) as $sliceYear => $sliceDays) {
            $remaining = LeaveBalance::remainingFor($data['employee_id'], $data['type'], $sliceYear);
            $reserved = $this->pendingDays($data['employee_id'], $data['type'], $sliceYear);
            $available = $remaining - $reserved;
            if ($sliceDays > $available) {
                return back()->withInput()->withErrors([
                    'to_date' => $reserved > 0
                        ? "In year {$sliceYear}, only {$remaining} day(s) of this type's balance remain, of which {$reserved} day(s) are already reserved for pending leave(s) - {$available} day(s) are available, and you requested {$sliceDays} day(s)."
                        : "In year {$sliceYear}, only {$remaining} day(s) of this type's balance remain, and you requested {$sliceDays} day(s).",
                ]);
            }
        }

        // New leave is always pending - approve/reject via the dedicated
        // buttons on the list (approve()/reject()), never by silent edit.
        // 'status' is NOT mass-assignable any more (Leave::$fillable,
        // Round 3) - it is set explicitly below.
        // Round 3 (Technical P1): the pre-checks above are check-then-act
        // - two filings at once could both pass them. The create itself
        // runs in a transaction: the employee row is locked first (that
        // lock serialises concurrent filings for this employee on every
        // driver - the PostgreSQL exclusion constraint is PG-only), the
        // overlap is re-checked under that lock, and a PG exclusion
        // violation (SQLSTATE class 23) is caught and shown as a
        // friendly overlap error instead of an unhandled 500.
        try {
            // Fix (owner-delete 403 round, failures #4/#7): the
            // closure MUST capture $targetEmployee - 63592d5f added
            // its use inside this closure without adding it to the
            // use() list, so every filing 500'd with "Undefined
            // variable $targetEmployee". Keep this capture in sync
            // with every variable the closure body reads.
            $leave = DB::transaction(function () use ($data, $targetEmployee) {
                Employee::where('id', $data['employee_id'])->lockForUpdate()->first();
                if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], null, $data['half_day'], $data['half_period'])) {
                    return null;
                }
                // Item 3: re-run the BALANCE check inside the
                // transaction (after the lock) - two concurrent filings
                // against the same entitlement both passed the
                // pre-check before, and the second reserved days that
                // do not exist. Returning null here surfaces the same
                // friendly balance error as the pre-check below.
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
            // Item 3: the transaction returned null for EITHER an
            // overlap OR a balance failure under the lock - re-check
            // which one, so the error message is honest.
            if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], null, $data['half_day'], $data['half_period'])) {
                return back()->withInput()->withErrors([
                    'from_date' => 'This employee already has a pending/approved leave on these dates (overlap).',
                ]);
            }

            return back()->withInput()->withErrors([
                'to_date' => 'Balance exhausted - another leave was just filed against this balance and there are not enough days left for this one. Please reload and check the remaining balance.',
            ]);
        }

        // Item 5: a leave filed ON BEHALF of someone else is audit-
        // logged with the filer, so Haroon can see who filed it.
        $auditNew = $leave->toArray();
        if ((int) $leave->employee_id !== (int) ($user->employee_id ?? 0)) {
            $auditNew['filed_on_behalf_by_user_id'] = $user->id;
            $auditNew['filed_on_behalf_by'] = $user->name.' ('.$user->effectiveRole().')';
        }
        AuditLog::record('leave.created', $leave, null, $auditNew);

        // Two-step approval (2026-12-04, P0-3 + P1-3): a filed leave
        // notifies the Department Head of the applicant's department
        // (step 1 is theirs) and HR/admin (they may approve a pending
        // leave directly). Best-effort - a notification failure must
        // never roll back the filing.
        $this->notifyLeaveFiled($leave);

        return redirect()->route('leaves.index')
            ->with('success', 'Leave applied.');
    }

    // Round 6 P2: GET /leaves/{id} renders a READ-ONLY detail page.
    // The old code redirected every leave to edit(), and edit() 403s
    // the owner of a decided leave (and everyone on rejected/cancelled
    // leaves) - so the owner of their own approved/rejected leave got
    // a 403 instead of a detail page. Editing stays on leaves.edit.
    public function show(Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);

        return view('leaves.show', [
            'leave' => $leave->load(['employee', 'decidedBy']),
            // Master Report 10: the Edit gate on leaves/show mirrors
            // leaves/index (owner / approver / status) - it needs the
            // resolved owner id, same as authorizeLeaveEdit().
            'isOwner' => $this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $leave->employee_id,
        ]);
    }

    public function edit(Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);
        $this->authorizeLeaveEdit($leave);

        // Round 4 P0 #8: pending-only guard for everyone, matching
        // update(). A rejected/cancelled leave is final for all users
        // (admin included) - its edit form must not open via direct
        // URL. An approved leave may be opened by an admin for a date
        // correction (which re-pends it in update()), but NEVER by its
        // owner - an owner editing their own approved leave is a
        // self-decision, blocked in update() too.
        if (in_array($leave->status, ['rejected', 'cancelled'], true)) {
            abort(403, 'A rejected/cancelled leave cannot be edited - a decided leave is final.');
        }
        if ($leave->status !== 'pending'
            && $this->actorEmployeeId() > 0
            && $this->actorEmployeeId() === (int) $leave->employee_id) {
            abort(403, 'You cannot edit your own decided leave - ask another admin to do it.');
        }
        if (! auth()->user()->canManageLeaves() && $leave->status !== 'pending') {
            abort(403, 'Only a pending leave can be edited - a decided leave is final.');
        }

        // Staff-list leak fix (Panel Round 2, P3 #1 / P4 #4): a
        // non-admin never receives the full employee list - only
        // their own linked record. The view also hides the Employee
        // and Status fields from non-admins.
        $user = auth()->user();
        $isAdmin = $user->isAdmin();

        return view('leaves.edit', [
            'leave' => $leave,
            'employees' => $isAdmin
                ? Employee::orderBy('name')->get()
                : ($user->employee ? collect([$user->employee]) : collect()),
            'isAdmin' => $isAdmin,
            // Master Report 7 (Team 3 P1-11): the edit form shows the
            // same remaining/entitled/used balance box as create, so a
            // user changing dates can see whether the new dates fit
            // before update() rejects them (guarded, ?? 0, like create).
            'balances' => LeaveBalance::forEmployee((int) $leave->employee_id, Carbon::now()->year),
            'pendingByType' => $this->pendingByType($leave->employee_id, Carbon::now()->year),
            'takenByType' => $this->takenByType($leave->employee_id),
        ]);
    }

    public function update(Request $request, Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);
        $this->authorizeLeaveEdit($leave);

        // Round 5 P0 #2: an owner (admin or not) may NEVER change the
        // employee_id of their OWN leave, in ANY status. Changing it to
        // a colleague and then approving it was a self-approval bypass
        // (blockSelfDecision compares against leave.employee_id, which
        // had already been rewritten). Any employee_id change on your
        // own leave is a 403 here, before validation runs.
        // (Master Report 7, Technical P1-1: the owner comparison
        // uses actorEmployeeId() - the resolved id, including the
        // email fallback for an unlinked login - never the hydrated
        // users.employee_id, which is NULL for an unlinked owner and
        // would let them transfer their own leave or edit their own
        // approved leave past the guards below.)
        if ($this->actorEmployeeId() > 0
            && $this->actorEmployeeId() === (int) $leave->employee_id
            && (int) $request->input('employee_id', $leave->employee_id) !== (int) $leave->employee_id) {
            abort(403, 'You cannot transfer your leave to another employee.');
        }

        // Non-admin may only edit a leave that is still pending - a
        // decided (approved/rejected) leave is final (Panel Round 2,
        // P3 #3 / P4 #2). Deleting/editing a decided leave to win the
        // days back is closed here, not just in the view.
        if (! auth()->user()->canManageLeaves() && $leave->status !== 'pending') {
            abort(403, 'Only a pending leave can be edited - a decided leave is final.');
        }

        // Round 4 P0 #4 - decided leaves are final for everyone:
        // rejected/cancelled can never be edited back (admin included).
        if (in_array($leave->status, ['rejected', 'cancelled'], true)) {
            abort(403, 'A rejected/cancelled leave cannot be edited - a decided leave is final.');
        }

        // Round 4 P0 #4 - OWNER self-edit block: an admin may NOT
        // change their OWN approved leave's dates/type via Edit, even
        // though another admin's approved leave may be corrected
        // (re-pended below). The owner must cancel + apply fresh, or
        // another admin must do the correction.
        if ($leave->status !== 'pending'
            && $this->actorEmployeeId() > 0
            && $this->actorEmployeeId() === (int) $leave->employee_id) {
            abort(403, 'You cannot edit the dates/type of your own approved leave - cancel it and apply for a new leave, or ask another admin to do it.');
        }

        // Round 4 P0 #1/#3: 'status' is NOT validated here at all - the
        // edit form no longer has a Status dropdown (read-only badge,
        // no status field at all - Round 5: the old comment claiming a
        // hidden status input existed was stale, that input was removed
        // in Round 4). Edit can never decide a leave; approval is
        // only via the gated approve()/reject() buttons. Any submitted
        // 'status' value is dropped by validate() and ignored, which
        // closes the Round 2 self-approval bypass via Edit entirely
        // instead of merely gating it.
        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            // Team 7 adversarial (2026-12-15): reason par max nahi tha -
            // 100k character ki reason chupke se save ho jati thi.
            // Correction reason wali hi had (1000) yahan bhi.
            'reason' => 'nullable|string|max:1000',
            'half_day' => 'nullable|boolean',
            'half_period' => 'nullable|in:first_half,second_half',
        ]);

        // Non-admin cannot move a leave to another employee, whatever
        // the form sent.
        if (! auth()->user()->isAdmin()) {
            $data['employee_id'] = $leave->employee_id;
        }

        // Round 3 (Team 1 P2): a leave cannot be moved onto a
        // deactivated employee.
        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive - the leave cannot be moved to them.',
            ]);
        }

        // Round 5 P1 #16: half-day leave is one single day only.
        $data['half_day'] = $request->boolean('half_day');
        if ($data['half_day'] && $data['from_date'] !== $data['to_date']) {
            return back()->withInput()->withErrors([
                'to_date' => 'Half-day leave is only for a single day - From and To must be the same date.',
            ]);
        }
        if ($data['half_day'] && empty($data['half_period'])) {
            return back()->withInput()->withErrors([
                'half_period' => 'Choose which half of the day - First half (morning) or Second half (afternoon).',
            ]);
        }
        if (! $data['half_day']) {
            $data['half_period'] = null;
        }

        $oldStatus = $leave->status;

        // ADMIN correction of an APPROVED leave (Round 4 P0 #3): changing
        // its dates, type or employee forces it back to PENDING with the
        // decision fully cleared, so it needs fresh approval - an admin
        // must not silently rewrite a decided leave. The existing
        // approved -> non-approved adjustUsed() branch below releases
        // the consumed days. A reason-only touch leaves it approved.
        // Two-step approval (2026-12-04): a HEAD-APPROVED leave is
        // corrected the same way - the Head's step-1 decision is
        // cleared and the leave goes back to pending, so the whole
        // two-step flow restarts. (Nothing was consumed yet, so no
        // balance release is needed - the reserved days simply stay
        // reserved as a pending leave.)
        $rependApproved = false;
        // HR Fix (Team A): an HR correction of an approved leave
        // re-pends it too, exactly like an admin correction.
        if (auth()->user()->canManageLeaves() && in_array($oldStatus, ['approved', 'head_approved'], true)) {
            $datesOrTypeChanged = $data['type'] !== $leave->type
                || Carbon::parse($data['from_date'])->toDateString() !== Carbon::parse($leave->from_date)->toDateString()
                || Carbon::parse($data['to_date'])->toDateString() !== Carbon::parse($leave->to_date)->toDateString()
                || (int) $data['employee_id'] !== (int) $leave->employee_id
                || $data['half_day'] !== (bool) $leave->half_day
                // Team 2 (2026-12-12): half_period badalna bhi decision
                // badalna hai - subah ki approved chhutti shaam ki kar
                // dena bina fresh approval ke nahi hona chahiye.
                || ($data['half_period'] ?? null) !== $leave->half_period;
            if ($datesOrTypeChanged) {
                // 'status' and the decision fields are NOT mass-assignable
                // any more (Leave::$fillable, Round 3) - update() clears
                // them explicitly after $leave->update($data), below.
                $rependApproved = true;
            }
        }

        if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], $leave->id, $data['half_day'], $data['half_period'])) {
            return back()->withInput()->withErrors([
                'from_date' => 'This employee already has a pending/approved leave on these dates (overlap).',
            ]);
        }

        // HR Fix (Team A): same 0-working-day rejection as store() -
        // an off-day half-day (or off-day-only range) must not be saved.
        // (Approved-leave corrections skip the Employee-fix balance
        // check below, so this check must run for every status.)
        // Full-function audit 2026-12-05: the schedule must be the
        // TARGET employee's ($targetEmployee - the leave may have been
        // moved to another employee above), never $leave->employee
        // (the OLD employee): a Saturday-only range is 0 days for a
        // regular employee but 1 day for Security staff, so the old
        // code refused valid moves and passed invalid ones.
        if ($this->leaveDays($data['from_date'], $data['to_date'], $data['half_day'], $targetEmployee) <= 0) {
            return back()->withInput()->withErrors([
                'from_date' => $data['half_day']
                    ? 'A half-day leave cannot fall on an off day or a holiday - half-day only applies on a working day.'
                    : 'This range has no working day - leave cannot fall only on off days or holidays.',
            ]);
        }

        // CLOSED-YEAR FREEZE (Haroon, 2026-12-05 - full-function audit):
        // Leave::creating refuses a NEW leave in a closed year, but
        // update() is not a create - an edit could move a pending
        // leave's dates INTO a closed year and get it approved there,
        // defeating the freeze. Refuse any year in the NEW range that
        // is closed and was not already in the OLD range. A
        // pre-closure leave edited inside its own (closed) year stays
        // editable - exactly like its approval stays allowed.
        $oldFromYear = (int) Carbon::parse($leave->from_date)->format('Y');
        $oldToYear = (int) Carbon::parse($leave->to_date)->format('Y');
        $newFromYear = (int) Carbon::parse($data['from_date'])->format('Y');
        $newToYear = (int) Carbon::parse($data['to_date'])->format('Y');
        for ($year = $newFromYear; $year <= $newToYear; $year++) {
            if ($year < $oldFromYear || $year > $oldToYear) {
                try {
                    LeaveBalance::assertYearOpen($year);
                } catch (\Illuminate\Validation\ValidationException $e) {
                    return back()->withInput()->withErrors($e->errors());
                }
            }
        }

        // Employee fix (2026-12-03): editing a PENDING leave must not
        // grow it past the available balance (remaining minus days
        // reserved by OTHER pending leaves). Approved-leave admin
        // corrections skip this - their days are released by the
        // re-pend below and re-checked at approve time.
        // Two-step approval (2026-12-04): a head_approved leave's days
        // are RESERVED, not consumed - the same check applies to it.
        if (in_array($leave->status, ['pending', 'head_approved'], true)) {
            // Fix (Review P1-02): the old check charged the whole edited
            // range to the from_date year only - a Dec->Jan edit could pass
            // here and fail at approve time. Check each calendar year's
            // slice against that year's balance, like store() does.
            // Full-function audit 2026-12-05: the schedule must be the
            // TARGET employee's ($targetEmployee), never the old
            // $leave->employee - see the 0-day check above.
            foreach ($this->splitWorkingDaysByYear($data['from_date'], $data['to_date'], $data['half_day'], $targetEmployee) as $editYear => $sliceDays) {
                $editRemaining = LeaveBalance::remainingFor($data['employee_id'], $data['type'], $editYear);
                $editReserved = $this->pendingDays($data['employee_id'], $data['type'], $editYear, $leave->id);
                $editAvailable = $editRemaining - $editReserved;
                if ($sliceDays > $editAvailable) {
                    return back()->withInput()->withErrors([
                        'to_date' => $editReserved > 0
                            ? "In year {$editYear}, only {$editRemaining} day(s) of this type's balance remain, of which {$editReserved} day(s) are already reserved for pending leave(s) - {$editAvailable} day(s) are available, and you requested {$sliceDays} day(s)."
                            : "In year {$editYear}, only {$editRemaining} day(s) of this type's balance remain, and you requested {$sliceDays} day(s).",
                    ]);
                }
            }
        }

        $oldType = $leave->type;
        // P2-03: $oldYear/$oldDays were only read by the removed
        // approved->approved branch - no longer computed.
        $old = $leave->toArray();

        // Round 3 (Team 1 P1 / Team 2 P1): the status change and the
        // balance sync below must land together, never half - the whole
        // mutation runs in ONE transaction (update() was not
        // transactional before). The employee row is locked first,
        // serialising concurrent edits of this employee's leaves on
        // every driver. If the balance cap trips inside adjustUsed()
        // (BalanceExhaustedException), the transaction rolls back and
        // the user gets a friendly error instead of a 500.
        try {
            // Full-function audit 2026-12-05: $targetEmployee is captured
            // here - the in-transaction balance re-check below reads the
            // TARGET employee's schedule (see the pre-transaction check);
            // without this capture the closure would 500 with
            // "Undefined variable $targetEmployee" (same class as the
            // store() fix at 63592d5f).
            return DB::transaction(function () use ($leave, $data, $old, $oldStatus, $oldType, $rependApproved, $targetEmployee) {
                // Round 5 fix (Team 1 P1 F-2): the leave row itself was
                // never locked and its status never re-read inside the
                // transaction - approve()/reject()/cancel() all got the
                // P1-B pattern, update() did not. An approval landing
                // between the stale pre-checks above and this commit
                // rewrote an APPROVED row's dates while `used` still
                // reflected the old dates. Lock the leave row first and
                // re-check its status here: any decision that landed
                // mid-edit aborts the edit (the editor reloads and sees
                // the decided leave). The same lock also makes the
                // $rependApproved / adjustUsedSplit branches below read
                // the true status, never the stale route-bound one.
                $lockedLeave = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
                if ($lockedLeave->status !== $oldStatus) {
                    return back()->withErrors(['leave' => 'This leave was just decided by someone else - please reload the list and check its current status before editing.']);
                }
                $leave->refresh();
                // Lock BOTH employee rows (old and new - the leave may have
                // been moved): the release targets the old employee, the
                // new balance belongs to the new one. Ordered by id so two
                // concurrent edits cannot deadlock on lock order.
                Employee::whereIn('id', array_unique([(int) $leave->employee_id, (int) $data['employee_id']]))->orderBy('id')->lockForUpdate()->get();
                // Item 2: re-check overlap INSIDE the transaction -
                // two concurrent edits to overlapping dates both passed
                // the pre-check before, and neither re-checked under
                // the lock (unlike store()). A hit throws a
                // ValidationException, which Laravel turns into the
                // same friendly back-with-errors response.
                if ($this->hasOverlap((int) $data['employee_id'], $data['from_date'], $data['to_date'], $leave->id, $data['half_day'] ?? false, $data['half_period'] ?? null)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['from_date' => 'This employee already has a pending/approved leave on these dates (overlap).']);
                }
                // Round 5 fix (Team 1 P2 F-3): the balance check for
                // pending edits ran only BEFORE the transaction - two
                // concurrent edits of two different pending leaves of
                // the same employee could both pass and over-reserve.
                // Re-check it here, under the employee + leave locks,
                // exactly like store() does (per calendar-year slice,
                // minus other pending reservations). Two-step approval
                // (2026-12-04): same for a head_approved leave - its
                // days are reserved, not consumed.
                if (in_array($leave->status, ['pending', 'head_approved'], true)) {
                    // Full-function audit 2026-12-05: the TARGET
                    // employee's schedule ($targetEmployee), never the
                    // old $leave->employee - see the pre-transaction
                    // check above.
                    foreach ($this->splitWorkingDaysByYear($data['from_date'], $data['to_date'], $data['half_day'], $targetEmployee) as $editYear => $sliceDays) {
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
                    // Master Report 8 P1-2: the HEAD decision is part
                    // of the decision being cleared - a re-pended leave
                    // restarts the whole two-step flow, so a stale
                    // head approver/note must not survive it (the old
                    // head would otherwise be recorded as having
                    // approved a leave they never saw in its new form).
                    $leave->head_decided_by = null;
                    $leave->head_decided_at = null;
                    $leave->head_decision_note = null;
                    $leave->save();
                }

                // Sync `used` on status change: approved -> other releases the
                // days from the OLD type/year, other -> approved consumes them
                // on the NEW type/year.
                // Cross-year fix (P1): releases/consumptions are split by
                // calendar year across the OLD range and the NEW range, so a
                // Dec->Jan leave never charges all its days to one year.
                // P2-03: the old third branch (approved -> approved with
                // changed type/dates) is REMOVED - it was dead code AND
                // wrong. Any date/type/employee/half-day change on an
                // approved leave sets $rependApproved above, so by here
                // $leave->status is 'pending' and the first branch
                // releases the old days; a reason-only touch leaves
                // type/dates unchanged, so the branch's own condition
                // was false too. It also released from
                // $leave->employee_id (the NEW employee) instead of
                // $old['employee_id'] - a wrong release sitting in dead
                // code. The release is now only ever the first branch.
                if ($oldStatus === 'approved' && $leave->status !== 'approved') {
                    // Round 4: release from the OLD employee ($old) - $leave now
                    // carries the new employee_id if the leave was moved.
                    // Team 4 (2026-12-15): snapshot se release, dobara gin kar nahi.
                    $this->releaseConsumedDays($leave, (int) $old['employee_id'], $oldType, $old['from_date'], $old['to_date'], (bool) $old['half_day']);
                } elseif ($oldStatus !== 'approved' && $leave->status === 'approved') {
                    // Team 4 (2026-12-15): consumed split snapshot mein
                    // likho - release bilkul yahi din wapas karega.
                    $leave->consumed_days_by_year = $this->adjustUsedSplit($leave->employee_id, $leave->type, $leave->from_date, $leave->to_date, (bool) $leave->half_day, +1);
                    $leave->save();
                }

                AuditLog::record('leave.updated', $leave, $old, $leave->fresh()->toArray());

                return redirect()->route('leaves.index')
                    ->with('success', $rependApproved
                        ? 'Leave updated - the approved leave is pending again and needs fresh approval.'
                        : 'Leave updated.');
            });
        } catch (BalanceExhaustedException $e) {
            return back()->withInput()->withErrors(['to_date' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Item 2: a PostgreSQL exclusion-constraint violation
            // (SQLSTATE class 23) from a concurrent edit must be a
            // friendly overlap error, never a raw 500.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'from_date' => 'This employee already has a pending/approved leave on these dates (overlap).',
                ]);
            }
            throw $e;
        }
    }

    public function destroy(Leave $leave)
    {
        // Live-test fix #2 (2026-12-04, LeaveBusinessLogicTest #1 -
        // REGRESSION): the owner-delete 403 survived the int-cast fix
        // (70b9d3bd) - that fix is present in this file, yet the live
        // test still 403'd, so the strict-!== diagnosis was WRONG.
        // destroy() therefore no longer calls authorizeLeaveAccess():
        // that generic gate is a second, redundant decision point in
        // front of destroy's own complete owner/admin rule, and it is
        // the prime suspect for the 403. Ownership below is resolved
        // from a FRESH database read of the actor's linked employee id
        // (actorEmployeeId()), never from the in-memory user model -
        // so a stale or divergent employee_id on the hydrated user
        // can never 403 the owner again. The allow/deny rule itself
        // is UNCHANGED: pending - owner or admin; decided - admin
        // only; approved - never deleted (cancel instead).

        // Round 5 P0 #1: an APPROVED leave can NEVER be deleted - it goes
        // back ONLY via Cancel, with a decision note from another approver.
        // Master Report 8 P1-1: a HEAD-APPROVED leave is treated the
        // same - it is a decided leave on its way to final approval,
        // never deleted (Cancel instead, which restores the carry).
        if (in_array($leave->status, ['approved', 'head_approved'], true)) {
            return back()->withErrors([
                'leave' => 'An approved leave cannot be deleted - cancel it instead (with a decision note, by another admin).',
            ]);
        }

        // Fix (Review P1-04): HR and department managers could DELETE
        // another employee's pending leave - authorizeLeaveAccess() lets
        // every approver in, and the old code only blocked non-admins on
        // non-pending leaves. Delete is now: the OWNER of a pending leave,
        // or an ADMIN (any pending leave, or a rejected/cancelled one as
        // clean-up). HR / department managers can decide leaves, never
        // delete someone else's - they use Cancel. The old
        // blockSelfDecision() call here also wrongly 403'd the owner
        // deleting their OWN pending leave; that is allowed (it only
        // removes their own request and consumes no balance days).
        // (isLeaveOwner(), below - ANY of the actor's own identity
        // signals matching the leave's employee_id owns it, so one
        // divergent users.employee_id column can never 403 the owner.)
        $isOwner = $this->isLeaveOwner($leave);
        if ($leave->status === 'pending') {
            if (! $isOwner && ! auth()->user()->isAdmin()) {
            // SIXTH regression diagnostic (2026-12-05): log the exact
            // ownership signals, so a live 403 names which signal failed
            // instead of failing silently - see live-test-failures-7-fix-log.md.
            Log::warning('leave.destroy denied', [
                'user_id' => auth()->id(),
                'leave_id' => $leave->id,
                'leave_employee_id' => (int) $leave->employee_id,
                'actor_employee_id' => $this->actorEmployeeId(),
                'is_owner' => $isOwner,
                'is_admin' => auth()->user()->isAdmin(),
                'status' => $leave->status,
            ]);
                abort(403, 'Only the leave owner or an admin can delete a pending leave - HR and department managers cannot delete another employee\'s leave. Use Cancel instead.');
            }
        } elseif (! auth()->user()->isAdmin()) {
            // SIXTH regression diagnostic (2026-12-05): log the exact
            // ownership signals, so a live 403 names which signal failed
            // instead of failing silently - see live-test-failures-7-fix-log.md.
            Log::warning('leave.destroy denied', [
                'user_id' => auth()->id(),
                'leave_id' => $leave->id,
                'leave_employee_id' => (int) $leave->employee_id,
                'actor_employee_id' => $this->actorEmployeeId(),
                'is_owner' => $isOwner,
                'is_admin' => auth()->user()->isAdmin(),
                'status' => $leave->status,
            ]);
            abort(403, 'Only an admin can delete a rejected/cancelled leave - a decided leave is final for everyone else.');
        }

        $old = $leave->toArray();

        // Round 5 fix (Team 1 P2 F-4 / Technical P1-1): destroy() was the
        // only mutating leave action with NO transaction and NO row lock
        // - it read status from the stale route-bound model, then
        // deleted. An approval landing between the check above and the
        // delete removed an APPROVED leave without releasing its consumed
        // days (balance permanently over-consumed). Lock the leave row
        // inside a transaction and re-check its status there; an approval
        // that landed mid-delete refuses the delete (cancel instead),
        // and the audit row lands in the same transaction as the delete.
        return DB::transaction(function () use ($leave, $old) {
            $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
            // Master Report 8 P1-1: re-check on the LOCKED row -
            // head_approved is refused exactly like approved (Cancel
            // instead); an approval that landed mid-delete refuses
            // the delete and the consumed days stay intact.
            if (in_array($locked->status, ['approved', 'head_approved'], true)) {
                return back()->withErrors([
                    'leave' => 'An approved leave cannot be deleted - it was just decided. Cancel it instead (with a decision note, by another admin).',
                ]);
            }
            $leave->refresh();
            // Master Report 8 P2 (restoreCarryAfterRejection): deleting
            // a PENDING leave frees the reservation that suppressed
            // the earned carry at rollover - restore it, exactly like
            // reject()/cancel() do, or the employee permanently loses
            // earned days. No-op for other types / years.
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
     * Approve a pending leave - FINAL (Haroon, 2026-12-07).
     *
     * Whoever holds the approve-leaves gate approves outright:
     * status becomes 'approved' and the balance IS consumed here.
     * A Department Head approving their own department's leave
     * is final too - the leave does NOT go to HR afterwards
     * (this reverses the earlier two-step Head to HR design).
     * The head approver is still recorded in head_decided_*
     * for the audit trail. A head_approved leave is NEVER
     * approved here - that legacy state is finalised only by
     * finalApprove() (HR/admin only). Records who decided
     * and when.
     */
    public function approve(Request $request, Leave $leave)
    {
        Gate::authorize('approve-leaves');
        $this->blockSelfDecision($leave);
        // Department scope: another department's leave is a 403.
        $this->authorizeDepartmentDecision($leave);

        // Pending-only + balance re-check at decision time (Panel
        // Round 2, P1 #3): two pending leaves of 10 + 10 casual days
        // must not both approve past the 15-day entitlement. Employee
        // fix (2026-12-03): pending leaves reserve their days, so the
        // check is against remaining MINUS days reserved by OTHER
        // pending leaves - the leave being approved is excluded from
        // its own reservation.
        if ($leave->status !== 'pending') {
            return back()->withErrors(['leave' => $leave->status === 'head_approved'
                ? 'This leave was already approved by the Department Head - use Final Approve (HR) for the final decision, not Approve.'
                : 'Only a pending leave can be approved.']);
        }
        // Round 5 fix (Team 1 P2 F-5): store() refuses filing for an
        // inactive employee, but approve() never checked - an employee
        // deactivated while a leave was pending could still have it
        // approved, consuming balance for a leaver. Refuse here, and
        // re-check inside the transaction below (a deactivation racing
        // the decision must not slip through the pre-check).
        $approveEmployee = Employee::find($leave->employee_id);
        if (! $approveEmployee || ! $approveEmployee->is_active) {
            return back()->withErrors(['leave' => 'This employee is inactive - the leave cannot be approved.']);
        }
        // P1 DB overlap guard (approval path): a second pending leave
        // for the same dates could be approved after this one - re-check
        // here so two overlapping leaves can never both become approved.
        // (PostgreSQL also has a DB-level exclusion constraint -
        // migration 180700.)
        // Live-test fix (2026-12-04, LeaveBusinessLogicTest #5):
        // hasOverlap() counts PENDING leaves too, so approving the FIRST
        // of two overlapping pending leaves was refused - the second
        // (still pending) leave blocked the first, and neither could
        // ever be approved. Approval must only be blocked by an already
        // APPROVED or HEAD-APPROVED leave (Haroon, 2026-12-07); a
        // pending overlap is decided when ITS turn comes (it will then
        // see this one as approved and be refused).
        // store()/update() still use hasOverlap() (pending +
        // head_approved + approved): filing a new leave on top of a
        // pending one stays refused.
        if ($this->hasApprovedOverlap($leave->employee_id, $leave->from_date, $leave->to_date, $leave->id, (bool) $leave->half_day, $leave->half_period)) {
            return back()->withErrors(['leave' => 'This employee already has another approved leave on these dates (overlap) - handle that one first.']);
        }
        $approveDays = $this->leaveDays($leave->from_date, $leave->to_date, (bool) $leave->half_day, $leave->employee);
        // P1 cross-year: each calendar year's slice is checked against
        // that year's remaining MINUS other pending reservations.
        foreach ($this->splitWorkingDaysByYear($leave->from_date, $leave->to_date, (bool) $leave->half_day, $leave->employee) as $sliceYear => $sliceDays) {
            $approveRemaining = LeaveBalance::remainingFor($leave->employee_id, $leave->type, $sliceYear);
            $approveReserved = $this->pendingDays($leave->employee_id, $leave->type, $sliceYear, $leave->id);
            $approveAvailable = $approveRemaining - $approveReserved;
            if ($sliceDays > $approveAvailable) {
                return back()->withErrors(['leave' => $approveReserved > 0
                    ? "Balance exhausted: in year {$sliceYear}, only {$approveRemaining} day(s) of this type remain, of which {$approveReserved} day(s) are already reserved for pending leave(s) - {$approveAvailable} day(s) are available, and this leave is {$sliceDays} day(s)."
                    : "Balance exhausted: in year {$sliceYear}, only {$approveRemaining} day(s) of this type remain, and this leave is {$sliceDays} day(s)."]);
            }
        }

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        // Fix (Review P1-06 / Technical P1-6): the balance check above and
        // the balance update below were check-then-act with no transaction
        // and no row lock - two approvers approving at once could both pass
        // the check and over-consume the balance. The decision + balance
        // consumption now run in ONE transaction, and adjustUsed() locks
        // the balance row (lockForUpdate), so the second approval waits
        // and then re-reads the updated balance.
        // Round 3 (Technical P1): the in-transaction re-check below reads
        // WITHOUT a row lock, and adjustUsed() had no entitled-cap
        // re-check after locking. Both are closed now: the employee row
        // is locked first (serialising concurrent decisions for this
        // employee on every driver), and adjustUsed() re-checks the cap
        // after locking and throws BalanceExhaustedException - caught
        // here and shown as a friendly error, never a 500.
        try {
            return DB::transaction(function () use ($leave, $data) {
                // P1-B: lock the LEAVE row itself inside the
                // transaction and re-check its status there (same
                // F-1 pattern as PunchCorrectionRequestController).
                // The old code locked only the employee row and read
                // $leave->status from the stale route-bound model, so
                // two concurrent approvals of the SAME leave both
                // consumed its days. The locked row is the truth.
                $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'pending') {
                    return back()->withErrors(['leave' => 'Only a pending leave can be approved - this leave was already decided.']);
                }
                $leave->refresh();
                Employee::where('id', $leave->employee_id)->lockForUpdate()->first();
                // Round 5 fix (Team 1 P2 F-5, in-transaction half): the
                // is_active pre-check above is check-then-act - re-check
                // it under the employee lock, so a deactivation racing
                // the decision refuses the approval instead of consuming
                // a leaver's balance.
                $lockedEmployee = Employee::where('id', $leave->employee_id)->first();
                if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                    return back()->withErrors(['leave' => 'This employee is inactive - the leave cannot be approved.']);
                }
                // Round 7 (Panel Round 7, F-1): re-check overlap INSIDE
                // the transaction, after the employee lock. Two approvers
                // approving two DIFFERENT overlapping pending leaves at
                // the same instant both pass the pre-check above; the
                // second one serialises on this lock and must see the
                // now-approved leave here, or both become approved. The
                // balance re-check below is unchanged and still runs.
                // Approved-or-head-approved here, like the pre-check
                // above (update() keeps hasOverlap() - pending +
                // head_approved + approved - because editing a leave
                // must not create a clash with a pending one either).
                if ($this->hasApprovedOverlap($leave->employee_id, $leave->from_date, $leave->to_date, $leave->id, (bool) $leave->half_day, $leave->half_period)) {
                    return back()->withErrors(['leave' => 'This employee already has another approved leave on these dates (overlap) - another approval just landed. Please reload the list and check.']);
                }
                // Re-check INSIDE the transaction: a concurrent approval that
                // landed after the pre-check above must be visible here, or
                // two approvals could still over-consume the same balance.
                foreach ($this->splitWorkingDaysByYear($leave->from_date, $leave->to_date, (bool) $leave->half_day, $leave->employee) as $sliceYear => $sliceDays) {
                    $remaining = LeaveBalance::remainingFor($leave->employee_id, $leave->type, $sliceYear);
                    $reserved = $this->pendingDays($leave->employee_id, $leave->type, $sliceYear, $leave->id);
                    if ($sliceDays > $remaining - $reserved) {
                        return back()->withErrors(['leave' => "Balance exhausted: in year {$sliceYear}, only {$remaining} day(s) of this type remain and this leave is {$sliceDays} day(s) (another approval may have just used the balance)."]);
                    }
                }
                $old = $leave->toArray();
                // 'status' / decided_* are NOT mass-assignable any more
                // (Leave::$fillable, Round 3) - explicit assignment.
                // (Round 5 fix, Team 1 F-6: the old $wasApproved flag
                // read $locked->status === 'approved' AFTER the lock
                // already proved the status is 'pending' - always false,
                // so the `if (! $wasApproved)` guard was vacuous.
                // Single-consumption rests on the lock + re-check above,
                // not on a flag. Removed, so the next reader is not misled.)
                //
                // Manager approval is FINAL (Haroon, 2026-12-07):
                // whoever holds the gate approves outright - status
                // 'approved' and the balance IS consumed here. This
                // reverses the earlier two-step design, where a Head
                // only set 'head_approved' and HR final-approved.
                // Acting Head (Haroon, 2026-12-06, Phase 3): a
                // delegated Head approves finally too - the
                // delegation grants head authority for that
                // department (an admin/HR login approves finally
                // as before, even with a delegation).
                $isHeadApproval = ! auth()->user()->isAdmin() && ! auth()->user()->isHr()
                    && auth()->user()->isHeadForDepartment((int) ($leave->employee?->department_id ?? 0));
                $leave->status = 'approved';
                $leave->decided_by = auth()->id();
                $leave->decided_at = now();
                $leave->decision_note = $data['decision_note'] ?? null;
                if ($isHeadApproval) {
                    // The head approver is recorded in head_decided_*
                    // too (audit trail - decided_by already holds
                    // the same head, and reports read both fields).
                    $leave->head_decided_by = auth()->id();
                    $leave->head_decided_at = now();
                    $leave->head_decision_note = $data['decision_note'] ?? null;
                }
                $leave->save();

                // Approving consumes the balance days, split by calendar
                // year (P1 cross-year fix).
                // Team 4 (2026-12-15): consumed split snapshot mein
                // likho - release bilkul yahi din wapas karega.
                $leave->consumed_days_by_year = $this->adjustUsedSplit($leave->employee_id, $leave->type, $leave->from_date, $leave->to_date, (bool) $leave->half_day, +1);
                $leave->save();

                AuditLog::record('leave.approved', $leave, $old, $leave->fresh()->toArray());
                $this->notifyLeaveOwner($leave, 'approved');

                return redirect()->route('leaves.index')
                    ->with('success', 'Leave approved.');
            });
        } catch (BalanceExhaustedException $e) {
            return back()->withErrors(['leave' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
            // P2-02: a concurrent approval can still trip the DB
            // unique/exclusion guard (PG exclusion constraint, or the
            // balance unique index) after the app-level overlap and
            // balance checks passed - that used to surface as a raw
            // 500. Show a friendly "already exists / already decided"
            // error instead; any other DB error still throws.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withErrors(['leave' => 'This leave could not be approved - another leave for the same dates was just approved, or the balance was just used by another approval. Please reload the list and check.']);
            }
            throw $e;
        }
    }

    /**
     * Final approval of a LEGACY head_approved leave (Haroon,
     * 2026-12-07: manager approval is final now, so new leaves
     * never reach head_approved through the controller - the
     * leaves still sitting in that state were approved by a
     * Head under the old two-step design, and HR finalises
     * them here; they are never auto-approved or auto-rejected).
     *
     * HR/admin ONLY (Gate 'final-approve-leaves'): a Department Head
     * gets a 403 here even for their own department. Moves a
     * head_approved leave to 'approved' and ONLY then consumes the
     * balance via adjustUsedSplit(+1). The balance is RE-CHECKED at
     * this step (remaining minus other pending reservations, this
     * leave excluded) - a balance that fit at the head step may not
     * fit any more. Same transaction + leave-row-lock + overlap
     * re-check pattern as approve(), so two final approvals of the
     * same leave can never both consume its days.
     */
    public function finalApprove(Request $request, Leave $leave)
    {
        Gate::authorize('final-approve-leaves');
        $this->blockSelfDecision($leave);

        // Master Report 8 P1: the head approver can never give the
        // final approval too - one person must not carry a leave
        // through both steps (same rule as corrections and shift
        // changes). Unreachable via roles today (a department
        // manager's effective role is never admin/HR), but enforced
        // here anyway so a future role change cannot silently
        // collapse the two steps into one.
        if ($leave->head_decided_by !== null && (int) $leave->head_decided_by === (int) auth()->id()) {
            return back()->withErrors(['leave' => 'You already approved this leave as Department Head - final approval must come from another HR approver or admin.']);
        }

        if ($leave->status !== 'head_approved') {
            return back()->withErrors(['leave' => $leave->status === 'pending'
                ? 'This leave is still pending - the Department Head approves it from the Leaves list (their approval is final now); final approval here is only for older head-approved leaves.'
                : 'Only a head-approved leave can be final-approved.']);
        }
        $finalEmployee = Employee::find($leave->employee_id);
        if (! $finalEmployee || ! $finalEmployee->is_active) {
            return back()->withErrors(['leave' => 'This employee is inactive - the leave cannot be final-approved.']);
        }
        if ($this->hasApprovedOverlap($leave->employee_id, $leave->from_date, $leave->to_date, $leave->id, (bool) $leave->half_day, $leave->half_period)) {
            return back()->withErrors(['leave' => 'This employee already has another approved leave on these dates (overlap) - handle that one first.']);
        }
        // Balance re-check at final time: the head approval only
        // RESERVED the days - another approval may have consumed the
        // balance since. Same per-year slices as approve().
        foreach ($this->splitWorkingDaysByYear($leave->from_date, $leave->to_date, (bool) $leave->half_day, $leave->employee) as $sliceYear => $sliceDays) {
            $finalRemaining = LeaveBalance::remainingFor($leave->employee_id, $leave->type, $sliceYear);
            $finalReserved = $this->pendingDays($leave->employee_id, $leave->type, $sliceYear, $leave->id);
            $finalAvailable = $finalRemaining - $finalReserved;
            if ($sliceDays > $finalAvailable) {
                return back()->withErrors(['leave' => $finalReserved > 0
                    ? "Balance exhausted: in year {$sliceYear}, only {$finalRemaining} day(s) of this type remain, of which {$finalReserved} day(s) are already reserved for pending leave(s) - {$finalAvailable} day(s) are available, and this leave is {$sliceDays} day(s)."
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
                    return back()->withErrors(['leave' => 'Only a head-approved leave can be final-approved - this leave was already decided.']);
                }
                // Master Report 8 P1: head != final check, re-checked
                // on the LOCKED row inside the transaction (a head
                // approval racing the final approval must not slip
                // through the pre-check above).
                if ($locked->head_decided_by !== null && (int) $locked->head_decided_by === (int) auth()->id()) {
                    return back()->withErrors(['leave' => 'You already approved this leave as Department Head - final approval must come from another HR approver or admin.']);
                }
                $leave->refresh();
                Employee::where('id', $leave->employee_id)->lockForUpdate()->first();
                $lockedEmployee = Employee::where('id', $leave->employee_id)->first();
                if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                    return back()->withErrors(['leave' => 'This employee is inactive - the leave cannot be final-approved.']);
                }
                if ($this->hasApprovedOverlap($leave->employee_id, $leave->from_date, $leave->to_date, $leave->id, (bool) $leave->half_day, $leave->half_period)) {
                    return back()->withErrors(['leave' => 'This employee already has another approved leave on these dates (overlap) - another approval just landed. Please reload the list and check.']);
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

                // Final approval consumes the balance days, split by
                // calendar year (P1 cross-year fix) - the head approval
                // consumed nothing, so this is the single consumption.
                // Team 4 (2026-12-15): consumed split snapshot mein
                // likho - release bilkul yahi din wapas karega.
                $leave->consumed_days_by_year = $this->adjustUsedSplit($leave->employee_id, $leave->type, $leave->from_date, $leave->to_date, (bool) $leave->half_day, +1);
                $leave->save();

                AuditLog::record('leave.final_approved', $leave, $old, $leave->fresh()->toArray());
                // Final wording: the leave IS approved now.
                $this->notifyLeaveOwner($leave, 'approved');

                return redirect()->route('leaves.index')
                    ->with('success', 'Leave finally approved - balance days consumed.');
            });
        } catch (BalanceExhaustedException $e) {
            return back()->withErrors(['leave' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withErrors(['leave' => 'This leave could not be final-approved - another leave for the same dates was just approved, or the balance was just used by another approval. Please reload the list and check.']);
            }
            throw $e;
        }
    }

    /**
     * Reject a PENDING or HEAD-APPROVED leave (Round 4 P0 #2) - a
     * reason note is mandatory. An approved leave must go through
     * Cancel, never Reject: rejecting an approved leave silently
     * released its days and rewrote a decision. A pending rejection
     * consumes nothing, so there is no balance release here.
     *
     * A HEAD-APPROVED leave (legacy state, Haroon 2026-12-07: new
     * leaves never reach it) may be rejected only by HR/admin - a
     * Department Head gets a 403, even for their own department.
     * Rejecting a head_approved leave is final and consumes
     * nothing (the head approval reserved only).
     */
    public function reject(Request $request, Leave $leave)
    {
        Gate::authorize('approve-leaves');
        $this->blockSelfDecision($leave);
        // Department scope: another department's leave is a 403.
        $this->authorizeDepartmentDecision($leave);

        if (! in_array($leave->status, ['pending', 'head_approved'], true)) {
            return back()->withErrors(['leave' => 'Only a pending or head-approved leave can be rejected - an approved leave goes back via Cancel, not Reject.']);
        }
        // A Department Head's decision is step 1 only - once a leave
        // is head_approved, only HR/admin may reject it (final step).
        // Acting Head (Haroon, 2026-12-06, Phase 3): a delegated
        // Head is bound by the same rule (unless deciding as HR/admin).
        $actor = auth()->user();
        $isHeadOnly = ! $actor->isAdmin() && ! $actor->isHr()
            && $actor->isHeadForDepartment((int) ($leave->employee?->department_id ?? 0));
        if ($leave->status === 'head_approved' && $isHeadOnly) {
            abort(403, 'This leave was already approved by the Department Head - only HR can reject it now (final decision).');
        }

        $data = $request->validate([
            'decision_note' => 'required|string|max:1000',
        ]);

        // P1-B (P2-A): reject() had NO transaction and NO lock at all -
        // two concurrent rejects both wrote, and a reject could land
        // between approve()'s pre-check and its commit, leaving an
        // approved leave with a 'leave.rejected' audit row. Same
        // leave-row-lock pattern as approve() now.
        return DB::transaction(function () use ($leave, $data) {
            $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['pending', 'head_approved'], true)) {
                return back()->withErrors(['leave' => 'Only a pending or head-approved leave can be rejected - this leave was already decided.']);
            }
            // Master Report 8 P1-28: re-check the head rules + the
            // employee's active state on the LOCKED row, not only
            // pre-transaction - a head approval (or a deactivation)
            // racing the rejection must refuse it.
            $actor = auth()->user();
            $isHeadOnly = ! $actor->isAdmin() && ! $actor->isHr()
                && $actor->isHeadForDepartment((int) ($leave->employee?->department_id ?? 0));
            if ($locked->status === 'head_approved' && $isHeadOnly) {
                return back()->withErrors(['leave' => 'This leave was already approved by the Department Head - only HR can reject it now (final decision).']);
            }
            $lockedEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
            if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                return back()->withErrors(['leave' => 'This employee is inactive - the leave cannot be rejected.']);
            }
            $leave->refresh();

            $old = $leave->toArray();
            // 'status' / decided_* are NOT mass-assignable any more
            // (Leave::$fillable, Round 3) - explicit assignment.
            $leave->status = 'rejected';
            $leave->decided_by = auth()->id();
            $leave->decided_at = now();
            $leave->decision_note = $data['decision_note'];
            $leave->save();

            // Round 5 fix (Team 2 P1-1): a pending leave rejected AFTER
            // the year-end rollover had its days subtracted from the
            // earned carry at rollover time - restore the carry now that
            // the reservation is gone (no-op for casual/sick, and when
            // no rollover has run yet).
            LeaveBalance::restoreCarryAfterRejection((int) $leave->employee_id, $leave->type, (int) Carbon::parse($leave->from_date)->format('Y'));

            AuditLog::record('leave.rejected', $leave, $old, $leave->fresh()->toArray());
            $this->notifyLeaveOwner($leave, 'rejected');

            return redirect()->route('leaves.index')
                ->with('success', 'Leave rejected.');
        });
    }

    /**
     * Cancel a leave (Round 4 P0 #3 - rewritten).
     *
     * PENDING leave: the owner or an approver (admin/HR) may cancel;
     * no self-decision block - cancelling your own pending request
     * only removes your own request, and consumes no balance days.
     *
     * HEAD-APPROVED leave (two-step approval, 2026-12-04): cancels
     * exactly like a pending leave - the owner or an approver (the
     * Department Head of their own department, or HR/admin) may
     * cancel it, and nothing is released because the head approval
     * consumed no balance days.
     *
     * APPROVED leave: ONLY an admin (Gate 'approve-leaves') and ONLY
     * someone OTHER than the owner - blockSelfDecision() applies.
     * An approved leave is NEVER rejected; its only way back is
     * Cancel, with a mandatory decision note, decided_by/decided_at
     * set, status 'cancelled' (migration 170200 widened the CHECK)
     * and the consumed balance days released. Pending-cancel needs
     * no note (defaults to 'Cancelled by ...').
     */
    public function cancel(Request $request, Leave $leave)
    {
        $user = auth()->user();
        // Master Report 7 (Technical P1-1): ownership via
        // actorEmployeeId() - an unlinked owner (email-matched
        // employee record) may cancel their own pending leave too.
        $isOwner = $this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $leave->employee_id;
        $canDecide = Gate::allows('approve-leaves');
        // Department scope: a department manager may cancel only
        // their own department's leaves (an owner cancelling their
        // own leave always passes - it is in their own department).
        if ($canDecide) {
            $this->authorizeDepartmentDecision($leave);
        }

        if (in_array($leave->status, ['pending', 'head_approved'], true)) {
            if (! $isOwner && ! $canDecide) {
                abort(403, 'You can only cancel your own leave.');
            }

            // P1-B: pending-cancel had no transaction / lock either -
            // two concurrent cancels both wrote duplicate audit rows.
            return DB::transaction(function () use ($leave, $user) {
                $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
                if (! in_array($locked->status, ['pending', 'head_approved'], true)) {
                    return back()->withErrors(['leave' => 'Only a pending or head-approved leave can be cancelled this way - this leave was already decided.']);
                }
                $leave->refresh();

                $old = $leave->toArray();
                // 'status' / decided_* are NOT mass-assignable any more
                // (Leave::$fillable, Round 3) - explicit assignment.
                $leave->status = 'cancelled';
                $leave->decided_by = $user->id;
                $leave->decided_at = now();
                $leave->decision_note = 'Cancelled by ' . $user->name . ' (' . $user->effectiveRole() . ')';
                $leave->save();

                // Round 5 fix (Team 2 P1-1): same carry restore as
                // reject() - a pending leave cancelled after the rollover
                // frees the reservation that suppressed the earned carry.
                LeaveBalance::restoreCarryAfterRejection((int) $leave->employee_id, $leave->type, (int) Carbon::parse($leave->from_date)->format('Y'));

                AuditLog::record('leave.cancelled', $leave, $old, $leave->fresh()->toArray());
                $this->notifyLeaveOwner($leave, 'cancelled');

                return redirect()->route('leaves.index')
                    ->with('success', 'Leave cancelled.');
            });
        }

        if ($leave->status === 'approved') {
            Gate::authorize('approve-leaves');
            // Round 4 P0 #3: an admin must NOT cancel their OWN
            // approved leave - decided_by would be themselves and
            // the balance days would come back to themselves.
            $this->blockSelfDecision($leave);

            $data = $request->validate([
                'decision_note' => 'required|string|max:1000',
            ]);

            // Same transaction + row-lock rule as approve(): the status
            // change and the balance release must land together, never half.
            return DB::transaction(function () use ($leave, $user, $data) {
                // P1-B: lock the LEAVE row and re-check 'approved'
                // inside the transaction - the old code locked nothing
                // here, so two concurrent cancels of the same approved
                // leave both released its days (double release).
                $locked = Leave::where('id', $leave->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== 'approved') {
                    return back()->withErrors(['leave' => 'Only an approved leave can be cancelled this way - this leave was already decided.']);
                }
                $leave->refresh();
                Employee::where('id', $leave->employee_id)->lockForUpdate()->first();
                $old = $leave->toArray();
                // 'status' / decided_* are NOT mass-assignable any more
                // (Leave::$fillable, Round 3) - explicit assignment.
                $leave->status = 'cancelled';
                $leave->decided_by = $user->id;
                $leave->decided_at = now();
                $leave->decision_note = $data['decision_note'];
                $leave->save();
                // Release the days the approved leave had consumed, split
                // by calendar year (P1 cross-year fix).
                // Team 4 (2026-12-15): snapshot se release - holiday
                // beech mein add ho gayi ho to bhi poore din wapas.
                $this->releaseConsumedDays($leave, (int) $leave->employee_id, $leave->type, $leave->from_date, $leave->to_date, (bool) $leave->half_day);

                // Round 5 fix (Team 2 P1-1): same carry restore as the
                // pending branches - this leave may have been PENDING at
                // rollover time (its days reserved, carry suppressed)
                // and approved only afterwards; cancelling it frees the
                // days again, so the suppressed carry comes back.
                LeaveBalance::restoreCarryAfterRejection((int) $leave->employee_id, $leave->type, (int) Carbon::parse($leave->from_date)->format('Y'));

                AuditLog::record('leave.cancelled', $leave, $old, $leave->fresh()->toArray());
                $this->notifyLeaveOwner($leave, 'cancelled');

                return redirect()->route('leaves.index')
                    ->with('success', 'Approved leave cancelled - balance days have been returned.');
            });
        }

        return back()->withErrors(['leave' => 'Only a pending, head-approved or approved leave can be cancelled - a rejected/cancelled leave is final.']);
    }

    /**
     * In-app notification for a leave decision (Panel P1 - no email/SMTP
     * needed: this is a database notification, shown in the nav bell and
     * the notifications list). Notifies the leave owner's login account
     * when one is linked; an unlinked employee simply gets no notification.
     * Best-effort: a notification failure must never roll back the decision.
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
     * Filing notification (two-step approval, P1-3, 2026-12-04): the
     * Department Head of the applicant's department and HR/admin are
     * told a leave was filed. The filer themselves is skipped (they
     * know). Best-effort: a notification failure must never roll back
     * the filing.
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
                $isHeadOfDept = $departmentId > 0
                    && $user->isHeadForDepartment($departmentId);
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
     * IDOR scope check: an approver (admin OR HR - Gate
     * 'approve-leaves') may open any leave; a department manager
     * only leaves of their OWN department (direct URL / IDOR
     * included), otherwise 403; everyone else only their own
     * leaves, otherwise 403. (P0 #1: the old isAdmin()-only check
     * made HR blind - HR could not even open the leaves they had to
     * approve.)
     */
    /**
     * Round 6 (Panel Round 5, Dept Manager note): a department
     * manager is view + decide only - they may approve/reject/
     * cancel their own department's leaves, but they may NEVER edit
     * a colleague's leave (dates, type or employee). Editing is an
     * admin/HR correction, or the owner's own pending leave. A
     * manager editing their OWN pending leave is still allowed
     * (same owner path as any employee).
     */
    protected function authorizeLeaveEdit(Leave $leave): void
    {
        $user = auth()->user();
        if ($user->isDepartmentManager()
            && $this->actorEmployeeId() !== (int) $leave->employee_id) {
            abort(403, 'A department manager cannot edit another employee\'s leave - view and decide only. Ask an admin or HR to correct it.');
        }
    }

    /**
     * Is the acting user the owner of this leave? (Owner-delete
     * 403, FIFTH regression, 2026-12-05 - LeaveBusinessLogicTest
     * owner + unlinked-owner delete both 403 on DELETE of their
     * own pending leave, after the round-5 leave-side signals.)
     *
     * REAL ROOT CAUSE: rounds 1–5 decided ownership by piling up
     * identity signals, each read through a different path that
     * can diverge on its own - the hydrated users.employee_id,
     * a fresh-DB read of that same column, the lazy
     * user->employee relation, the reverse
     * leave->employee->user relation, and a PHP email string
     * compare. Any ONE divergence 403s the real owner, and
     * nothing says which signal failed: a stale/divergent
     * users.employee_id (incl. migration 180600's duplicate-link
     * cleanup NULLing all but the earliest link per employee,
     * and its email fallback only running when the link is NULL,
     * never when it holds a WRONG non-zero value); an employee
     * record with NO email at all, so the email signal is dead
     * for a linked owner (the linked fixture's employee has no
     * email); an instance-cached relation on the acting user.
     * Every round added another signal instead of replacing the
     * decision, so the same 403 came back a fifth time.
     *
     * FIX: ONE authoritative database query, starting from the
     * leave's own employee row. The acting login owns the leave
     * iff a users row with the acting id is linked to that
     * employee (users.employee_id) OR carries that employee's
     * email (case/whitespace-insensitive, so it matches the old
     * PHP strtolower/trim compare). No hydrated model, no lazy
     * relation, no PHP string compare - there is only one place
     * left that can diverge, the stored link/email itself.
     * Both branches are the actor's OWN record, so the union can
     * never grant another employee's leave - HR / a manager
     * still 403s on someone else's pending leave (pinned by
     * test_hr_cannot_delete_another_employees_pending_leave).
     * The allow/deny rule is UNCHANGED: pending - owner or
     * admin; decided - admin only; approved/head_approved -
     * never deleted.
     */
    protected function isLeaveOwner(Leave $leave): bool
    {
        $userId = (int) auth()->id();
        $target = (int) $leave->employee_id;
        if ($userId <= 0 || $target <= 0) {
            return false;
        }

        return DB::table('employees')
            ->where('employees.id', $target)
            ->where(function ($query) use ($userId) {
                $query->whereExists(function ($sub) use ($userId) {
                    $sub->select(DB::raw(1))->from('users')
                        ->whereColumn('users.employee_id', 'employees.id')
                        ->where('users.id', $userId);
                })->orWhereExists(function ($sub) use ($userId) {
                    $sub->select(DB::raw(1))->from('users')
                        ->where('users.id', $userId)
                        ->whereRaw('LOWER(TRIM(users.email)) = LOWER(TRIM(employees.email))');
                });
            })
            ->exists();
    }

    /**
     * The acting user's linked employee id, read FRESH from the
     * database (live-test fix #2, 2026-12-04 - see destroy()).
     * Ownership decisions in this controller use DB truth, never
     * the in-memory user model's employee_id: the live
     * owner-delete test 403'd twice while every in-memory
     * comparison in this controller read correct, so the hydrated
     * value is no longer trusted for an ownership decision.
     *
     * Master Report 7 (Technical P1-1): when users.employee_id is
     * NULL (an unlinked login - creatable from the UI, and the
     * seeder used to never re-link on re-run), fall back to the
     * employee record whose email matches the login's email.
     * Employees.email is unique, so the match is unambiguous, and
     * the fallback only ever ADDS ownership for the login's own
     * record - it never grants anyone else's leave. A login with
     * neither a link nor a matching employee record gets 0 and
     * owns nothing (fail closed, as before).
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

    protected function authorizeLeaveAccess(Leave $leave): void
    {
        // A Head reads their own department's leaves even when the
        // approve toggle is OFF - the toggle removes only the
        // decision, never the view (Role Rights promise: "removes
        // only the Approve / Reject buttons"). The department scope
        // still applies, so another department's leave 403s.
        if (auth()->user()->isDepartmentManager() || auth()->user()->hasActiveDelegation()) {
            $this->authorizeDepartmentDecision($leave);

            return;
        }

        if (Gate::allows('approve-leaves')) {
            return;
        }

        // Live-test fix #2 (2026-12-04, LeaveBusinessLogicTest #1 -
        // REGRESSION): the int-cast fix (70b9d3bd) is present, yet the
        // live owner-delete test still 403'd - so the cause was never
        // the comparison's types. Ownership is now resolved from a
        // FRESH database read (actorEmployeeId()), not from the
        // in-memory user model's employee_id, in this gate and in
        // destroy(). Same rule, DB truth instead of hydrated truth.
        if ($this->actorEmployeeId() !== (int) $leave->employee_id) {
            abort(403, 'You can only view/edit your own leave.');
        }
    }

    /**
     * Department scope for leave DECISIONS (approve / reject /
     * cancel) and access: a department manager deciding, opening or
     * editing another department's leave gets a 403. Admin and
     * global HR are unscoped. blockSelfDecision() still applies on
     * top - a department manager can never decide their own leave.
     */
    protected function authorizeDepartmentDecision(Leave $leave): void
    {
        $user = auth()->user();
        // Acting Head (Haroon, 2026-12-06, Phase 3): a Head - real
        // or delegated - decides only their headed departments'.
        if (! $user->isDepartmentManager() && ! $user->hasActiveDelegation()) {
            return;
        }

        if (! $user->isHeadForDepartment((int) ($leave->employee?->department_id ?? 0))) {
            abort(403, 'You can only approve/reject/cancel leaves of your own department.');
        }
    }

    /**
     * Nobody approves, rejects, cancels or deletes their own leave
     * request. Round 6 (Panel Round 5, Dept Manager note): a
     * self-decision is a 403, exactly like a cross-department
     * decision (authorizeDepartmentDecision) and an owner
     * employee_id change in update() - the old redirect-with-error
     * was inconsistent with every other scope denial, and the
     * Approve/Reject buttons on your own leave are now hidden in
     * the views, so a self-decision only ever arrives via a direct
     * request. Aborts, returns nothing.
     */
    protected function blockSelfDecision(Leave $leave): void
    {
        // Master Report 7 (Technical P1-1): ownership via
        // actorEmployeeId() - the resolved id, including the email
        // fallback for an unlinked login. An unlinked approver whose
        // email matches the applicant's employee record is still the
        // applicant, and must not decide their own leave.
        $actorEmployeeId = $this->actorEmployeeId();
        if ($actorEmployeeId > 0 && $actorEmployeeId === (int) $leave->employee_id) {
            abort(403, 'You cannot approve, reject, cancel or delete your own leave - ask another admin to decide it.');
        }

        // Round 5 P0 #2: the leave's CURRENT employee_id may have been
        // rewritten after applying - check who ORIGINALLY applied (the
        // leave.created audit entry keeps the first employee_id). If
        // the approver was the original applicant, this is still a
        // self-decision even after an employee_id change. (update()
        // now also 403s any owner employee_id change outright, so the
        // bypass is closed at both ends; this is the second lock.)
        $created = AuditLog::where('action', 'leave.created')
            ->where('auditable_type', Leave::class)
            ->where('auditable_id', $leave->id)
            ->orderByDesc('id')
            ->first();
        $originalEmployeeId = $created?->new_values['employee_id'] ?? null;
        if ($originalEmployeeId && $actorEmployeeId > 0
            && (int) $originalEmployeeId === $actorEmployeeId) {
            abort(403, 'You cannot decide your own leave - ask another admin to decide it. (Original applicant check)');
        }
    }

    /**
     * Working-day count for a leave (from_date..to_date), per THIS
     * employee's own schedule (WorkSchedule) - off days, holidays
     * and pre-joining days never count (ReportController already
     * counted working days only, so leave counts and the payroll
     * report no longer disagree). Returns a float because a
     * half-day leave counts 0.5 (Round 5 P1 #16): a half-day leave
     * is one single day, so it is 0.5 when that day is a working
     * day, 0 on an off day or holiday.
     * Employee LAZMI hai: the old Mon-Fri fallback was removed
     * (2026-12-05 cleanup audit) - it counted wrong days for
     * Security/Maintenance staff. $employee is null only when the
     * employee row itself is gone (deleted) - then nothing counts
     * (0.0), never a guessed Mon-Fri count: a deleted employee's
     * historic leave must not move any balance. All live call sites
     * pass a verified employee (store/update guard $targetEmployee;
     * approve/finalApprove guard $approveEmployee; pendingDays /
     * takenByType / adjustUsedSplit pass Employee::find(), null
     * only for a deleted row).
     */
    protected function leaveDays($from, $to, bool $halfDay = false, ?Employee $employee = null, $holidays = null): float
    {
        if (! $employee) {
            return 0.0;
        }

        // Q9 (security audit 2026-12-08): holidays EK dafa lo aur
        // pass karo. workingDaysInRange() khud bhi ek dafa leta
        // hai, lekin yahan saaf likhna behtar hai: jo caller
        // kai leaves gin raha ho, woh apni holidays ek dafa le
        // kar yahan pass kar sakta hai, har leave par nayi query
        // nahi. $holidays null ho to is range ki ek query hoti
        // hai, kabhi har din par nahi.
        if ($holidays === null) {
            $holidays = \App\Models\Holiday::datesBetween(
                \Illuminate\Support\Carbon::parse($from)->toDateString(),
                \Illuminate\Support\Carbon::parse($to)->toDateString()
            );
        }

        return \App\Services\WorkSchedule::workingDaysInRange($employee, $from, $to, $halfDay, $holidays);
    }

    /**
     * Working days of a leave split by CALENDAR YEAR: [year => days].
     * A leave from 2026-12-30 to 2027-01-02 charges its December days
     * to 2026 and its January days to 2027 - never all to from_date
     * year (P1 cross-year fix). Half-day is a single day: 0.5 in that
     * day's year (0 when it falls on a weekend).
     * Schedule (2026-12-05): per-employee WorkSchedule (uske apne
     * off days). The old Mon-Fri fallback was removed (2026-12-05
     * cleanup audit); $employee null (deleted employee row) means
     * no days at all - see leaveDays() above.
     */
    protected function splitWorkingDaysByYear($from, $to, bool $halfDay = false, ?Employee $employee = null): array
    {
        if (! $employee) {
            return [];
        }

        return \App\Services\WorkSchedule::workingDaysByYear($employee, $from, $to, $halfDay);
    }

    /**
     * Consume ($sign = +1) or release ($sign = -1) used days, split
     * by calendar year. Team 4 (2026-12-15): split wapas bhi karta
     * hai taake approval usay snapshot mein likh sake.
     */
    protected function adjustUsedSplit(int $employeeId, string $type, $from, $to, bool $halfDay, int $sign): array
    {
        $employee = Employee::find($employeeId);
        $split = $this->splitWorkingDaysByYear($from, $to, $halfDay, $employee);
        foreach ($split as $year => $days) {
            $this->adjustUsed($employeeId, $type, $year, $sign * $days);
        }

        return $split;
    }

    /**
     * Team 4 (2026-12-15): approved leave ke consume hue din
     * wapas karo - snapshot se, dobara gin kar NAHI. Beech mein
     * holiday/shift/off-days badal jayein to dobara ginna consume
     * se kam/zyada release karta tha aur balance mein din phans
     * jate thay. Snapshot null ho (is fix se pehle ki approved
     * row) to purana hisaab hi chalega - asal consumed din ab
     * maloom nahi ho sakte. Release ke baad snapshot saaf, taake
     * dobara approval naya snapshot likhe.
     */
    protected function releaseConsumedDays(Leave $leave, int $employeeId, string $type, $from, $to, bool $halfDay): void
    {
        $snapshot = $leave->consumed_days_by_year;
        if (is_array($snapshot) && $snapshot !== []) {
            foreach ($snapshot as $year => $days) {
                $this->adjustUsed($employeeId, $type, (int) $year, -1 * (float) $days);
            }
        } else {
            $this->adjustUsedSplit($employeeId, $type, $from, $to, $halfDay, -1);
        }
        $leave->consumed_days_by_year = null;
        $leave->save();
    }

    /** Add ($days > 0) or release ($days < 0) used days, never below 0. Float: half-day steps are 0.5. */
    protected function adjustUsed(int $employeeId, string $type, int $year, float $days): void
    {
        // Fix (Review P1-06): lock the balance row inside the caller's
        // transaction (lockForUpdate) so two concurrent approvals cannot
        // both read the same `used` value and over-consume the balance.
        // Round 3 (Technical P1): the old code called ensureFor() when
        // the locked read missed - that create ran OUTSIDE the lock, so
        // two concurrent approvals could still create/race the row.
        // ensureFor() is now race-safe itself (insertOrIgnore), and the
        // row is re-read UNDER the lock before any write, so the
        // entitled-cap re-check below always sees the latest committed
        // `used` value.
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
        // Round 3 (Technical P1): entitled-cap re-check AFTER locking -
        // consuming days must never push `used` past `entitled`, even if
        // a concurrent approval landed between the caller's pre-check
        // and this lock. Releasing days (negative $days) is always safe.
        if ($days > 0 && $newUsed > (float) $balance->entitled) {
            throw new BalanceExhaustedException(
                "Balance exhausted: {$type} {$year} has {$balance->entitled} day(s) entitled and {$balance->used} day(s) already used - this decision needs {$days} more day(s) (another approval may have just used the balance)."
            );
        }
        $balance->update(['used' => $newUsed]);
    }

    /**
     * True when the employee already has an approved, pending or
     * head-approved leave overlapping the given dates. $ignoreId skips
     * the leave being edited. Used by store()/update() (filing and
     * editing): a new or edited leave must not clash with a pending
     * one either. Two-step approval (2026-12-04): a head_approved
     * leave is still a LIVE reservation - a new filing on its dates
     * is refused exactly like a pending one.
     *
     * Round 5 fix (Team 2 P2-1): two complementary HALF-DAY leaves on the
     * SAME single day (first_half + second_half) are NOT an overlap -
     * 0.5 + 0.5 = one full day, and the employee must be able to file the
     * second half without cancelling and refiling as a full day. Any other
     * combination still overlaps (full day vs anything, same half twice,
     * multi-day ranges). Pass the new leave's $halfDay / $halfPeriod so
     * the check can tell a complementary half from a real clash.
     * NOTE (PostgreSQL): the app allows the pair, and since Round 8
     * migration 2026_12_04_000010 the database constraint allows it
     * too - the exclusion now uses a half-day-aware tsrange
     * (first_half [00:00, 12:00), second_half [12:00, 24:00)), so
     * complementary halves no longer trip the DB guard, while
     * full-day and same-half overlaps stay blocked there as well.
     */
    protected function hasOverlap(int $employeeId, string $from, string $to, $ignoreId = null, bool $halfDay = false, ?string $halfPeriod = null): bool
    {
        // 2026-12-05 (LeaveBusinessLogicTest failure 7 - same class of
        // bug): $from/$to can arrive as Carbon (approve() /
        // finalApprove() pass $leave->from_date / $leave->to_date,
        // which the Leave date accessors return as Carbon startOfDay)
        // - the query then binds '2026-12-08 00:00:00' while SQLite
        // stores DATE '2026-12-08', and TEXT '2026-12-08' >=
        // '2026-12-08 00:00:00' is FALSE, so a boundary-touching
        // overlap (second leave starts on the first one's last day)
        // is silently missed. Normalise to Y-m-d first; store() /
        // update() pass plain 'Y-m-d' strings already, so this is a
        // no-op for them. (PostgreSQL casts DATE vs TIMESTAMP
        // correctly, so this only ever bit the SQLite laptop run.)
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
     * Approved-or-head-approved overlap (approval path - see
     * approve() / finalApprove()): true when the employee already
     * has an APPROVED or HEAD-APPROVED leave overlapping the given
     * dates (ignoring $ignoreId, usually the leave being approved).
     * Pending leaves do NOT block an approval - otherwise the first
     * of two overlapping pending leaves could never be approved (the
     * pending one blocks the first, the approved first then blocks
     * the second - live-test failure #5, 2026-12-04). Filing/editing
     * still uses hasOverlap() (pending + head_approved + approved).
     * The same complementary-half rule as hasOverlap() applies: an
     * approved first_half does not block approving the second_half of
     * the same day (and vice versa).
     *
     * Haroon ka faisla (2026-12-07): head_approved chhutti bhi
     * approved jaisi hi hai - us ki dates par doosri chhutti approve
     * nahi ho sakti. Ye sirf APPROVAL ka rasta rokta hai; filing ka
     * nahi (filing ke liye hasOverlap() pehle se head_approved ko
     * ginta hai), aur pending chhutti ko nahi rokta.
     */
    protected function hasApprovedOverlap(int $employeeId, string $from, string $to, $ignoreId = null, bool $halfDay = false, ?string $halfPeriod = null): bool
    {
        // 2026-12-05 (LeaveBusinessLogicTest failure 7): normalise to
        // Y-m-d - see hasOverlap() above. approve() / finalApprove()
        // pass $leave->from_date / $leave->to_date as Carbon (Leave
        // date accessors return Carbon startOfDay), so without this
        // the query binds '2026-12-08 00:00:00' against stored DATE
        // '2026-12-08' and a boundary overlap is missed: first leave
        // 2026-12-07→2026-12-08 (approved), second 2026-12-08→
        // 2026-12-09 - stored to_date '2026-12-08' >= bound
        // '2026-12-08 00:00:00' is FALSE in SQLite TEXT comparison,
        // so the second approval saw no approved overlap and
        // succeeded with no 'leave' session error. After this fix
        // both the approve() pre-check and the in-transaction
        // re-check see the approved first leave and refuse the
        // second with the 'leave' error, leaving it pending.
        $from = Carbon::parse($from)->toDateString();
        $to = Carbon::parse($to)->toDateString();
        $overlapping = Leave::where('employee_id', $employeeId)
            ->whereIn('status', ['approved', 'head_approved'])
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
     * True when $existing and the new leave are the two halves of ONE
     * day: both are single-day half-day leaves on the same date, with
     * opposite half_periods (first_half vs second_half). Everything
     * else is a real overlap.
     */
    protected function isComplementaryHalf($existing, string $from, string $to, bool $halfDay, ?string $halfPeriod): bool
    {
        if (! $halfDay || ! $halfPeriod || ! $existing->half_day || ! $existing->half_period) {
            return false;
        }
        // Normalise: callers pass strings (store/update) or Carbon
        // instances (approve, via the date cast) - compare Y-m-d strings.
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
     * Days reserved by PENDING and HEAD-APPROVED leaves (Employee fix
     * 2026-12-03, extended 2026-12-04 for the two-step flow). A pending
     * leave reserves its working days against the balance from the
     * moment it is applied, so a second leave cannot be filed or
     * approved past the entitlement and fail only at approve time. A
     * head_approved leave reserves the SAME way - the Head's approval
     * consumed nothing, so its days stay reserved until HR final-
     * approves (consumed) or rejects/cancels (freed). No schema
     * change: reservation is computed live from pending + head_approved
     * rows (approved days live in LeaveBalance::used).
     * $ignoreId excludes one leave (the one being edited/approved).
     */
    protected function pendingDays(int $employeeId, string $type, int $year, $ignoreId = null): float
    {
        $employee = Employee::find($employeeId);
        // Fix (Review P1-02 / Technical P1-1, remainder): the old code
        // filtered whereYear(from_date) and then charged the leave's FULL
        // working days to that year - a Dec->Jan pending leave reserved
        // all its days in the from-year and none in the to-year. Now the
        // leave is only counted when it overlaps the year, and only that
        // year's slice of its working days is reserved.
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

    /** Pending-reserved days per leave type for one employee/year. */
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
     * Approved days taken per leave type for one employee, current year
     * (inclusive day counts). Kept for reference - the create view now
     * shows the remaining balance (entitled minus used) instead.
     *
     * Haroon ka faisla (2026-12-07): head_approved chhutti ke din bhi
     * taken mein gine jate hain, approved jaisi hi. Ye gintee live
     * query hai (status se), koi stored counter nahi - HR ke reject
     * karte hi chhutti status se nikal jati hai aur taken se bhi
     * nikal jati hai; alag se rollback ki zaroorat nahi. Balance ka
     * stored counter (`used`) is se nahi badalta - woh sirf final
     * approval par bharata hai (adjustUsedSplit).
     */
    protected function takenByType($employeeId): array
    {
        $employee = Employee::find($employeeId);
        $taken = ['casual' => 0, 'earned' => 0, 'sick' => 0];
        if (! $employeeId) {
            return $taken;
        }

        $year = Carbon::now()->year;
        // Item 1: split by calendar year like pendingDays() /
        // splitWorkingDaysByYear() - the old code filtered
        // whereYear(from_date) and charged the leave's FULL working
        // days to that year, so a Dec 30 -> Jan 2 leave overstated
        // the from-year and showed 0 in the to-year.
        $leaves = Leave::where('employee_id', $employeeId)
            ->whereIn('status', ['approved', 'head_approved'])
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
