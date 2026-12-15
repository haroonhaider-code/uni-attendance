<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\PunchCorrectionRequest;
use App\Notifications\PunchCorrectionDecisionNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Punch Correction Requests (Round 5 P1 #17 - missed-punch flow).
 *
 * An employee whose fingerprint punch was missed requests a
 * correction (date + claimed In and/or Out time + reason).
 * TWO-STEP approval (Regularisation Flow, 2026-12-04 - same flow
 * Haroon chose for leaves): the department head approves FIRST
 * and forwards the request to HR (step 1, no punches created);
 * HR/Admin give the FINAL approval (step 2), which CREATES the
 * missing punch(es). Admin/HR may also final-approve a fresh
 * pending request directly (a department without a head must not
 * stall). Punches stay append-only, history is never edited or
 * deleted. Nobody decides their own request at either step
 * (self-decision block, same rule as leaves), and the head
 * approver can never give the final approval too. Every step is
 * audit-logged. Gate: 'manage-punch-corrections'.
 */
class PunchCorrectionRequestController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        // HR Fix (Team A): a decider (admin or HR) sees every request
        // so corrections can be found and decided; anyone else sees
        // only their own requests. (Routes + nav link already exist.)
        $canDecide = Gate::allows('manage-punch-corrections');
        // Role Testing Round 8 (F-EMP-2): an UNLINKED login owns
        // nothing by its users.employee_id (NULL) - but the request
        // may still be theirs: actorEmployee() also resolves the
        // employee record by the login's email (same fallback as
        // LeaveController::actorEmployeeId(), Master Report 7
        // Technical P1-1), so an unlinked owner files and lists
        // their own corrections instead of an empty list.
        $myEmployee = $this->actorEmployee();
        // Round 3 (Team 1 P2): ?status= was used unvalidated - an unknown
        // value silently filtered everything out. Only the real statuses
        // filter; anything else is ignored (no filter).
        // Regularisation Flow (2026-12-04, two-step): 'forwarded' is a
        // fourth filter - pending requests the department head already
        // approved and sent to HR (status stays 'pending', head
        // decision in head_decided_*). 'pending' here means still
        // awaiting the head; use 'forwarded' for the HR queue.
        $status = $request->input('status');
        if ($status !== null && ! in_array($status, ['pending', 'forwarded', 'approved', 'rejected'], true)) {
            $status = null;
        }
        // Department Manager (2026-12-03): sees/decides ONLY their
        // own department's correction requests.
        // Acting Head (Haroon, 2026-12-06, Phase 3): same scope,
        // for every department they head (own + delegated).
        $headDepartmentIds = $user->headDepartmentIds();
        $isHeadScoped = $user->isDepartmentManager() || $user->hasActiveDelegation();
        // The view labels the button "Approve & Forward to HR" for a
        // head deciding step 1 (a real Head, or an acting head through
        // a delegation) - admin / HR decide finally, so they see plain
        // "Approve". (Phase 3 fix: the refactor renamed this scope to
        // $isHeadScoped but the view variable was left pointing at the
        // old, now-undefined $isDeptManager - a 500 on every load.)
        $isDeptManager = $isHeadScoped && ! $user->isAdmin() && ! $user->isHr();

        $requests = PunchCorrectionRequest::with(['employee', 'decidedBy', 'headDecidedBy'])
            ->when(! $canDecide, function ($query) use ($myEmployee) {
                $query->where('employee_id', $myEmployee?->id ?? 0);
            })
            ->when($isHeadScoped && $headDepartmentIds !== [], function ($query) use ($headDepartmentIds) {
                $query->whereHas('employee', fn ($q) => $q->whereIn('department_id', $headDepartmentIds));
            })
            ->when($isHeadScoped && $headDepartmentIds === [], fn ($query) => $query->whereRaw('1 = 0'))
            ->when($status === 'pending', fn ($query) => $query->where('status', 'pending')->whereNull('head_decided_at'))
            ->when($status === 'forwarded', fn ($query) => $query->where('status', 'pending')->whereNotNull('head_decided_at'))
            ->when($status === 'approved' || $status === 'rejected', function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderByDesc('date')
            ->paginate(20)
            ->withQueryString();

        return view('punch-corrections.index', [
            'requests' => $requests,
            'status' => $status,
            'canDecide' => $canDecide,
            'noLinkedEmployee' => ! $canDecide && ! $myEmployee,
            // Role Testing Round 8 (F-ADM-1 / F-HR-1 / F-DM-2): the
            // view's own-request check must use the same resolved id
            // as the controller, or an unlinked decider still sees
            // Approve/Reject buttons on their own request.
            'actorEmployeeId' => $this->actorEmployeeId(),
            // Decide panel (Haroon, 2026-12-07): ?decide=<id> wali row
            // ka panel khula aata hai, baaki band rehte hain. Sirf
            // decidable row ka panel banta hai, is liye ghalat id
            // kuch nahi kholta.
            'decideId' => (int) ($request->input('decide') ?? 0),
            // Regularisation Flow (2026-12-04): the view labels the
            // head's button "Approve & Forward to HR" and hides the
            // buttons on already-forwarded rows for a head.
            'isDeptManager' => $isDeptManager,
        ]);
    }

    public function create()
    {
        $user = auth()->user();
        // HR Fix (Team A): a decider may file a correction for any
        // employee (same as admin); anyone else files only for self.
        $canDecide = Gate::allows('manage-punch-corrections');

        return view('punch-corrections.create', [
            'canDecide' => $canDecide,
            'myEmployee' => $user->employee,
            // Department manager files corrections only for their own
            // department's employees.
            'employees' => $canDecide
                ? ($user->isDepartmentManager()
                    ? Employee::where('department_id', $user->managedDepartmentId() ?? 0)->orderBy('name')->get()
                    : Employee::orderBy('name')->get())
                : collect(),
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $canDecide = Gate::allows('manage-punch-corrections');

        // Unlinked-user friendly error BEFORE validate(), same as
        // LeaveController::store() (Round 5) - validate() would fail
        // first on the empty employee_id.
        // Role Testing Round 8 (F-EMP-2): ownership resolves via
        // actorEmployeeId() - linked id, else the employee record
        // whose email matches the login's email - so an unlinked
        // employee can file their own correction.
        $actorEmployeeId = $this->actorEmployeeId();
        if (! $canDecide && $actorEmployeeId <= 0) {
            return back()->withInput()->withErrors([
                'employee_id' => 'Your account is not linked to any employee yet - ask an admin to link it first.',
            ]);
        }

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'date' => 'required|date|before_or_equal:today',
            'claimed_in' => 'nullable|date_format:H:i',
            'claimed_out' => 'nullable|date_format:H:i',
            // Master Report 8 P1-7: which punch this corrects -
            // 'in', 'out' or 'both'. Omitted = derived from the
            // claimed times below (both times => 'both').
            'punch_type' => 'nullable|in:in,out,both',
            'reason' => 'required|string|max:1000',
        ]);

        if (! $canDecide) {
            // Role Testing Round 8 (F-EMP-2): resolved id (linked or
            // email-matched), never the raw linked id alone.
            $data['employee_id'] = $actorEmployeeId;
        }

        // Department Manager (2026-12-03): may file a correction only
        // for an employee of their own department.
        if ($user->isDepartmentManager()) {
            $target = Employee::find($data['employee_id']);
            if (! $target || (int) $target->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only file corrections for your own department.');
            }
        }

        // Round 3 (Team 1 P2): no correction for a deactivated employee.
        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive - a correction cannot be requested for them.',
            ]);
        }

        // Team 4 (2026-12-15): joining date se pehle ki correction
        // file hi nahi honi chahiye - us din employee university
        // mein tha hi nahi, punch banna ghalat record hai. Approve
        // par bhi yahi check hai (purani pending rows ke liye).
        if ($targetEmployee->joining_date
            && Carbon::parse($data['date'])->lt(Carbon::parse($targetEmployee->joining_date)->startOfDay())) {
            return back()->withInput()->withErrors([
                'date' => 'This date is before the employee joining date - a correction cannot be requested for it.',
            ]);
        }

        if (empty($data['claimed_in']) && empty($data['claimed_out'])) {
            return back()->withInput()->withErrors([
                'claimed_in' => 'At least one claimed time is required - In time, Out time, or both.',
            ]);
        }

        // Master Report 8 P1-7: derive punch_type from the claimed
        // times when the form did not send one - both times => 'both',
        // only In => 'in', only Out => 'out'. A punch_type that
        // contradicts the claimed times (e.g. 'in' with only a
        // claimed Out) is refused: the type must describe what is
        // actually claimed. Existing rows default to 'both' at the
        // database level (migration 2026_12_04_000010).
        $derivedType = ! empty($data['claimed_in']) && ! empty($data['claimed_out'])
            ? 'both'
            : (! empty($data['claimed_in']) ? 'in' : 'out');
        if (! empty($data['punch_type']) && $data['punch_type'] !== $derivedType) {
            return back()->withInput()->withErrors([
                'punch_type' => 'The punch type does not match the claimed times - with only an In time claimed the type must be "in", with only an Out time "out", with both times "both".',
            ]);
        }
        // 'both' is only honest when both times are claimed; a
        // single-time claim is always its own type, whatever the
        // form sent.
        $data['punch_type'] = $derivedType;

        if (! empty($data['claimed_in']) && ! empty($data['claimed_out'])
            && $data['claimed_out'] <= $data['claimed_in']) {
            // Fix (Review P1-05): a night-shift Out is the NEXT morning, so
            // Out <= In is normal for night shifts (e.g. In 22:00, Out
            // 06:00) - the old rule rejected every night-shift correction.
            // Only day-shift employees are held to Out > In on the same date.
            $target = Employee::find($data['employee_id']);
            $isNightShift = (bool) ($target?->shift?->is_night_shift ?? false);
            // Team 4 (2026-12-15): night shift par In == Out ka
            // matlab saaf nahi - 0 ghante ya 24 ghante? Dono ghalat
            // hain, is liye barabar waqt hamesha mana hai.
            if ($data['claimed_out'] === $data['claimed_in']) {
                return back()->withInput()->withErrors([
                    'claimed_out' => 'Out time cannot be the same as In time.',
                ]);
            }
            if (! $isNightShift) {
                return back()->withInput()->withErrors([
                    'claimed_out' => 'Out time must be after In time.',
                ]);
            }
        }

        // Item 12 (SAFE RULE, documented): re-filing is blocked when
        // a PENDING request exists for the same employee + date (as
        // before) AND when an APPROVED correction already covers that
        // date - a second approved correction could otherwise add a
        // second in/out pair for the same day. Re-filing IS allowed
        // only when the previous decided request was REJECTED (the
        // employee may correct and re-file). The partial unique index
        // used to stay pending-only by design (migration 210000) and
        // the approved block was app-level only - live testing on
        // 2026-12-04 proved the app check can miss, so migration
        // 2026_12_04_000002 extends the index to pending + approved:
        // the DB is now the backstop for both branches, and approve()
        // already skips creating a punch whose time + type exists.
        // Round 7 (Panel Round 7, F-2): the check + create below were
        // check-then-act with no lock and no DB backstop for the
        // APPROVED branch - two simultaneous filings after an
        // APPROVED correction both passed the check and both created
        // a pending request. The check now runs INSIDE a transaction
        // behind a lock on the employee row (same pattern
        // LeaveController::store() uses), so the second filing waits
        // and then sees the first one and is refused. The rule is
        // unchanged: re-file allowed only after a REJECTION, blocked
        // after an APPROVAL (and while one is PENDING). A refused
        // re-file throws ValidationException, which Laravel turns
        // into the same back-with-errors redirect as before.
        try {
            $correction = DB::transaction(function () use ($data) {
                Employee::where('id', $data['employee_id'])->lockForUpdate()->first();

                // Live-test fix #2 (2026-12-04, LeaveBusinessLogicTest #6):
                // the old where('date', $data['date']) compared the raw
                // request string against the stored value - and the
                // stored value was DATETIME-shaped ('2026-12-03
                // 00:00:00'): the old 'date' cast bound a Carbon as
                // 'Y-m-d H:i:s' and SQLite's DATE column is just TEXT,
                // so an APPROVED correction slipped past this check
                // (the re-file was created instead of refused) and the
                // test's count query found 0 rows. The model now
                // stores a plain 'Y-m-d' string (date mutator), so a
                // plain where() with a Y-m-d string IS exact again -
                // and stays index-friendly (whereDate() would compile
                // to date("date") = ? and skip the index). Compare as
                // a real date (parsed to Y-m-d) and as an int employee
                // id, so the check holds whatever shape the values
                // arrive in. The DB backstop (partial unique index,
                // migration 2026_12_04_000002) still covers approved
                // rows - if this check ever misses again, the insert
                // itself fails with a 23xxx code and the catch below
                // turns it into the same
                // 'date' error instead of a 500.
                // Master Report 10: dedup is per punch_type - an
                // In-only and an Out-only correction for the same day
                // are different corrections and may both live - BUT a
                // 'both' correction covers BOTH punches of the day, so
                // it overlaps every type: an APPROVED (or pending)
                // 'both' blocks a single-type re-file for that date,
                // and a new 'both' is blocked by any live single-type
                // row. The old code filtered punch_type = new type,
                // so a 'both' row never matched an 'in'/'out' re-file
                // and the duplicate slipped through (the DB partial
                // unique is per punch_type too, so nothing caught it).
                $existing = PunchCorrectionRequest::live()
                    ->where('employee_id', (int) $data['employee_id'])
                    ->where('date', Carbon::parse($data['date'])->toDateString())
                    ->orderByDesc('id')
                    ->get()
                    ->first(fn ($row) => $row->punch_type === 'both'
                        || $data['punch_type'] === 'both'
                        || $row->punch_type === $data['punch_type']);
                if ($existing) {
                    throw ValidationException::withMessages([
                        'date' => $existing->status === 'approved'
                            ? "This employee already has an APPROVED correction for this date ({$existing->punch_type}) - it covers the {$data['punch_type']} punch, so a second correction for the same day and punch is not allowed."
                            : "This employee already has a pending correction request for this date ({$existing->punch_type}) - it covers the {$data['punch_type']} punch.",
                    ]);
                }

                // 'status' is NOT mass-assignable (PunchCorrectionRequest::
                // $fillable, Round 3) - create() silently drops it, so
                // set it explicitly after create() instead of trusting
                // the column default (Master Report 7, Team 2 P0-1 /
                // Technical P2-11: the same silent drop is what made
                // approve()/reject() never persist a decision).
                $correction = PunchCorrectionRequest::create($data);
                $correction->status = 'pending';
                $correction->save();

                return $correction;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // Round 3 (Team 2 P2): the partial unique index (migration
            // 210000) is the backstop for the pending race; a violation
            // here is caught and shown as the same friendly duplicate
            // error instead of a 500.
            // Round 5 fix (Team 1 F-7): the old message always said
            // "pending" - since migration 2026_12_04_000002 the index
            // also covers APPROVED rows, so a violation can come from
            // either branch. Name both, like the app-level check above.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'date' => 'This employee already has a pending or approved correction request for this date and punch type.',
                ]);
            }
            throw $e;
        }

        AuditLog::record('punch-correction.created', $correction, null, $correction->toArray());

        return redirect()->route('punch-corrections.index')
            ->with('success', 'Correction request submitted - an admin or HR will review it.');
    }

    /**
     * Approve - TWO-STEP (Regularisation Flow, 2026-12-04).
     *
     * A department manager's approval is STEP 1 only: it forwards
     * the request to HR and creates NOTHING. Admin/HR give the
     * FINAL approval (step 2), which creates the claimed punches.
     * Admin/HR may also final-approve a fresh pending request
     * directly (a department without a head must not stall).
     * Self-decision and department scope are checked here, once,
     * for BOTH steps - the step methods only do their own work.
     */
    public function approve(Request $request, PunchCorrectionRequest $punchCorrection)
    {
        // HR Fix (Team A): HR decides corrections too - was
        // manage-employees (admin-only), so HR could never approve.
        Gate::authorize('manage-punch-corrections');
        $this->blockSelfDecision($punchCorrection);
        // Department scope: another department's request is a 403.
        $this->authorizeDepartmentScope($punchCorrection);

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        // A department manager's effective role is exactly
        // 'department_manager' (User::effectiveRole), so an admin
        // or HR login can never be routed into the head step.
        // Acting Head (Haroon, 2026-12-06, Phase 3): a delegated
        // Head takes the head step too, for their department -
        // but only when they are NOT deciding as admin/HR (an
        // admin or HR login always takes the final step, even if
        // they also hold a delegation for the department).
        $actor = auth()->user();
        if (! $actor->isAdmin() && ! $actor->isHr()
            && $actor->isHeadForDepartment((int) ($punchCorrection->employee?->department_id ?? 0))
        ) {
            return $this->headApprove($punchCorrection, $data['decision_note'] ?? null);
        }

        return $this->finalApprove($punchCorrection, $data);
    }

    /**
     * STEP 1 - department head approval (Regularisation Flow).
     *
     * Records the head decision in head_decided_* and forwards the
     * request to HR. Status stays 'pending' ON PURPOSE: the row is
     * still a live request (the duplicate rule + partial unique
     * index keep covering it), the status enum needs no fourth
     * value (SQLite/PG-safe, no enum alter), and NO punch is
     * created until HR/Admin give the final approval. A second
     * head approval is refused - the request is already with HR.
     */
    protected function headApprove(PunchCorrectionRequest $punchCorrection, ?string $note)
    {
        $employee = $punchCorrection->employee;
        if (! $employee || ! $employee->is_active) {
            return back()->withErrors(['correction' => 'This employee is inactive - the correction cannot be approved.']);
        }
        if (Carbon::parse($punchCorrection->date)->isFuture()) {
            return back()->withErrors(['correction' => 'This correction is dated in the future - it cannot be approved.']);
        }

        return DB::transaction(function () use ($punchCorrection, $note) {
            $locked = PunchCorrectionRequest::where('id', $punchCorrection->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['correction' => 'Only a pending request can be approved.']);
            }
            if ($locked->head_decided_at !== null) {
                throw ValidationException::withMessages(['correction' => 'This request was already approved by the department head and forwarded to HR - final approval is with HR/Admin now.']);
            }
            if (Carbon::parse($locked->date)->isFuture()) {
                throw ValidationException::withMessages(['correction' => 'This correction is dated in the future - it cannot be approved.']);
            }
            // Master Report 8 P1-28: re-check the employee's active
            // state on the LOCKED row - a deactivation racing the
            // head step must refuse it, not only the pre-transaction
            // check above.
            $lockedEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
            if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                throw ValidationException::withMessages(['correction' => 'This employee is inactive - the correction cannot be approved.']);
            }

            $old = $locked->toArray();
            // head_* are NOT mass-assignable (same rule as
            // status/decided_*) - explicit assignment only, never
            // update() (Master Report 7, Team 2 P0-1).
            $locked->head_decided_by = auth()->id();
            $locked->head_decided_at = now();
            $locked->head_decision_note = $note;
            $locked->save();

            AuditLog::record('punch-correction.head_approved', $punchCorrection, $old, $locked->fresh()->toArray());
            $this->notifyCorrectionOwner($punchCorrection, 'head_approved');

            return redirect()->route('punch-corrections.index')
                ->with('success', 'Approved - forwarded to HR for final approval. No punch was created yet.');
        });
    }

    /**
     * STEP 2 - FINAL approval by Admin/HR (Regularisation Flow).
     * Creates the claimed punch(es) that do not exist yet. This is
     * the old approve() body, unchanged except for the head-approver
     * check: the person who approved as head can never also give
     * the final approval - one person must not carry a request
     * through both steps.
     */
    /**
     * Team 2 (2026-12-12): final approval se pehle claimed punch
     * waqt ki jaanch. Do cheezein rokti hai, request pending rehti
     * hai taake waqt guzarne / In punch aane par dobara approve ho:
     * - Aaj ka FUTURE claimed time (date aaj hai lekin time abhi
     *   aaya nahi) - manual punch wala rule yahan bhi, future punch
     *   kabhi record nahi hota. Night shift ka Out agle din subah
     *   ka hota hai, woh bhi isi hisaab se check hota hai.
     * - Sirf Out claimed ho aur us se pehle koi In punch hi na ho
     *   (aakhri punch Out ho ya koi punch na ho) - akela Out
     *   DayHours mein ginna hi nahi jata aur din Present dikhta hai.
     *   Dono claimed hon to In pehle banta hai, ye check nahi lagta.
     * Null matlab theek hai, warna error message.
     */
    /**
     * Team 4 (2026-12-15): claimed In/Out ke asal waqt (Carbon).
     * Dono claimed hon to purana hisaab: night shift ka Out jo In
     * se pehle ya barabar ho woh agle din subah ka hai.
     * Sirf Out claimed ho aur night shift ho aur Out subah ka
     * waqt ho (12 baje se pehle) to date shift-day bhi ho sakti
     * hai (Out agle din) aur calendar date bhi (Out usi subah) -
     * pehle woh umeedwar chuno jis se pehle ka aakhri punch In
     * ho aur waqt future na ho; dono theek hon to pehla (usi
     * date wala) jeetta hai. Koi theek na ho to usi date wala
     * wapas karo, guard saaf error dega. Yeh is liye NAHI hai ke
     * har subah wala Out hamesha agle din ka maan liya jaye -
     * calendar date se file ki gayi correction bhi chalni chahiye.
     */
    protected function claimedTimes(PunchCorrectionRequest $correction, Employee $employee): array
    {
        $isNightShift = (bool) ($employee->shift?->is_night_shift ?? false);
        $fmt = fn ($time) => $time instanceof \DateTimeInterface ? $time->format('H:i') : (string) $time;
        $date = Carbon::parse($correction->date)->toDateString();
        $times = [];
        if (! empty($correction->claimed_in)) {
            $times['in'] = Carbon::parse($date.' '.$fmt($correction->claimed_in));
        }
        if (! empty($correction->claimed_out)) {
            $outTime = $fmt($correction->claimed_out);
            $out = Carbon::parse($date.' '.$outTime);
            if ($isNightShift && isset($times['in']) && $correction->claimed_out <= $correction->claimed_in) {
                $out = $out->copy()->addDay();
            } elseif ($isNightShift && ! isset($times['in']) && $out->hour < 12) {
                foreach ([$out, $out->copy()->addDay()] as $candidate) {
                    if ($candidate->isFuture()) {
                        continue;
                    }
                    $latestBefore = AttendancePunch::where('employee_id', $employee->employee_id)
                        ->where('punch_time', '<', $candidate->format('Y-m-d H:i:s'))
                        ->orderByDesc('punch_time')
                        ->first();
                    if ($latestBefore && $latestBefore->punch_type === 'in') {
                        $out = $candidate;
                        break;
                    }
                }
            }
            $times['out'] = $out;
        }

        return $times;
    }

    protected function claimedPunchGuard(PunchCorrectionRequest $correction, Employee $employee): ?string
    {
        // Team 4 (2026-12-15): barabar In/Out (night par 24 ghante
        // ban jata tha) aur joining se pehle ka claimed waqt -
        // dono approve par bhi roko, purani pending rows ke liye.
        if (! empty($correction->claimed_in) && ! empty($correction->claimed_out)) {
            $fmt = fn ($time) => $time instanceof \DateTimeInterface ? $time->format('H:i') : (string) $time;
            if ($fmt($correction->claimed_in) === $fmt($correction->claimed_out)) {
                return 'The claimed Out time is the same as the claimed In time - ask for a corrected request.';
            }
        }
        $times = $this->claimedTimes($correction, $employee);
        if ($employee->joining_date) {
            $joining = Carbon::parse($employee->joining_date)->startOfDay();
            foreach ($times as $at) {
                if ($at->copy()->startOfDay()->lt($joining)) {
                    return 'The claimed time ('.$at->format('d M Y').') is before the employee joining date - a punch cannot be recorded for it.';
                }
            }
        }
        foreach ($times as $type => $at) {
            if ($at->isFuture()) {
                return 'The claimed '.($type === 'in' ? 'In' : 'Out').' time ('.$at->format('d M Y, h:i A').') is in the future - a punch cannot be recorded ahead of time. Approve it after that time, or ask for a corrected request.';
            }
        }
        if (isset($times['out']) && ! isset($times['in'])) {
            $latestBefore = AttendancePunch::where('employee_id', $employee->employee_id)
                ->where('punch_time', '<', $times['out']->format('Y-m-d H:i:s'))
                ->orderByDesc('punch_time')
                ->first();
            if (! $latestBefore || $latestBefore->punch_type !== 'in') {
                return 'Only an Out time is claimed, but no In punch exists before it - record the In punch first, or claim both times.';
            }
        }

        return null;
    }

    protected function finalApprove(PunchCorrectionRequest $punchCorrection, array $data)
    {
        // $data (decision_note) was already validated in approve()
        // before dispatching here.
        $employee = $punchCorrection->employee;
        // Round 3 (Team 4 P2): never approve a correction for a
        // deactivated employee, and never approve a correction dated in
        // the future (store() validates the date at filing time, but a
        // request must still be refused if the record changed since).
        if (! $employee || ! $employee->is_active) {
            return back()->withErrors(['correction' => 'This employee is inactive - the correction cannot be approved.']);
        }
        if (Carbon::parse($punchCorrection->date)->isFuture()) {
            return back()->withErrors(['correction' => 'This correction is dated in the future - it cannot be approved.']);
        }
        // Fix (Technical P1-7): punch creation + request decision were not
        // transactional - a failure halfway left punches created but the
        // request still pending (or vice versa). Both now land together.
        // Fix (Review P1-05): on a night shift an Out at/before the In time
        // belongs to the NEXT morning, so the Out punch is dated +1 day.
        $isNightShift = (bool) ($employee->shift?->is_night_shift ?? false);
        $nightOutNextDay = $isNightShift
            && ! empty($punchCorrection->claimed_in) && ! empty($punchCorrection->claimed_out)
            && $punchCorrection->claimed_out <= $punchCorrection->claimed_in;
        // Team 2 (2026-12-12): future claimed time / akela Out -
        // claimedPunchGuard() dekho. Request pending rehti hai.
        if (($guardError = $this->claimedPunchGuard($punchCorrection, $employee)) !== null) {
            return back()->withErrors(['correction' => $guardError]);
        }

        // Round 5 fix (Technical P1-4): the punch create below is
        // check-then-act with no 23xxx catch - two approvers approving two
        // different corrections claiming the same employee/time/type, or a
        // manual punch landing between the exists() check and the insert,
        // hit the punches_dedup_unique index as a raw 500 (the whole
        // transaction rolled back, safe, but the user saw a 500 and the
        // correction stayed pending with no explanation). Same catch as
        // AttendancePunchController::store() now wraps the transaction.
        try {
            return DB::transaction(function () use ($punchCorrection, $employee, $nightOutNextDay, $data) {
        // Panel Round 6 F-1: the pending check must run INSIDE the
        // transaction behind a row lock - two approvers at the same
        // second could otherwise both pass the pre-check and decide
        // (and notify) twice. Same pattern as LeaveController::approve().
        $locked = PunchCorrectionRequest::where('id', $punchCorrection->id)->lockForUpdate()->firstOrFail();
        if ($locked->status !== 'pending') {
            throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'Only a pending request can be approved.']);
        }
        // Two-step (Regularisation Flow, 2026-12-04): the head
        // approver can never give the final approval too - one
        // person must not carry a request through both steps.
        // (Unreachable via roles today - a department manager's
        // effective role is never admin/HR - but the rule is
        // enforced here anyway, so a future role change cannot
        // silently collapse the two steps into one.)
        if ($locked->head_decided_by !== null && (int) $locked->head_decided_by === (int) auth()->id()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'You already approved this request as department head - final approval must come from another HR approver or admin.']);
        }
        // Round 5 fix (Team 1 P2 F-5, same gap as LeaveController::
        // approve()): the is_active / future-date checks above run
        // pre-transaction on the unlocked model - a deactivation racing
        // the decision still created punches. Re-check both under the
        // employee-row lock, inside the transaction. Master Report 7
        // (Technical P1-7): the future-date re-check must read the
        // LOCKED row's date ($locked->date), not the stale route-bound
        // model's date - a concurrent edit between binding and lock
        // is not otherwise excluded.
        $lockedEmployee = Employee::where('id', $punchCorrection->employee_id)->lockForUpdate()->first();
        if (! $lockedEmployee || ! $lockedEmployee->is_active) {
            throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'This employee is inactive - the correction cannot be approved.']);
        }
        if (Carbon::parse($locked->date)->isFuture()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'This correction is dated in the future - it cannot be approved.']);
        }
        // Team 2 (2026-12-12): wahi guard LOCKED row par dobara -
        // pre-check ke baad claimed time future ho jana mumkin nahi,
        // lekin In punch ki halat badal sakti hai.
        if (($guardError = $this->claimedPunchGuard($locked, $lockedEmployee)) !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['correction' => $guardError]);
        }
        $created = [];
        $skipped = [];
        // Team 4 (2026-12-15): punch ke waqt claimedTimes() se -
        // guard aur creation ek hi hisaab istemal karein, warna
        // night out-only correction guard pass kar ke bhi ghalat
        // date par punch bana sakti hai.
        foreach ($this->claimedTimes($locked, $lockedEmployee) as $type => $at) {
            $punchDate = $at->toDateString();
            $punchTime = $at->format('Y-m-d H:i:s');
            // Cleanup audit (2026-12-05): same-type duplicate guard.
            // The exact-time check below only skipped an IDENTICAL
            // punch_time, so approving a correction created a SECOND
            // 'in' (or 'out') punch on a day that already had one
            // (biometric In 09:05 + claimed In 09:00) and DayHours
            // paired the wrong spans. One day holds at most one punch
            // per type: if a punch of this type already exists on the
            // punch's date, skip it, leave an audit note, and do NOT
            // corrupt the day's hours. The request is still approved
            // (the other claimed punch, if any, is created normally);
            // the approver sees the skip in the success message.
            if (AttendancePunch::where('employee_id', $employee->employee_id)
                ->whereDate('punch_time', $punchDate)
                ->where('punch_type', $type)
                ->exists()) {
                $skipped[] = $type.' '.$punchTime.' (a '.$type.' punch already exists on '.$punchDate.')';
                AuditLog::record('punch-correction.duplicate-skipped', $punchCorrection, null, [
                    'correction_id' => $punchCorrection->id,
                    'employee_id' => $employee->employee_id,
                    'punch_type' => $type,
                    'claimed_punch_time' => $punchTime,
                    'reason' => 'A '.$type.' punch already exists on '.$punchDate.' - duplicate not created.',
                ]);
                continue;
            }
            // Never create a duplicate punch for the same time + type.
            if (AttendancePunch::where('employee_id', $employee->employee_id)
                ->where('punch_time', $punchTime)
                ->where('punch_type', $type)
                ->exists()) {
                continue;
            }
            $punch = AttendancePunch::create([
                'employee_id' => $employee->employee_id,
                'punch_time' => $punchTime,
                'punch_type' => $type,
                // Round 3 (Team 2 P2): the source enum now has a real
                // 'correction' value (migration 210100) - a correction
                // punch is saved as 'correction', never as 'mobile' and
                // never mistaken for a biometric punch.
                'source' => 'correction',
                'device_serial' => null,
                'note' => 'Punch correction #' . $punchCorrection->id . ' approved by ' . auth()->user()->name,
            ]);
            // Master Report 8 P1/P2 + Master Report 10: a
            // correction-created punch has no device verification at
            // all - mark it 'not_applicable' explicitly, never NULL
            // (NULL reads as "unknown" and the verification label
            // falls through to '-'). verification_* are NOT
            // mass-assignable, so this is explicit assignment after
            // create(), never inside the create() array.
            $punch->verification_factors = null;
            $punch->verification_status = 'not_applicable';
            $punch->save();
            AuditLog::record('punch.created', $punch, null, $punch->toArray());
            $created[] = $type . ' ' . $punchTime;
        }

        $old = $locked->toArray();
        // P0 FIX (Master Report 7, Team 2 P0-1 / Technical P0-1):
        // 'status' / decided_* are NOT mass-assignable
        // (PunchCorrectionRequest::$fillable, Round 3) - the old
        // $punchCorrection->update([...]) silently dropped every
        // decision field (Eloquent fill() discards non-fillable keys
        // with no error), so the row stayed 'pending' forever while
        // the UI flashed "approved" and the punches were created.
        // Explicit assignment on the LOCKED row, exactly like
        // LeaveController::approve() does - never update() here.
        $locked->status = 'approved';
        $locked->decided_by = auth()->id();
        $locked->decided_at = now();
        $locked->decision_note = $data['decision_note'] ?? null;
        $locked->save();

        AuditLog::record('punch-correction.approved', $punchCorrection, $old, $punchCorrection->fresh()->toArray());
        // Round 3 (Role I-4): the request owner is notified of the
        // decision (same pattern as leave decisions) - approvals used
        // to arrive with no notification at all.
        $this->notifyCorrectionOwner($punchCorrection, 'approved');

        $successMessage = 'Correction request approved.'
            . ($created ? ' Created punch(es): ' . implode(', ', $created) . '.' : ' (Claimed punches already existed - nothing new created.)')
            . ($skipped ? ' Skipped duplicate(s): ' . implode('; ', $skipped) . '.' : '');

        return redirect()->route('punch-corrections.index')
            ->with('success', $successMessage);
        });
        } catch (\Illuminate\Database\QueryException $e) {
            // Round 5 fix (Technical P1-4): a concurrent approval / manual
            // punch can still trip punches_dedup_unique after the exists()
            // check above passed - show the friendly "already exists"
            // error instead of a raw 500. Any other DB error still throws.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withErrors(['correction' => 'A punch for this employee at the claimed time was just created by another approval or a manual punch - please reload the list and check. The correction is still pending.']);
            }
            throw $e;
        }
    }

    /** Reject: decision note is mandatory, so the employee knows why. */
    public function reject(Request $request, PunchCorrectionRequest $punchCorrection)
    {
        // HR Fix (Team A): HR decides corrections too (see approve()).
        Gate::authorize('manage-punch-corrections');
        $this->blockSelfDecision($punchCorrection);
        // Department scope: another department's request is a 403.
        $this->authorizeDepartmentScope($punchCorrection);

        $data = $request->validate([
            'decision_note' => 'required|string|max:1000',
        ]);

        // Master Report 8 P2: a Department Head cannot reject a
        // request they already head-approved (and forwarded to HR) -
        // their decision was already made at step 1. Only HR/admin
        // may reject a forwarded request now (same rule as
        // LeaveController::reject() for head_approved leaves).
        // Acting Head (Haroon, 2026-12-06, Phase 3): the same
        // block covers a delegated Head - and the person who took
        // the head step (head_decided_by) can never reject it
        // either, even when they also hold an HR/admin login.
        $actor = auth()->user();
        $didHeadStep = (int) ($punchCorrection->head_decided_by ?? 0) === (int) $actor->id;
        $isHeadOnly = ! $actor->isAdmin() && ! $actor->isHr()
            && $actor->isHeadForDepartment((int) ($punchCorrection->employee?->department_id ?? 0));
        if ($punchCorrection->head_decided_at !== null && ($isHeadOnly || $didHeadStep)) {
            return back()->withErrors(['correction' => 'This request was already approved by the department head and forwarded to HR - only HR can reject it now (final decision).']);
        }

        // Panel Round 6 F-1 (same race as approve()): the pending
        // check AND the decision must run in ONE transaction behind a
        // row lock, so two deciders cannot both decide the same request.
        return DB::transaction(function () use ($punchCorrection, $data) {
            $locked = PunchCorrectionRequest::where('id', $punchCorrection->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'Only a pending request can be rejected.']);
            }
            // Master Report 8 P2: head_decided_at guard, re-checked
            // on the LOCKED row - the head approver themself can
            // never reject their own forwarded request, even if
            // their role changed since the head step.
            if ($locked->head_decided_by !== null && (int) $locked->head_decided_by === (int) auth()->id()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['correction' => 'You already approved this request as department head - final rejection must come from another HR approver or admin.']);
            }

            $old = $punchCorrection->toArray();
            // P0 FIX (Master Report 7, Team 2 P0-1 / Technical P0-1):
            // same silent-drop trap as approve() - 'status' /
            // decided_* are NOT mass-assignable, so update() discarded
            // the rejection and the row stayed 'pending' (and a rejected
            // correction could never be re-filed). Explicit assignment
            // on the LOCKED row, like LeaveController::reject().
            $locked->status = 'rejected';
            $locked->decided_by = auth()->id();
            $locked->decided_at = now();
            $locked->decision_note = $data['decision_note'];
            $locked->save();

            AuditLog::record('punch-correction.rejected', $punchCorrection, $old, $punchCorrection->fresh()->toArray());
            // Round 3 (Role I-4): notify the request owner (see approve()).
            $this->notifyCorrectionOwner($punchCorrection, 'rejected');

            return redirect()->route('punch-corrections.index')
                ->with('success', 'Correction request rejected.');
        });
    }

    /**
     * D21: Withdraw - the owner takes back their own PENDING request
     * (re-file later if needed). Owner-only: an approver can never
     * withdraw someone else's request, and a decided request can
     * never be withdrawn. Same race guard as approve()/reject():
     * pending check + delete run in ONE transaction behind a row
     * lock. The withdrawal is audit-logged BEFORE the delete (the
     * log keeps the record; the request row itself is gone).
     */
    public function destroy(PunchCorrectionRequest $punchCorrection)
    {
        // D21: owner check - the employee on the request, resolved
        // the same way as everywhere else (linked id, else the
        // employee record matching the login's email).
        if ((int) $punchCorrection->employee_id !== $this->actorEmployeeId()) {
            abort(403, 'Only the employee who filed this request can withdraw it.');
        }

        return DB::transaction(function () use ($punchCorrection) {
            $locked = PunchCorrectionRequest::where('id', $punchCorrection->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['correction' => 'Only a pending request can be withdrawn.']);
            }

            $old = $locked->toArray();
            AuditLog::record('punch-correction.withdrawn', $locked, $old, null);
            $locked->delete();

            return redirect()->route('punch-corrections.index')
                ->with('success', 'Correction request withdrawn.');
        });
    }

    /**
     * Department scope for correction decisions (approve / reject):
     * a department manager deciding another department's request
     * gets a 403. Admin and global HR are unscoped.
     */
    protected function authorizeDepartmentScope(PunchCorrectionRequest $punchCorrection): void
    {
        $user = auth()->user();
        // Acting Head (Haroon, 2026-12-06, Phase 3): a Head - real
        // or delegated - decides only their headed departments'.
        if (! $user->isDepartmentManager() && ! $user->hasActiveDelegation()) {
            return;
        }

        if (! $user->isHeadForDepartment((int) ($punchCorrection->employee?->department_id ?? 0))) {
            abort(403, 'You can only decide correction requests of your own department.');
        }
    }

    /**
     * In-app notification for a correction decision (Round 3, Role I-4
     * - the same pattern as LeaveController::notifyLeaveOwner()).
     * Notifies the request owner's login account when one is linked.
     * Best-effort: a notification failure must never roll back the decision.
     */
    protected function notifyCorrectionOwner(PunchCorrectionRequest $punchCorrection, string $action): void
    {
        try {
            $owner = \App\Models\User::where('employee_id', $punchCorrection->employee_id)->first();
            if ($owner) {
                $owner->notify(new PunchCorrectionDecisionNotification($punchCorrection->fresh(), $action));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Punch correction decision notification failed: '.$e->getMessage());
        }
    }

    /**
     * Who is acting, resolved the same way as
     * LeaveController::actorEmployeeId() (Master Report 7,
     * Technical P1-1 - Role Testing Round 8, F-ADM-1 / F-HR-1 /
     * F-DM-2 / F-EMP-2): the linked users.employee_id first (fresh
     * DB read, not the hydrated model), else the employee record
     * whose email matches the login's email. Employees.email is
     * unique, so the match is unambiguous, and the fallback only
     * ever ADDS ownership for the login's own record. A login with
     * neither a link nor a matching record gets 0 and owns nothing
     * (fail closed).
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

    protected function actorEmployee(): ?Employee
    {
        $user = auth()->user();
        $linked = $user?->employee;
        if ($linked) {
            return $linked;
        }

        $actorEmployeeId = $this->actorEmployeeId();

        return $actorEmployeeId > 0 ? Employee::find($actorEmployeeId) : null;
    }

    /**
     * HR Fix (Team A): nobody approves or rejects their OWN correction
     * request - same self-decision rule as LeaveController.
     * Round 6: a self-decision is a 403, exactly like a
     * cross-department decision (authorizeDepartmentScope) - the old
     * redirect-with-error was inconsistent. There is no edit path
     * for a correction (no update route), so employee_id cannot be
     * rewritten after filing; the current-employee check is the
     * complete lock, including a decider who filed a request for
     * themselves. Aborts, returns nothing.
     */
    protected function blockSelfDecision(PunchCorrectionRequest $punchCorrection): void
    {
        // Role Testing Round 8 (F-ADM-1 / F-HR-1 / F-DM-2):
        // ownership via actorEmployeeId() - the resolved id,
        // including the email fallback for an unlinked login. An
        // unlinked decider whose email matches the applicant's
        // employee record is still the applicant, and must not
        // decide their own correction.
        $actorEmployeeId = $this->actorEmployeeId();
        if ($actorEmployeeId > 0 && $actorEmployeeId === (int) $punchCorrection->employee_id) {
            abort(403, 'You cannot approve or reject your own correction request - ask another admin or HR to decide it.');
        }
    }
}
