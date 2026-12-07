<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use App\Notifications\ShiftChangeDecisionNotification;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Shift Change Requests (Haroon, 2026-12-04).
 *
 * An employee asks to move from their current shift to another
 * shift, effective from a date. Two-step approval, matching the
 * leave flow Haroon chose:
 *   pending -> head_approved (Department Head, own department
 *   only) -> approved (HR/Admin, FINAL - only this step changes
 *   the employee's shift).
 * HR/Admin may also approve a 'pending' request directly - they
 * are the final authority, so a request never waits on a Head
 * when HR is already deciding it. A Department Head can never
 * give the final approval. Rejection is final at either step.
 * Nobody decides their own request (self-decision block, same
 * rule as leaves and corrections). Every step is audit-logged.
 *
 * Applying the shift: the final approval applies the change
 * immediately when the effective date is due (today or past);
 * for a future effective date the request stays approved and
 * unapplied, and the daily `shift-changes:apply-due` command
 * applies it on the date (applied_at records when it landed).
 * The approved requests ARE the shift history - from -> to,
 * effective date and both deciders are kept forever, and the
 * employee's shift_id only ever changes inside the final-approval
 * transaction (or the apply-due command), with an audit entry
 * recording old -> new. Nothing is silently overwritten.
 */
class ShiftChangeRequestController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        // A decider (admin, HR or Department Head) sees requests
        // they may decide; anyone else sees only their own requests.
        $canDecide = Gate::allows('manage-shift-changes');
        $myEmployee = $this->actorEmployee();
        // Only the four real statuses filter; anything else is
        // ignored (no filter) - same rule as leaves / corrections.
        $status = $request->input('status');
        if ($status !== null && ! in_array($status, ['pending', 'head_approved', 'approved', 'rejected'], true)) {
            $status = null;
        }
        // Department Manager: sees/decides ONLY their own
        // department's requests.
        // Acting Head (Haroon, 2026-12-06, Phase 3): same scope,
        // for every department they head (own + delegated).
        $headDepartmentIds = $user->headDepartmentIds();
        $isHeadScoped = $user->isDepartmentManager() || $user->hasActiveDelegation();

        $requests = ShiftChangeRequest::with(['employee', 'fromShift', 'toShift', 'decidedBy', 'headDecidedBy'])
            ->when(! $canDecide, function ($query) use ($myEmployee) {
                $query->where('employee_id', $myEmployee?->id ?? 0);
            })
            ->when($isHeadScoped && $headDepartmentIds !== [], function ($query) use ($headDepartmentIds) {
                $query->whereHas('employee', fn ($q) => $q->whereIn('department_id', $headDepartmentIds));
            })
            ->when($isHeadScoped && $headDepartmentIds === [], fn ($query) => $query->whereRaw('1 = 0'))
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('shift-changes.index', [
            'requests' => $requests,
            'status' => $status,
            'canDecide' => $canDecide,
            'noLinkedEmployee' => ! $canDecide && ! $myEmployee,
            // The view's own-request check must use the same resolved
            // id as the controller, or an unlinked decider still sees
            // Approve/Reject buttons on their own request (same fix
            // as corrections, Role Testing Round 8).
            'actorEmployeeId' => $this->actorEmployeeId(),
        ]);
    }

    public function create()
    {
        $user = auth()->user();
        // A decider may file a shift change for any employee (same
        // as admin/HR filing a leave or a correction); anyone else
        // files only for self.
        $canDecide = Gate::allows('manage-shift-changes');

        return view('shift-changes.create', [
            'canDecide' => $canDecide,
            'myEmployee' => $user->employee,
            // Department manager files only for their own
            // department's employees.
            'employees' => $canDecide
                ? ($user->isDepartmentManager()
                    ? Employee::where('department_id', $user->managedDepartmentId() ?? 0)->orderBy('name')->get()
                    : Employee::orderBy('name')->get())
                : collect(),
            'shifts' => Shift::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $canDecide = Gate::allows('manage-shift-changes');

        // Unlinked-user friendly error BEFORE validate(), same as
        // LeaveController::store() / corrections - validate() would
        // fail first on the empty employee_id.
        $actorEmployeeId = $this->actorEmployeeId();
        if (! $canDecide && $actorEmployeeId <= 0) {
            return back()->withInput()->withErrors([
                'employee_id' => 'Your account is not linked to any employee yet - ask an admin to link it first.',
            ]);
        }

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'to_shift_id' => 'required|integer|exists:shifts,id',
            'effective_from' => 'required|date|after_or_equal:today',
            'reason' => 'required|string|max:1000',
        ]);

        if (! $canDecide) {
            $data['employee_id'] = $actorEmployeeId;
        }

        // Department Manager: may file only for an employee of their
        // own department.
        if ($user->isDepartmentManager()) {
            $target = Employee::find($data['employee_id']);
            if (! $target || (int) $target->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only file shift changes for your own department.');
            }
        }

        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive - a shift change cannot be requested for them.',
            ]);
        }

        // The requested shift must differ from the employee's CURRENT
        // shift - a request to move to the shift they are already on
        // is meaningless.
        if ((int) $targetEmployee->shift_id === (int) $data['to_shift_id']) {
            return back()->withInput()->withErrors([
                'to_shift_id' => 'This employee is already on the selected shift - choose a different shift.',
            ]);
        }

        $data['from_shift_id'] = $targetEmployee->shift_id;

        // Duplicate rule: no second LIVE request for the same
        // employee. A shift change is open-ended (no end date), so
        // any two in-flight (pending / head_approved) requests
        // overlap in effect - the second would fight the first over
        // which shift applies. An APPROVED request blocks only the
        // SAME effective date (a later change is legitimate - e.g.
        // December's change, then February's). Re-filing IS allowed
        // after a REJECTION. The check runs INSIDE a transaction
        // behind a lock on the employee row (same pattern as
        // corrections, Round 7 F-2): two simultaneous filings both
        // passing the check and both creating a request is otherwise
        // possible. The partial unique index (migration
        // 2026_12_04_000008) is the DB backstop for the
        // same-effective-date case.
        try {
            $change = DB::transaction(function () use ($data) {
                Employee::where('id', $data['employee_id'])->lockForUpdate()->first();

                $inFlight = ShiftChangeRequest::where('employee_id', (int) $data['employee_id'])
                    ->whereIn('status', ['pending', 'head_approved'])
                    ->orderByDesc('id')
                    ->first();
                if ($inFlight) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'This employee already has a ' . ($inFlight->status === 'head_approved' ? 'head-approved (awaiting HR)' : 'pending') . ' shift change request - wait for it to be decided first.',
                    ]);
                }

                $sameDateApproved = ShiftChangeRequest::where('employee_id', (int) $data['employee_id'])
                    ->where('status', 'approved')
                    ->where('effective_from', Carbon::parse($data['effective_from'])->toDateString())
                    ->first();
                if ($sameDateApproved) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'This employee already has an APPROVED shift change effective on this date - choose a different effective date.',
                    ]);
                }

                // 'status' is NOT mass-assignable - set it explicitly
                // after create() (same silent-drop trap as leaves and
                // corrections).
                $change = ShiftChangeRequest::create($data);
                $change->status = 'pending';
                $change->save();

                return $change;
            });
        } catch (QueryException $e) {
            // The partial unique index is the backstop for the
            // same-effective-date race - show the friendly duplicate
            // error instead of a 500.
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'effective_from' => 'This employee already has a live shift change request for this effective date.',
                ]);
            }
            throw $e;
        }

        AuditLog::record('shift-change.created', $change, null, $change->toArray());

        return redirect()->route('shift-changes.index')
            ->with('success', 'Shift change request submitted - your department head reviews it first, then HR gives the final approval.');
    }

    /**
     * Approve - TWO steps, in one action:
     * - Department Head on a 'pending' request: first step only,
     *   status becomes 'head_approved'. The shift does NOT change.
     * - HR / Admin on a 'pending' request: final approval directly
     *   (they are the final authority - a request never waits on a
     *   Head when HR is already deciding it).
     * - HR / Admin on a 'head_approved' request: final approval.
     * - Department Head on a 'head_approved' request: refused - the
     *   Head's step is done, HR decides next.
     * Only the FINAL approval changes the employee's shift (and
     * only when the effective date is due - otherwise the daily
     * apply-due command applies it on the date).
     */
    public function approve(Request $request, ShiftChangeRequest $shiftChange)
    {
        Gate::authorize('manage-shift-changes');
        $this->blockSelfDecision($shiftChange);
        // Department scope: another department's request is a 403.
        $this->authorizeDepartmentScope($shiftChange);

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        $user = auth()->user();
        // Acting Head (Haroon, 2026-12-06, Phase 3): a delegated
        // Head takes the FIRST step too, for their department -
        // but only when not deciding as admin/HR (admin/HR always
        // take the final step, even with a delegation).
        $isHead = ! $user->isAdmin() && ! $user->isHr()
            && $user->isHeadForDepartment((int) ($shiftChange->employee?->department_id ?? 0));

        // A Department Head may only take the FIRST step, and only
        // from 'pending'. HR/Admin take the final step from either
        // 'pending' or 'head_approved'.
        if ($isHead) {
            if ($shiftChange->status !== 'pending') {
                return back()->withErrors(['shift-change' => 'This request was already approved by the department head - HR gives the final approval now.']);
            }
        } elseif (! in_array($shiftChange->status, ['pending', 'head_approved'], true)) {
            return back()->withErrors(['shift-change' => 'Only a pending or head-approved request can be approved.']);
        }

        // Master Report 8 P2: the head approver can never give the
        // final approval too - one person must not carry a request
        // through both steps (same rule as leaves and corrections).
        // Unreachable via roles today (a department manager's
        // effective role is never admin/HR), but enforced here
        // anyway so a future role change cannot silently collapse
        // the two steps into one. Re-checked on the locked row
        // inside the transaction below.
        if (! $isHead && $shiftChange->head_decided_by !== null
            && (int) $shiftChange->head_decided_by === (int) auth()->id()) {
            return back()->withErrors(['shift-change' => 'You already approved this request as department head - final approval must come from another HR approver or admin.']);
        }

        // Master Report 8 P0: a shift deleted while this request was
        // live leaves to_shift_id NULL - never cast it to 0, never
        // set the employee's shift to 0, never mark it applied.
        // Refuse the final approval; the request stays approved and
        // unapplied (applyShift() also refuses it, with an audit
        // entry) until a human re-files against a live shift.
        if ($shiftChange->to_shift_id === null || (int) $shiftChange->to_shift_id <= 0) {
            return back()->withErrors(['shift-change' => 'The target shift for this request was deleted - the change cannot be applied. Ask the employee to file a new request against a live shift.']);
        }

        $employee = $shiftChange->employee;
        if (! $employee || ! $employee->is_active) {
            return back()->withErrors(['shift-change' => 'This employee is inactive - the shift change cannot be approved.']);
        }

        try {
            return DB::transaction(function () use ($shiftChange, $employee, $data, $isHead) {
                // The status check must run INSIDE the transaction
                // behind a row lock - two approvers at the same second
                // could otherwise both pass the pre-check and decide
                // twice (same race as LeaveController::approve()).
                $locked = ShiftChangeRequest::where('id', $shiftChange->id)->lockForUpdate()->firstOrFail();

                if ($isHead) {
                    if ($locked->status !== 'pending') {
                        throw ValidationException::withMessages(['shift-change' => 'Only a pending request can be head-approved - this request was already decided.']);
                    }

                    // Master Report 8 P1-28: re-check the employee's
                    // active state on the LOCKED row - a deactivation
                    // racing the head step must refuse it, not only
                    // the pre-transaction check above.
                    $lockedHeadEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
                    if (! $lockedHeadEmployee || ! $lockedHeadEmployee->is_active) {
                        throw ValidationException::withMessages(['shift-change' => 'This employee is inactive - the shift change cannot be approved.']);
                    }

                    $old = $locked->toArray();
                    // 'head_decided_*' are NOT mass-assignable -
                    // explicit assignment on the LOCKED row.
                    $locked->status = 'head_approved';
                    $locked->head_decided_by = auth()->id();
                    $locked->head_decided_at = now();
                    $locked->head_decision_note = $data['decision_note'] ?? null;
                    $locked->save();

                    AuditLog::record('shift-change.head-approved', $shiftChange, $old, $locked->fresh()->toArray());
                    $this->notifyOwner($locked->fresh(), 'head-approved');

                    return redirect()->route('shift-changes.index')
                        ->with('success', 'Shift change approved by the department head - sent to HR for the final approval.');
                }

                if (! in_array($locked->status, ['pending', 'head_approved'], true)) {
                    throw ValidationException::withMessages(['shift-change' => 'Only a pending or head-approved request can be approved - this request was already decided.']);
                }

                // Master Report 8 P2: head != final check, re-checked
                // on the LOCKED row (a head approval racing the final
                // approval must not slip through the pre-check above).
                if ($locked->head_decided_by !== null && (int) $locked->head_decided_by === (int) auth()->id()) {
                    throw ValidationException::withMessages(['shift-change' => 'You already approved this request as department head - final approval must come from another HR approver or admin.']);
                }

                // Re-check under the employee lock: a deactivation
                // racing the decision must refuse the approval.
                $lockedEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
                if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                    throw ValidationException::withMessages(['shift-change' => 'This employee is inactive - the shift change cannot be approved.']);
                }
                // Master Report 8 P0: re-check the target shift on the
                // LOCKED row - a shift deleted after the pre-check
                // leaves to_shift_id NULL; never cast it to 0, never
                // set the employee's shift to 0, never mark applied.
                if ($locked->to_shift_id === null || (int) $locked->to_shift_id <= 0) {
                    throw ValidationException::withMessages(['shift-change' => 'The target shift for this request was deleted - the change cannot be applied. Ask the employee to file a new request against a live shift.']);
                }
                // The employee may already be on the requested shift
                // (another approved change landed since filing) - a
                // second application would be a no-op that still
                // rewrites history, so refuse it instead.
                if ((int) $lockedEmployee->shift_id === (int) $locked->to_shift_id) {
                    throw ValidationException::withMessages(['shift-change' => 'This employee is already on the requested shift - the change is no longer needed.']);
                }

                $old = $locked->toArray();
                // 'status' / decided_* are NOT mass-assignable -
                // explicit assignment on the LOCKED row.
                $locked->status = 'approved';
                $locked->decided_by = auth()->id();
                $locked->decided_at = now();
                $locked->decision_note = $data['decision_note'] ?? null;
                $locked->save();

                // Apply the shift now when the effective date is due;
                // a future date waits for the daily apply-due command.
                if (Carbon::parse($locked->effective_from)->isPast() || Carbon::parse($locked->effective_from)->isToday()) {
                    $this->applyShift($locked->fresh(), $lockedEmployee);
                }

                AuditLog::record('shift-change.approved', $shiftChange, $old, $locked->fresh()->toArray());
                $this->notifyOwner($locked->fresh(), 'approved');

                return redirect()->route('shift-changes.index')
                    ->with('success', Carbon::parse($locked->effective_from)->isFuture()
                        ? 'Shift change approved - the new shift applies on ' . Carbon::parse($locked->effective_from)->format('d M Y') . '.'
                        : 'Shift change approved - the employee is now on the new shift.');
            });
        } catch (QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withErrors(['shift-change' => 'This shift change could not be approved - another live request for the same employee and date was just filed. Please reload the list and check.']);
            }
            throw $e;
        }
    }

    /**
     * Reject: a decision note is mandatory, so the employee knows
     * why. A Department Head may reject a 'pending' request only;
     * HR/Admin may reject 'pending' or 'head_approved'. Rejection
     * is final - the employee may file a fresh request afterwards.
     */
    public function reject(Request $request, ShiftChangeRequest $shiftChange)
    {
        Gate::authorize('manage-shift-changes');
        $this->blockSelfDecision($shiftChange);
        // Department scope: another department's request is a 403.
        $this->authorizeDepartmentScope($shiftChange);

        $data = $request->validate([
            'decision_note' => 'required|string|max:1000',
        ]);

        $user = auth()->user();
        if ($user->isDepartmentManager() && $shiftChange->status !== 'pending') {
            return back()->withErrors(['shift-change' => 'A department head can only reject a pending request - this one is already with HR.']);
        }

        return DB::transaction(function () use ($shiftChange, $data) {
            $locked = ShiftChangeRequest::where('id', $shiftChange->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['pending', 'head_approved'], true)) {
                throw ValidationException::withMessages(['shift-change' => 'Only a pending or head-approved request can be rejected.']);
            }
            // Master Report 8 P1-28: re-check the head rules + the
            // employee's active state on the LOCKED row, not only
            // pre-transaction - a head approval (or a deactivation)
            // racing the rejection must refuse it.
            if ($locked->status === 'head_approved' && auth()->user()->isDepartmentManager()) {
                throw ValidationException::withMessages(['shift-change' => 'A department head can only reject a pending request - this one is already with HR.']);
            }
            $lockedEmployee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
            if (! $lockedEmployee || ! $lockedEmployee->is_active) {
                throw ValidationException::withMessages(['shift-change' => 'This employee is inactive - the shift change cannot be rejected.']);
            }

            $old = $locked->toArray();
            // 'status' / decided_* are NOT mass-assignable - explicit
            // assignment on the LOCKED row.
            $locked->status = 'rejected';
            $locked->decided_by = auth()->id();
            $locked->decided_at = now();
            $locked->decision_note = $data['decision_note'];
            $locked->save();

            AuditLog::record('shift-change.rejected', $shiftChange, $old, $locked->fresh()->toArray());
            $this->notifyOwner($locked->fresh(), 'rejected');

            return redirect()->route('shift-changes.index')
                ->with('success', 'Shift change request rejected.');
        });
    }

    /**
     * D21: Withdraw - the owner takes back their own PENDING request
     * (re-file later if needed). Owner-only, pending-only: a
     * head-approved request is already with HR, so it can no longer
     * be withdrawn. Same race guard as approve()/reject(): pending
     * check + delete in ONE transaction behind a row lock, and the
     * withdrawal is audit-logged BEFORE the delete.
     */
    public function destroy(ShiftChangeRequest $shiftChange)
    {
        if ((int) $shiftChange->employee_id !== $this->actorEmployeeId()) {
            abort(403, 'Only the employee who filed this request can withdraw it.');
        }

        return DB::transaction(function () use ($shiftChange) {
            $locked = ShiftChangeRequest::where('id', $shiftChange->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['shift-change' => 'Only a pending request can be withdrawn.']);
            }

            $old = $locked->toArray();
            AuditLog::record('shift-change.withdrawn', $locked, $old, null);
            $locked->delete();

            return redirect()->route('shift-changes.index')
                ->with('success', 'Shift change request withdrawn.');
        });
    }

    /**
     * Apply an approved shift change to the employee. Called from
     * the final approval (when the date is due) and from the daily
     * `shift-changes:apply-due` command (future-dated approvals).
     * The old shift is read FRESH from the employee row inside the
     * caller's transaction - the from_shift_id captured at filing
     * may be stale if another change landed since. Idempotent: an
     * already-applied request is a no-op.
     */
    public static function applyShift(ShiftChangeRequest $change, ?Employee $employee = null): void
    {
        if ($change->applied_at !== null) {
            return;
        }

        // Master Report 8 P0: the target shift may have been deleted
        // since approval (to_shift_id is nullOnDelete, migration
        // 2026_12_04_000009) - a NULL target must NEVER be cast to 0,
        // NEVER set employee shift_id=0, and NEVER mark the request
        // applied. Skip with an audit entry; a human re-files the
        // request against a live shift.
        if ($change->to_shift_id === null || (int) $change->to_shift_id <= 0) {
            AuditLog::record('shift-change.apply_skipped', $change, $change->toArray(), array_merge($change->toArray(), ['reason' => 'Target shift was deleted (to_shift_id is NULL) - request left unapplied, never set to shift 0.']));
            return;
        }

        $employee ??= Employee::where('id', $change->employee_id)->lockForUpdate()->first();
        if (! $employee || ! $employee->is_active) {
            return;
        }

        $oldShiftId = (int) $employee->shift_id;
        $old = $change->toArray();

        $employee->shift_id = (int) $change->to_shift_id;
        $employee->save();

        $change->applied_at = now();
        $change->save();

        AuditLog::record('shift-change.applied', $change, array_merge($old, ['old_shift_id' => $oldShiftId]), array_merge($change->fresh()->toArray(), ['old_shift_id' => $oldShiftId, 'new_shift_id' => (int) $change->to_shift_id]));
    }

    /**
     * Department scope for shift-change decisions: a department
     * manager deciding another department's request gets a 403.
     * Admin and global HR are unscoped.
     */
    protected function authorizeDepartmentScope(ShiftChangeRequest $shiftChange): void
    {
        $user = auth()->user();
        // Acting Head (Haroon, 2026-12-06, Phase 3): a Head - real
        // or delegated - decides only their headed departments'.
        if (! $user->isDepartmentManager() && ! $user->hasActiveDelegation()) {
            return;
        }

        if (! $user->isHeadForDepartment((int) ($shiftChange->employee?->department_id ?? 0))) {
            abort(403, 'You can only decide shift change requests of your own department.');
        }
    }

    /**
     * In-app notification for a shift-change decision (same pattern
     * as LeaveController::notifyLeaveOwner()). Notifies the request
     * owner's login account when one is linked. Best-effort: a
     * notification failure must never roll back the decision.
     */
    protected function notifyOwner(ShiftChangeRequest $shiftChange, string $action): void
    {
        try {
            $owner = User::where('employee_id', $shiftChange->employee_id)->first();
            if ($owner) {
                $owner->notify(new ShiftChangeDecisionNotification($shiftChange->fresh(), $action));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Shift change decision notification failed: '.$e->getMessage());
        }
    }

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
     * Nobody approves or rejects their OWN shift change request -
     * same self-decision rule as leaves and corrections. A 403,
     * exactly like a cross-department decision. There is no edit
     * path for a request (no update route), so employee_id cannot
     * be rewritten after filing; the current-employee check is the
     * complete lock.
     */
    protected function blockSelfDecision(ShiftChangeRequest $shiftChange): void
    {
        $actorEmployeeId = $this->actorEmployeeId();
        if ($actorEmployeeId > 0 && $actorEmployeeId === (int) $shiftChange->employee_id) {
            abort(403, 'You cannot approve or reject your own shift change request - ask another approver to decide it.');
        }
    }
}
