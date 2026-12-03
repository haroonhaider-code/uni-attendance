<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;

/**
 * LeaveBalanceController — v5 PROFESSIONAL (Senior team, 2026-12-03).
 * NEW controller (Panel Round 2, P1 #8: "entitlement adjust karne ka
 * UI nahi" — HR entitled days screen se badal hi nahi sakta).
 *
 * HR and admin may adjust the ENTITLED days per employee/type/year.
 * `used` is never edited here — it is only moved by approve/reject/
 * update/cancel in LeaveController, so the balance can never be
 * faked by hand. Every change is audit-logged.
 */
class LeaveBalanceController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('manage-leave-balances');

        $year = (int) ($request->input('year', Carbon::now()->year));

        $employees = Employee::where('is_active', true)
            ->orderBy('name')
            ->get();

        $balances = [];
        foreach ($employees as $employee) {
            $balances[$employee->id] = LeaveBalance::forEmployee($employee->id, $year);
        }

        return view('leave-balances.index', [
            'employees' => $employees,
            'balances' => $balances,
            'year' => $year,
        ]);
    }

    public function update(Request $request, LeaveBalance $leaveBalance)
    {
        Gate::authorize('manage-leave-balances');

        $data = $request->validate([
            'entitled' => 'required|integer|min:0|max:365',
        ]);

        $old = $leaveBalance->toArray();
        $leaveBalance->update(['entitled' => $data['entitled']]);

        AuditLog::record('leave-balance.updated', $leaveBalance, $old, $leaveBalance->fresh()->toArray());

        return redirect()->route('leave-balances.index', ['year' => $leaveBalance->year])
            ->with('success', 'Entitlement update ho gayi.');
    }
}
