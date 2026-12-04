<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Overtime approvals (Payroll Export, Haroon 2026-12-04).
 *
 * Admin/HR record an OT entry (employee + date + minutes) and then
 * approve or reject it. Only APPROVED entries count in the payroll
 * export — a pending or rejected entry never adds hours. An employee
 * never records their own OT here; OT is recorded and decided by
 * Admin/HR only (manage-overtime gate).
 */
class OvertimeApprovalController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage-overtime');

        $request->validate([
            'month' => 'nullable|date_format:Y-m',
            'status' => 'nullable|in:pending,approved,rejected',
        ]);

        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $status = $request->input('status');
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $approvals = OvertimeApproval::with(['employee', 'decider'])
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        $employees = Employee::where('is_active', true)->orderBy('name')->get();

        return view('overtime-approvals.index', [
            'month' => $month,
            'status' => $status,
            'approvals' => $approvals,
            'employees' => $employees,
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-overtime');

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'date' => [
                'required', 'date', 'before_or_equal:today',
                // One OT record per employee per day — a second entry
                // for the same day is a duplicate, not a second OT block.
                Rule::unique('overtime_approvals')->where(fn ($q) => $q->where('employee_id', $request->input('employee_id'))),
            ],
            'minutes' => ['required', 'integer', 'min:1', 'max:720'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'date.unique' => 'An overtime entry for this employee on this date already exists.',
        ]);

        $approval = OvertimeApproval::create([
            'employee_id' => $validated['employee_id'],
            'date' => $validated['date'],
            'minutes' => $validated['minutes'],
            'note' => $validated['note'] ?? null,
            'status' => 'pending',
        ]);

        AuditLog::record('overtime.created', $approval, null, $approval->toArray());

        return redirect()->route('overtime-approvals.index', ['month' => Carbon::parse($validated['date'])->format('Y-m')])
            ->with('success', 'Overtime entry recorded as pending — approve it for the hours to count in payroll.');
    }

    public function approve(OvertimeApproval $overtimeApproval)
    {
        Gate::authorize('manage-overtime');

        if (! $overtimeApproval->isPending()) {
            return back()->with('error', 'Only a pending overtime entry can be approved.');
        }

        $old = $overtimeApproval->toArray();
        $overtimeApproval->status = 'approved';
        $overtimeApproval->decided_by = auth()->id();
        $overtimeApproval->decided_at = now();
        $overtimeApproval->save();

        AuditLog::record('overtime.approved', $overtimeApproval, $old, $overtimeApproval->fresh()->toArray());

        return back()->with('success', 'Overtime approved — the hours now count in the payroll export.');
    }

    public function reject(Request $request, OvertimeApproval $overtimeApproval)
    {
        Gate::authorize('manage-overtime');

        if (! $overtimeApproval->isPending()) {
            return back()->with('error', 'Only a pending overtime entry can be rejected.');
        }

        $validated = $request->validate([
            'decision_note' => ['required', 'string', 'max:500'],
        ]);

        $old = $overtimeApproval->toArray();
        $overtimeApproval->status = 'rejected';
        $overtimeApproval->decision_note = $validated['decision_note'];
        $overtimeApproval->decided_by = auth()->id();
        $overtimeApproval->decided_at = now();
        $overtimeApproval->save();

        AuditLog::record('overtime.rejected', $overtimeApproval, $old, $overtimeApproval->fresh()->toArray());

        return back()->with('success', 'Overtime rejected — the hours do not count in payroll.');
    }
}
