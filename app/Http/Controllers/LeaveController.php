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
            'myEmployee' => $myEmployee,
            // Unlinked-account notice (Panel Round 3): non-admin without a
            // linked employee record sees the amber notice, not "0 days left".
            'noLinkedEmployee' => ! $isAdmin && ! $myEmployee,
            'myBalances' => $myBalances,
            'allBalances' => $allBalances,
            'year' => $year,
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

        $user = auth()->user();

        // Panel Round 3: the edit view must NOT leak the full staff list
        // to non-admins — they only ever see their own record.
        $employees = $user->isAdmin()
            ? Employee::orderBy('name')->get()
            : collect([$leave->employee]);

        return view('leaves.edit', [
            'leave' => $leave,
            'employees' => $employees,
            'isAdmin' => $user->isAdmin(),
        ]);
    }

    public function update(Request $request, Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);

        $user = auth()->user();

        // Panel Round 3: a non-admin may edit ONLY a pending leave. A
        // decided (approved / rejected / cancelled) leave is frozen for
        // its owner — otherwise an approved leave's dates could be
        // changed (or its balance silently reclaimed) after the fact.
        if (! $user->isAdmin() && $leave->status !== 'pending') {
            abort(403, 'Decided leave edit nahi ho sakti — sirf pending leave edit hoti hai.');
        }

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
            // NOTE: there is deliberately NO 'status' field here any more.
            // Status changes ONLY via approve()/reject()/cancel() (Panel
            // Round 2 P0 #1 — the Edit-form Status dropdown was a
            // self-approval bypass: an admin could approve their own
            // leave with no blockSelfDecision() and no decided_by/at).
        ]);

        // Defence in depth: a crafted request that still sends a status
        // different from the stored one is refused loudly, not ignored.
        if ($request->filled('status') && $request->input('status') !== $leave->status) {
            return back()->withInput()->withErrors([
                'status' => 'Status Edit form se nahi badalta — Approve / Reject / Cancel buttons use karein (leaves list par).',
            ]);
        }

        // Non-admin cannot move a leave to another employee.
        if (! $user->isAdmin()) {
            $data['employee_id'] = $leave->employee_id;
        }

        if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], $leave->id)) {
            return back()->withInput()->withErrors([
                'from_date' => 'Is employee ki is dates par pehle se ek pending/approved leave hai (overlap).',
            ]);
        }

        // Balance re-check on edit (Panel Round 3): stretching the dates
        // of a leave must never push it past the remaining entitlement.
        $oldStatus = $leave->status;
        $oldType = $leave->type;
        $oldYear = Carbon::parse($leave->from_date)->year;
        $oldDays = $this->leaveDays($leave->from_date, $leave->to_date);
        $newDays = $this->leaveDays($data['from_date'], $data['to_date']);
        $newYear = Carbon::parse($data['from_date'])->year;
        $remaining = LeaveBalance::remainingFor($data['employee_id'], $data['type'], $newYear);
        // An approved leave's own days are already counted in `used`, so
        // they are available again when the same type/year is kept.
        $allowance = $remaining + ($oldStatus === 'approved' && $data['type'] === $oldType && $newYear === $oldYear ? $oldDays : 0);
        if ($newDays > $allowance) {
            return back()->withInput()->withErrors([
                'to_date' => "Balance se zyada din: is type ki sirf {$allowance} day(s) available hain, aapne {$newDays} day(s) rakhe hain.",
            ]);
        }

        $old = $leave->toArray();
        $leave->update($data);

        // Status can no longer change here, so only the approved ->
        // approved case still needs a `used` sync: changed type/dates
        // move the consumed days across.
        if ($oldStatus === 'approved'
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

        $user = auth()->user();

        // Panel Round 3: an approved leave is NEVER deleted — not by its
        // owner, not by an admin. Cancelling an approved leave goes
        // through cancel() (HR/admin approval path with a decision note),
        // so the balance release and the audit trail stay visible.
        if ($leave->status === 'approved') {
            abort(403, 'Approved leave delete nahi hoti — admin Cancel (HR approval path) use karein.');
        }

        // Non-admins do not delete at all: a pending leave is cancelled
        // with the Cancel button instead (cancel() below).
        if (! $user->isAdmin()) {
            return back()->withErrors([
                'leave' => 'Pending leave cancel karne ke liye Cancel button use karein — delete sirf admin kar sakta hai.',
            ]);
        }

        // Admin deleting a pending / rejected / cancelled leave consumes
        // no balance days (only approved leaves consume), so nothing to
        // release here.
        $old = $leave->toArray();
        $leave->delete();

        AuditLog::record('leave.deleted', $leave, $old, null);

        return redirect()->route('leaves.index')
            ->with('success', 'Leave delete ho gayi.');
    }

    /**
     * Cancel a leave (Panel Round 3, P1 #7).
     *
     * - Pending leave: its owner (or any admin) cancels it directly —
     *   no balance was consumed, so nothing is released.
     * - Approved leave: ONLY an admin, with a mandatory decision note
     *   (the HR approval path). Cancelling releases the consumed days.
     * - Rejected / already-cancelled leaves cannot be cancelled.
     */
    public function cancel(Request $request, Leave $leave)
    {
        $this->authorizeLeaveAccess($leave);

        $user = auth()->user();

        if (in_array($leave->status, ['rejected', 'cancelled'], true)) {
            return back()->withErrors([
                'leave' => "Ye leave pehle hi {$leave->status} hai — cancel nahi ho sakti.",
            ]);
        }

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        if ($leave->status === 'approved') {
            if (! $user->isAdmin()) {
                abort(403, 'Approved leave cancel karne ke liye HR/admin se rabta karein — khud cancel nahi kar sakte.');
            }
            if (empty($data['decision_note'])) {
                return back()->withErrors([
                    'decision_note' => 'Approved leave cancel karne ke liye reason (decision note) lazmi hai.',
                ]);
            }
        }

        $old = $leave->toArray();
        $wasApproved = $leave->status === 'approved';
        $days = $this->leaveDays($leave->from_date, $leave->to_date);
        $year = Carbon::parse($leave->from_date)->year;

        $leave->update([
            'status' => 'cancelled',
            'decided_by' => $user->id,
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? ($wasApproved ? null : 'Cancelled by ' . ($user->isAdmin() ? 'admin' : 'employee')),
        ]);

        // Cancelling an approved leave releases its consumed days.
        if ($wasApproved) {
            $this->adjustUsed($leave->employee_id, $leave->type, $year, -$days);
        }

        AuditLog::record('leave.cancelled', $leave, $old, $leave->fresh()->toArray());

        return redirect()->route('leaves.index')
            ->with('success', 'Leave cancel ho gayi.');
    }

    /** Approve a pending leave — records who decided and when. */
    public function approve(Request $request, Leave $leave)
    {
        Gate::authorize('approve-leaves');
        if ($response = $this->blockSelfDecision($leave)) {
            return $response;
        }

        if ($leave->status !== 'pending') {
            return back()->withErrors([
                'leave' => "Sirf pending leave approve ho sakti hai (is leave ki status: {$leave->status}).",
            ]);
        }

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        // Approve-time balance re-check (Panel Round 2, P1 #3): two
        // pending leaves (e.g. 10 + 10 casual days) must not both be
        // approved past the entitlement (15). The check counts the
        // already-used days AND the other pending leaves of the same
        // type/year, so approval can never overshoot.
        $days = $this->leaveDays($leave->from_date, $leave->to_date);
        $check = $this->entitlementCheck($leave, $days);
        if ($check['exceeds']) {
            return back()->withErrors([
                'leave' => "Balance khatam: {$leave->type} ki entitlement {$check['entitled']} day(s) hai, {$check['used']} used + {$check['other_pending']} doosri pending leaves mein + is leave ke {$days} = {$check['total']} — entitlement se zyada hai.",
            ]);
        }

        $old = $leave->toArray();
        $leave->update([
            'status' => 'approved',
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        // Approving consumes the balance days (once — approve() only
        // runs on pending leaves now).
        $this->adjustUsed($leave->employee_id, $leave->type, Carbon::parse($leave->from_date)->year, $days);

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

        if (in_array($leave->status, ['rejected', 'cancelled'], true)) {
            return back()->withErrors([
                'leave' => "Ye leave pehle hi {$leave->status} hai.",
            ]);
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

    /**
     * Would approving this leave overshoot the entitlement? Counts the
     * already-used days plus the OTHER pending leaves of the same
     * employee/type/year (they will consume balance when approved too).
     * Returns the breakdown so the error message can show real numbers.
     */
    protected function entitlementCheck(Leave $leave, int $days): array
    {
        $year = Carbon::parse($leave->from_date)->year;
        $balance = LeaveBalance::ensureFor($leave->employee_id, $leave->type, $year);

        $otherPendingDays = Leave::where('employee_id', $leave->employee_id)
            ->where('status', 'pending')
            ->where('id', '!=', $leave->id)
            ->where('type', $leave->type)
            ->whereYear('from_date', $year)
            ->get()
            ->sum(fn ($l) => $this->leaveDays($l->from_date, $l->to_date));

        $total = (int) $balance->used + $otherPendingDays + $days;

        return [
            'exceeds' => $total > (int) $balance->entitled,
            'entitled' => (int) $balance->entitled,
            'used' => (int) $balance->used,
            'other_pending' => $otherPendingDays,
            'total' => $total,
        ];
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
