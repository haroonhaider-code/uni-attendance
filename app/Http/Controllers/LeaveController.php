<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\LeaveBalance;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class LeaveController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status');
        $user = auth()->user();
        $isAdmin = $user->isAdmin();
        $myEmployee = $user->employee;

        $leaves = Leave::with(['employee', 'decidedBy'])
            // Non-admin sees only their own leaves.
            ->when(! $isAdmin, function ($query) use ($myEmployee) {
                $query->where('employee_id', $myEmployee?->id ?? 0);
            })
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderByDesc('from_date')
            ->paginate(20)
            ->withQueryString();

        // Balance card data: admin sees every employee's balances for
        // the current year; an employee sees only their own three rows.
        $year = Carbon::now()->year;
        $myBalances = $myEmployee ? LeaveBalance::forEmployee($myEmployee->id, $year) : collect();
        $allBalances = $isAdmin
            ? LeaveBalance::with('employee')->where('year', $year)->orderBy('employee_id')->get()->groupBy('employee_id')
            : collect();

        return view('leaves.index', [
            'leaves' => $leaves,
            'status' => $status,
            'isAdmin' => $isAdmin,
            'myBalances' => $myBalances,
            'allBalances' => $allBalances,
            'year' => $year,
            'noLinkedEmployee' => ! $isAdmin && ! $myEmployee,
        ]);
    }

    public function create()
    {
        $user = auth()->user();
        $isAdmin = $user->isAdmin();
        $myEmployee = $user->employee;

        // Non-admin applies only for themselves — the employee list is
        // just their own linked record.
        $employees = $isAdmin
            ? Employee::orderBy('name')->get()
            : ($myEmployee ? collect([$myEmployee]) : collect());
        $selectedEmployeeId = $isAdmin
            ? request()->input('employee_id')
            : ($myEmployee?->id);

        $balances = $selectedEmployeeId
            ? LeaveBalance::forEmployee((int) $selectedEmployeeId, Carbon::now()->year)
            : collect();

        return view('leaves.create', [
            'employees' => $employees,
            // Approved days taken per type (kept for reference) and the
            // remaining balance the view now shows instead of taken-only.
            'takenByType' => $this->takenByType($selectedEmployeeId),
            'balances' => $balances,
            'selectedEmployeeId' => $selectedEmployeeId,
            'isAdmin' => $isAdmin,
            'myEmployee' => $myEmployee,
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $user->isAdmin();

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
        ]);

        // Non-admin can only apply for their own linked record, whatever
        // the form sent.
        if (! $isAdmin) {
            if (! $user->employee_id) {
                return back()->withInput()->withErrors([
                    'employee_id' => 'Aapka account kisi employee se linked nahi hai — pehle admin se link karwayein.',
                ]);
            }
            $data['employee_id'] = $user->employee_id;
        }

        if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'])) {
            return back()->withInput()->withErrors([
                'from_date' => 'Is employee ki is dates par pehle se ek pending/approved leave hai (overlap).',
            ]);
        }

        // Balance check: requested days must fit the remaining balance.
        $days = $this->leaveDays($data['from_date'], $data['to_date']);
        $remaining = LeaveBalance::remainingFor($data['employee_id'], $data['type'], Carbon::parse($data['from_date'])->year);
        if ($days > $remaining) {
            return back()->withInput()->withErrors([
                'to_date' => "Is type ki sirf {$remaining} day(s) balance bachi hai, aapne {$days} day(s) mangi hain.",
            ]);
        }

        // New leave is always pending — approve/reject via the dedicated
        // buttons on the list (approve()/reject()), never by silent edit.
        $data['status'] = 'pending';

        $leave = Leave::create($data);

        AuditLog::record('leave.created', $leave, null, $leave->toArray());

        return redirect()->route('leaves.index')
            ->with('success', 'Leave apply ho gayi.');
    }

    public function show(Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);

        return redirect()->route('leaves.edit', $leave);
    }

    public function edit(Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);

        // Round 4 P0 #8: pending-only guard for everyone, matching
        // update(). A rejected/cancelled leave is final for all users
        // (admin included) — its edit form must not open via direct
        // URL. An approved leave may be opened by an admin for a date
        // correction (which re-pends it in update()), but NEVER by its
        // owner — an owner editing their own approved leave is a
        // self-decision, blocked in update() too.
        if (in_array($leave->status, ['rejected', 'cancelled'], true)) {
            abort(403, 'Rejected/cancelled leave edit nahi ho sakti — decided leave final hai.');
        }
        if ($leave->status !== 'pending'
            && auth()->user()->employee_id
            && auth()->user()->employee_id === $leave->employee_id) {
            abort(403, 'Aap apni khud ki decided leave edit nahi kar sakte — kisi aur admin se karwayein.');
        }
        if (! auth()->user()->isAdmin() && $leave->status !== 'pending') {
            abort(403, 'Sirf pending leave edit ho sakti hai — decided leave final hai.');
        }

        // Staff-list leak fix (Panel Round 2, P3 #1 / P4 #4): a
        // non-admin never receives the full employee list — only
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
        ]);
    }

    public function update(Request $request, Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);

        // Non-admin may only edit a leave that is still pending — a
        // decided (approved/rejected) leave is final (Panel Round 2,
        // P3 #3 / P4 #2). Deleting/editing a decided leave to win the
        // days back is closed here, not just in the view.
        if (! auth()->user()->isAdmin() && $leave->status !== 'pending') {
            abort(403, 'Sirf pending leave edit ho sakti hai — decided leave final hai.');
        }

        // Round 4 P0 #4 — decided leaves are final for everyone:
        // rejected/cancelled can never be edited back (admin included).
        if (in_array($leave->status, ['rejected', 'cancelled'], true)) {
            abort(403, 'Rejected/cancelled leave edit nahi ho sakti — decided leave final hai.');
        }

        // Round 4 P0 #4 — OWNER self-edit block: an admin may NOT
        // change their OWN approved leave's dates/type via Edit, even
        // though another admin's approved leave may be corrected
        // (re-pended below). The owner must cancel + apply fresh, or
        // another admin must do the correction.
        if ($leave->status !== 'pending'
            && auth()->user()->employee_id
            && auth()->user()->employee_id === $leave->employee_id) {
            abort(403, 'Aap apni khud ki approved leave ki dates/type edit nahi kar sakte — cancel karke nayi leave apply karein ya kisi aur admin se karwayein.');
        }

        // Round 4 P0 #1/#3: 'status' is NOT validated here at all — the
        // edit form no longer has a Status dropdown (read-only badge +
        // hidden input only). Edit can never decide a leave; approval is
        // only via the gated approve()/reject() buttons. Any submitted
        // 'status' value is dropped by validate() and ignored, which
        // closes the Round 2 self-approval bypass via Edit entirely
        // instead of merely gating it.
        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
        ]);

        // Non-admin cannot move a leave to another employee, whatever
        // the form sent.
        if (! auth()->user()->isAdmin()) {
            $data['employee_id'] = $leave->employee_id;
        }

        $oldStatus = $leave->status;

        // ADMIN correction of an APPROVED leave (Round 4 P0 #3): changing
        // its dates, type or employee forces it back to PENDING with the
        // decision fully cleared, so it needs fresh approval — an admin
        // must not silently rewrite a decided leave. The existing
        // approved -> non-approved adjustUsed() branch below releases
        // the consumed days. A reason-only touch leaves it approved.
        $rependApproved = false;
        if (auth()->user()->isAdmin() && $oldStatus === 'approved') {
            $datesOrTypeChanged = $data['type'] !== $leave->type
                || Carbon::parse($data['from_date'])->toDateString() !== Carbon::parse($leave->from_date)->toDateString()
                || Carbon::parse($data['to_date'])->toDateString() !== Carbon::parse($leave->to_date)->toDateString()
                || (int) $data['employee_id'] !== (int) $leave->employee_id;
            if ($datesOrTypeChanged) {
                $rependApproved = true;
                $data['status'] = 'pending';
                $data['decided_by'] = null;
                $data['decided_at'] = null;
                $data['decision_note'] = null;
            }
        }

        if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], $leave->id)) {
            return back()->withInput()->withErrors([
                'from_date' => 'Is employee ki is dates par pehle se ek pending/approved leave hai (overlap).',
            ]);
        }

        $oldType = $leave->type;
        $oldYear = Carbon::parse($leave->from_date)->year;
        $oldDays = $this->leaveDays($leave->from_date, $leave->to_date);
        $old = $leave->toArray();
        $leave->update($data);

        // Sync `used` on status change: approved -> other releases the
        // days from the OLD type/year, other -> approved consumes them
        // on the NEW type/year; approved -> approved with changed
        // type/dates moves the days across.
        if ($oldStatus === 'approved' && $leave->status !== 'approved') {
            // Round 4: release from the OLD employee ($old) — $leave now
            // carries the new employee_id if the leave was moved.
            $this->adjustUsed($old['employee_id'], $oldType, $oldYear, -$oldDays);
        } elseif ($oldStatus !== 'approved' && $leave->status === 'approved') {
            $this->adjustUsed($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year, $this->leaveDays($leave->from_date, $leave->to_date));
        } elseif ($oldStatus === 'approved' && $leave->status === 'approved'
            && ($oldType !== $leave->type || $oldYear !== Carbon::parse($leave->from_date)->year || $oldDays !== $this->leaveDays($leave->from_date, $leave->to_date))) {
            $this->adjustUsed($leave->employee_id, $oldType, $oldYear, -$oldDays);
            $this->adjustUsed($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year, $this->leaveDays($leave->from_date, $leave->to_date));
        }

        AuditLog::record('leave.updated', $leave, $old, $leave->fresh()->toArray());

        return redirect()->route('leaves.index')
            ->with('success', $rependApproved
                ? 'Leave update ho gayi — approved leave dobara pending ho gayi hai, fresh approval chahiye.'
                : 'Leave update ho gayi.');
    }

    public function destroy(Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);

        // Non-admin may only delete a leave that is still pending —
        // deleting an approved leave silently returned its days
        // (Panel Round 2, P3 #3). Use Cancel for a pending leave.
        if (! auth()->user()->isAdmin() && $leave->status !== 'pending') {
            abort(403, 'Approved/rejected leave delete nahi ho sakti — cancel ke liye HR se rabta karein.');
        }

        // An approved leave being deleted releases its consumed days.
        if ($leave->status === 'approved') {
            $this->adjustUsed($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year, -$this->leaveDays($leave->from_date, $leave->to_date));
        }

        $old = $leave->toArray();
        $leave->delete();

        AuditLog::record('leave.deleted', $leave, $old, null);

        return redirect()->route('leaves.index')
            ->with('success', 'Leave delete ho gayi.');
    }

    /** Approve a pending leave — records who decided and when. */
    public function approve(Request $request, Leave $leave)
    {
        Gate::authorize('approve-leaves');
        if ($response = $this->blockSelfDecision($leave)) {
            return $response;
        }

        // Pending-only + balance re-check at decision time (Panel
        // Round 2, P1 #3): two pending leaves of 10 + 10 casual days
        // must not both approve past the 15-day entitlement.
        if ($leave->status !== 'pending') {
            return back()->withErrors(['leave' => 'Sirf pending leave approve ho sakti hai.']);
        }
        $approveDays = $this->leaveDays($leave->from_date, $leave->to_date);
        $approveRemaining = LeaveBalance::remainingFor($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year);
        if ($approveDays > $approveRemaining) {
            return back()->withErrors(['leave' => "Balance khatam: is type ki sirf {$approveRemaining} day(s) bachi hain, leave {$approveDays} day(s) ki hai."]);
        }

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        $old = $leave->toArray();
        $wasApproved = $leave->status === 'approved';
        $leave->update([
            'status' => 'approved',
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        // Approving consumes the balance days (once — not if it was
        // already approved).
        if (! $wasApproved) {
            $this->adjustUsed($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year, $this->leaveDays($leave->from_date, $leave->to_date));
        }

        AuditLog::record('leave.approved', $leave, $old, $leave->fresh()->toArray());

        return redirect()->route('leaves.index')
            ->with('success', 'Leave approve ho gayi.');
    }

    /**
     * Reject a PENDING leave only (Round 4 P0 #2) — a reason note is
     * mandatory. An approved leave must go through Cancel, never
     * Reject: rejecting an approved leave silently released its days
     * and rewrote a decision. A pending rejection consumes nothing,
     * so there is no balance release here.
     */
    public function reject(Request $request, Leave $leave)
    {
        Gate::authorize('approve-leaves');
        if ($response = $this->blockSelfDecision($leave)) {
            return $response;
        }

        if ($leave->status !== 'pending') {
            return back()->withErrors(['leave' => 'Sirf pending leave reject ho sakti hai — approved leave Cancel se wapas hoti hai, Reject se nahi.']);
        }

        $data = $request->validate([
            'decision_note' => 'required|string|max:1000',
        ]);

        $old = $leave->toArray();
        $leave->update([
            'status' => 'rejected',
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_note' => $data['decision_note'],
        ]);

        AuditLog::record('leave.rejected', $leave, $old, $leave->fresh()->toArray());

        return redirect()->route('leaves.index')
            ->with('success', 'Leave reject ho gayi.');
    }

    /**
     * Cancel a leave (Round 4 P0 #3 — rewritten).
     *
     * PENDING leave: the owner or an approver (admin/HR) may cancel;
     * no self-decision block — cancelling your own pending request
     * only removes your own request, and consumes no balance days.
     *
     * APPROVED leave: ONLY an admin (Gate 'approve-leaves') and ONLY
     * someone OTHER than the owner — blockSelfDecision() applies.
     * An approved leave is NEVER rejected; its only way back is
     * Cancel, with a mandatory decision note, decided_by/decided_at
     * set, status 'cancelled' (migration 170200 widened the CHECK)
     * and the consumed balance days released. Pending-cancel needs
     * no note (defaults to 'Cancelled by ...').
     */
    public function cancel(Request $request, Leave $leave)
    {
        $user = auth()->user();
        $isOwner = $user->employee_id && $user->employee_id === $leave->employee_id;
        $canDecide = Gate::allows('approve-leaves');

        if ($leave->status === 'pending') {
            if (! $isOwner && ! $canDecide) {
                abort(403, 'Aap sirf apni leave cancel kar sakte hain.');
            }

            $old = $leave->toArray();
            $leave->update([
                'status' => 'cancelled',
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => 'Cancelled by ' . $user->name . ' (' . $user->effectiveRole() . ')',
            ]);

            AuditLog::record('leave.cancelled', $leave, $old, $leave->fresh()->toArray());

            return redirect()->route('leaves.index')
                ->with('success', 'Leave cancel ho gayi.');
        }

        if ($leave->status === 'approved') {
            Gate::authorize('approve-leaves');
            // Round 4 P0 #3: an admin must NOT cancel their OWN
            // approved leave — decided_by would be themselves and
            // the balance days would come back to themselves.
            if ($response = $this->blockSelfDecision($leave)) {
                return $response;
            }

            $data = $request->validate([
                'decision_note' => 'required|string|max:1000',
            ]);

            $old = $leave->toArray();
            $days = $this->leaveDays($leave->from_date, $leave->to_date);
            $leave->update([
                'status' => 'cancelled',
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => $data['decision_note'],
            ]);
            // Release the days the approved leave had consumed.
            $this->adjustUsed($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year, -$days);

            AuditLog::record('leave.cancelled', $leave, $old, $leave->fresh()->toArray());

            return redirect()->route('leaves.index')
                ->with('success', 'Approved leave cancel ho gayi — balance days wapas mil gaye.');
        }

        return back()->withErrors(['leave' => 'Sirf pending ya approved leave cancel ho sakti hai — rejected/cancelled leave final hai.']);
    }

    /**
     * IDOR scope check: admin may open any leave; a non-admin only
     * their own leaves, otherwise 403.
     */
    protected function authorizeLeaveAccess(Leave $leave): void
    {
        if (auth()->user()->isAdmin()) {
            return;
        }

        if (auth()->user()->employee_id !== $leave->employee_id) {
            abort(403, 'Aap sirf apni leave dekh/edit kar sakte hain.');
        }
    }

    /**
     * Nobody approves, rejects or cancels their own leave request.
     * Returns a redirect with an error message when it is a
     * self-decision, else null.
     */
    protected function blockSelfDecision(Leave $leave)
    {
        if (auth()->user()->employee_id && auth()->user()->employee_id === $leave->employee_id) {
            return back()->withErrors([
                'leave' => 'Aap apni khud ki leave approve/reject/cancel nahi kar sakte — kisi aur admin se karwayein.',
            ]);
        }

        return null;
    }

    /** Inclusive day count for a leave (from_date..to_date). */
    protected function leaveDays($from, $to): int
    {
        return Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
    }

    /** Add ($days > 0) or release ($days < 0) used days, never below 0. */
    protected function adjustUsed(int $employeeId, string $type, int $year, int $days): void
    {
        $balance = LeaveBalance::ensureFor($employeeId, $type, $year);
        $balance->update(['used' => max(0, (int) $balance->used + $days)]);
    }

    /**
     * True when the employee already has an approved or pending leave
     * overlapping the given dates. $ignoreId skips the leave being edited.
     */
    protected function hasOverlap(int $employeeId, string $from, string $to, $ignoreId = null): bool
    {
        return Leave::where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'approved'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('from_date', '<=', $to)
            ->where('to_date', '>=', $from)
            ->exists();
    }

    /**
     * Approved days taken per leave type for one employee, current year
     * (inclusive day counts). Kept for reference — the create view now
     * shows the remaining balance (entitled minus used) instead.
     */
    protected function takenByType($employeeId): array
    {
        $taken = ['casual' => 0, 'earned' => 0, 'sick' => 0];
        if (! $employeeId) {
            return $taken;
        }

        $year = Carbon::now()->year;
        $leaves = Leave::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->whereYear('from_date', $year)
            ->get();

        foreach ($leaves as $leave) {
            $days = Carbon::parse($leave->from_date)->diffInDays(Carbon::parse($leave->to_date)) + 1;
            $taken[$leave->type] = ($taken[$leave->type] ?? 0) + $days;
        }

        return $taken;
    }
}
