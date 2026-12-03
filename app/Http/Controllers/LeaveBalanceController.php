<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LeaveBalanceController extends Controller
{
    /**
     * HR entitlement screen (Panel Round 3, P1 #8): one table of every
     * active employee's entitled days per leave type, current year.
     * Admin-only — an employee never adjusts their own entitlement.
     */
    public function index()
    {
        Gate::authorize('manage-employees');

        $year = now()->year;
        $employees = Employee::where('is_active', true)->orderBy('name')->get();

        // Make sure every active employee has their three balance rows.
        foreach ($employees as $employee) {
            LeaveBalance::forEmployee($employee->id, $year);
        }

        $balances = LeaveBalance::with('employee')
            ->where('year', $year)
            ->orderBy('employee_id')
            ->get()
            ->groupBy('employee_id');

        return view('leave-balances.index', [
            'employees' => $employees,
            'balances' => $balances,
            'year' => $year,
        ]);
    }

    /**
     * Adjust one employee's entitled days for one leave type/year.
     * `used` is never edited here — it only moves when a leave is
     * approved / rejected / cancelled. Every change is audit-logged.
     */
    public function update(Request $request, LeaveBalance $leaveBalance)
    {
        Gate::authorize('manage-employees');

        $data = $request->validate([
            'entitled' => 'required|integer|min:0|max:365',
        ]);

        $old = $leaveBalance->toArray();
        $leaveBalance->update(['entitled' => $data['entitled']]);

        AuditLog::record('leave-balance.updated', $leaveBalance, $old, $leaveBalance->fresh()->toArray());

        return redirect()->route('leave-balances.index')
            ->with('success', "Entitlement update ho gayi ({$leaveBalance->employee?->name} — " . ucfirst($leaveBalance->type) . ": {$data['entitled']} days).");
    }
}
