<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Leave;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LeaveController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status');

        $leaves = Leave::with(['employee', 'decidedBy'])
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderByDesc('from_date')
            ->paginate(20)
            ->withQueryString();

        return view('leaves.index', [
            'leaves' => $leaves,
            'status' => $status,
        ]);
    }

    public function create()
    {
        return view('leaves.create', [
            'employees' => Employee::orderBy('name')->get(),
            // Approved days taken per type is computed in create() only when
            // an employee is chosen — see takenByType() below; the create
            // view shows it for the selected employee via ?employee_id=.
            'takenByType' => $this->takenByType(request()->input('employee_id')),
            'selectedEmployeeId' => request()->input('employee_id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
        ]);

        if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'])) {
            return back()->withInput()->withErrors([
                'from_date' => 'Is employee ki is dates par pehle se ek pending/approved leave hai (overlap).',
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
        return redirect()->route('leaves.edit', $leave);
    }

    public function edit(Leave $leave)
    {
        return view('leaves.edit', [
            'leave' => $leave,
            'employees' => Employee::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Leave $leave)
    {
        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'type' => 'required|in:casual,earned,sick',
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'reason' => 'nullable|string',
            'status' => 'required|in:pending,approved,rejected',
        ]);

        if ($this->hasOverlap($data['employee_id'], $data['from_date'], $data['to_date'], $leave->id)) {
            return back()->withInput()->withErrors([
                'from_date' => 'Is employee ki is dates par pehle se ek pending/approved leave hai (overlap).',
            ]);
        }

        $old = $leave->toArray();
        $leave->update($data);

        AuditLog::record('leave.updated', $leave, $old, $leave->fresh()->toArray());

        return redirect()->route('leaves.index')
            ->with('success', 'Leave update ho gayi.');
    }

    public function destroy(Leave $leave)
    {
        $old = $leave->toArray();
        $leave->delete();

        AuditLog::record('leave.deleted', $leave, $old, null);

        return redirect()->route('leaves.index')
            ->with('success', 'Leave delete ho gayi.');
    }

    /** Approve a pending leave — records who decided and when. */
    public function approve(Request $request, Leave $leave)
    {
        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        $old = $leave->toArray();
        $leave->update([
            'status' => 'approved',
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        AuditLog::record('leave.approved', $leave, $old, $leave->fresh()->toArray());

        return redirect()->route('leaves.index')
            ->with('success', 'Leave approve ho gayi.');
    }

    /** Reject a pending leave — a reason note is mandatory. */
    public function reject(Request $request, Leave $leave)
    {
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
     * (inclusive day counts). No entitlement data exists in the system, so
     * this is "taken" only — remaining balance is Phase 2.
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
