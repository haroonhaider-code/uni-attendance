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

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
            'status' => 'required|in:pending,approved,rejected',
        ]);

        // Non-admin cannot move a leave to another employee, nor change
        // its status via edit (approval is only via the gated
        // approve/reject buttons — otherwise anyone could self-approve).
        if (! auth()->user()->isAdmin()) {
            $data['employee_id'] = $leave->employee_id;
            $data['status'] = $leave->status;
        }

        // ADMIN status change via Edit (Panel Round 2, P0 #1 — the
        // self-approval bypass): an admin deciding here must pass the
        // same blockSelfDecision() as approve()/reject(), the decision
        // must record decided_by/decided_at, and an approval must
        // re-check the balance (two pending leaves must not both
        // approve past the entitlement).
        $oldStatus = $leave->status;
        if (auth()->user()->isAdmin() && $data['status'] !== $oldStatus) {
            if ($response = $this->blockSelfDecision($leave)) {
                return $response;
            }
            $data['decided_by'] = auth()->id();
            $data['decided_at'] = now();
            if ($data['status'] === 'approved') {
                $newDays = $this->leaveDays($data['from_date'], $data['to_date']);
                $alreadyUsed = ($oldStatus === 'approved' && $data['type'] === $leave->type)
                    ? $this->leaveDays($leave->from_date, $leave->to_date) : 0;
                $remaining = LeaveBalance::remainingFor($data['employee_id'], $data['type'], Carbon::parse($data['from_date'])->year);
                if ($newDays - $alreadyUsed > $remaining) {
                    return back()->withInput()->withErrors([
                        'to_date' => "Is type ki sirf {$remaining} day(s) balance bachi hai, leave {$newDays} day(s) ki hai.",
                    ]);
                }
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
            $this->adjustUsed($leave->employee_id, $oldType, $oldYear, -$oldDays);
        } elseif ($oldStatus !== 'approved' && $leave->status === 'approved') {
            $this->adjustUsed($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year, $this->leaveDays($leave->from_date, $leave->to_date));
        } elseif ($oldStatus === 'approved' && $leave->status === 'approved'
            && ($oldType !== $leave->type || $oldYear !== Carbon::parse($leave->from_date)->year || $oldDays !== $this->leaveDays($leave->from_date, $leave->to_date))) {
            $this->adjustUsed($leave->employee_id, $oldType, $oldYear, -$oldDays);
            $this->adjustUsed($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year, $this->leaveDays($leave->from_date, $leave->to_date));
        }

        AuditLog::record('leave.updated', $leave, $old, $leave->fresh()->toArray());

        return redirect()->route('leaves.index')
            ->with('success', 'Leave update ho gayi.');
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

    /** Reject a pending leave — a reason note is mandatory. */
    public function reject(Request $request, Leave $leave)
    {
        Gate::authorize('approve-leaves');
        if ($response = $this->blockSelfDecision($leave)) {
            return $response;
        }

        if (! in_array($leave->status, ['pending', 'approved'], true)) {
            return back()->withErrors(['leave' => 'Is leave par ab decision nahi ho sakta.']);
        }

        $data = $request->validate([
            'decision_note' => 'required|string|max:1000',
        ]);

        $old = $leave->toArray();
        $wasApproved = $leave->status === 'approved';
        $leave->update([
            'status' => 'rejected',
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_note' => $data['decision_note'],
        ]);

        // Rejecting an already-approved leave releases its days; a
        // pending rejection consumes nothing.
        if ($wasApproved) {
            $this->adjustUsed($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year, -$this->leaveDays($leave->from_date, $leave->to_date));
        }

        AuditLog::record('leave.rejected', $leave, $old, $leave->fresh()->toArray());

        return redirect()->route('leaves.index')
            ->with('success', 'Leave reject ho gayi.');
    }

    /**
     * Cancel a PENDING leave (Panel Round 2, P1 #7). The owner or an
     * approver (admin/HR) may cancel; a decided leave cannot be
     * cancelled this way. Cancelling your own pending request is
     * always allowed — it only removes your own request.
     *
     * NOTE on the stored value: leaves.status is an ENUM
     * (pending/approved/rejected) with a DB CHECK constraint, so a
     * native 'cancelled' value needs a table rebuild on SQLite and
     * PostgreSQL. Until that migration exists, a cancellation is
     * stored as rejected with decision_note 'Cancelled by ...' and
     * decided_by/decided_at set, and the list shows a "Cancelled"
     * badge for it. hasOverlap() ignores rejected rows, so the
     * dates are freed; no balance days move, because a pending
     * leave never consumed any.
     */
    public function cancel(Leave $leave)
    {
        $user = auth()->user();
        $isOwner = $user->employee_id && $user->employee_id === $leave->employee_id;
        $canDecide = Gate::allows('approve-leaves');

        if ($leave->status !== 'pending') {
            return back()->withErrors(['leave' => 'Sirf pending leave cancel ho sakti hai.']);
        }
        if (! $isOwner && ! $canDecide) {
            abort(403, 'Aap sirf apni leave cancel kar sakte hain.');
        }

        $old = $leave->toArray();
        $leave->update([
            'status' => 'rejected',
            'decided_by' => $user->id,
            'decided_at' => now(),
            'decision_note' => 'Cancelled by ' . $user->name . ' (' . $user->effectiveRole() . ')',
        ]);

        AuditLog::record('leave.cancelled', $leave, $old, $leave->fresh()->toArray());

        return redirect()->route('leaves.index')
            ->with('success', 'Leave cancel ho gayi.');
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
     * Nobody approves or rejects their own leave request. Returns a
     * redirect with an error message when it is a self-decision, else null.
     */
    protected function blockSelfDecision(Leave $leave)
    {
        if (auth()->user()->employee_id && auth()->user()->employee_id === $leave->employee_id) {
            return back()->withErrors([
                'leave' => 'Aap apni khud ki leave approve/reject nahi kar sakte — kisi aur admin se karwayein.',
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
