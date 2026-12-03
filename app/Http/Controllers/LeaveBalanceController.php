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
        // Fix (Role Test Dept Manager): a department manager may VIEW their
        // own department's leave balances (read-only) — the gate is
        // view-leave-balances, and store/update still need manage-leave-balances.
        Gate::authorize('view-leave-balances');

        $year = (int) ($request->input('year', Carbon::now()->year));
        if ($year < 2020 || $year > 2100) {
            $year = Carbon::now()->year;
        }

        $user = auth()->user();
        $managedDepartmentId = $user->isDepartmentManager() ? $user->managedDepartmentId() : null;

        $employees = Employee::where('is_active', true)
            ->when($managedDepartmentId !== null, fn ($q) => $q->where('department_id', $managedDepartmentId))
            ->when($user->isDepartmentManager() && $managedDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('name')
            ->get();

        // P1 Perf: the old code called LeaveBalance::forEmployee() per
        // employee — 3 firstOrCreate() writes EACH, on a GET. Now ONE
        // read query for the whole year, and NO writes at all on GET:
        // missing (employee, type) rows simply have no row yet (the
        // view offers a create form for them instead).
        $rows = LeaveBalance::where('year', $year)
            ->whereIn('employee_id', $employees->pluck('id')->all())
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($group) => $group->keyBy('type'));

        $balances = [];
        foreach ($employees as $employee) {
            $balances[$employee->id] = $rows->get($employee->id, collect());
        }

        return view('leave-balances.index', [
            'employees' => $employees,
            'balances' => $balances,
            'year' => $year,
        ]);
    }

    /**
     * Create a missing balance row (POST, from the index view when an
     * employee/type has no row yet). Entitlement is created, never
     * silently on a GET — see index().
     */
    public function store(Request $request)
    {
        Gate::authorize('manage-leave-balances');

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'year' => 'required|integer|min:2020|max:2100',
            'type' => 'required|in:casual,earned,sick',
            'entitled' => 'required|numeric|min:0|max:365',
        ]);
        // HR Fix (Team A): 'entitled' must accept halves — the model
        // casts entitled/used to float (numeric(8,1)) and half-day
        // leaves consume 0.5, but 'integer' validation rejected 15.5.
        // Anything finer than 0.5 (e.g. 15.25) is still rejected.
        if (fmod((float) $data['entitled'] * 2, 1) !== 0.0) {
            return back()->withInput()->withErrors([
                'entitled' => 'Entitled days must be a whole or half day (e.g. 15 or 15.5).',
            ]);
        }

        // Fix (Technical P1-10): entitled must never drop below days already
        // used — an existing row with used=10 could be lowered to entitled=5,
        // leaving a negative remaining balance. Refuse, do not clamp silently.
        $existing = LeaveBalance::where('employee_id', $data['employee_id'])
            ->where('year', $data['year'])->where('type', $data['type'])->first();
        if ($existing && (float) $data['entitled'] < (float) $existing->used) {
            return back()->withInput()->withErrors([
                'entitled' => "Entitled days ({$data['entitled']}) cannot be below days already used ({$existing->used}) for this employee/type/year.",
            ]);
        }

        $balance = LeaveBalance::firstOrCreate(
            ['employee_id' => $data['employee_id'], 'year' => $data['year'], 'type' => $data['type']],
            ['entitled' => $data['entitled'], 'used' => 0]
        );
        if ($balance->wasRecentlyCreated) {
            AuditLog::record('leave-balance.created', $balance, null, $balance->toArray());
        } elseif ((float) $balance->entitled !== (float) $data['entitled']) {
            $old = $balance->toArray();
            $balance->update(['entitled' => $data['entitled']]);
            AuditLog::record('leave-balance.updated', $balance, $old, $balance->fresh()->toArray());
        }
        // (Row already existed with the same entitlement: nothing to audit.)

        return redirect()->route('leave-balances.index', ['year' => $data['year']])
            ->with('success', 'Entitlement saved.');
    }

    public function update(Request $request, LeaveBalance $leaveBalance)
    {
        Gate::authorize('manage-leave-balances');

        $data = $request->validate([
            'entitled' => 'required|numeric|min:0|max:365',
        ]);
        // HR Fix (Team A): halves accepted — see store() above.
        if (fmod((float) $data['entitled'] * 2, 1) !== 0.0) {
            return back()->withInput()->withErrors([
                'entitled' => 'Entitled days must be a whole or half day (e.g. 15 or 15.5).',
            ]);
        }

        // Fix (Technical P1-10): same guard on update — entitled < used is refused.
        if ((float) $data['entitled'] < (float) $leaveBalance->used) {
            return back()->withInput()->withErrors([
                'entitled' => "Entitled days ({$data['entitled']}) cannot be below days already used ({$leaveBalance->used}) for this employee/type/year.",
            ]);
        }

        $old = $leaveBalance->toArray();
        $leaveBalance->update(['entitled' => $data['entitled']]);

        AuditLog::record('leave-balance.updated', $leaveBalance, $old, $leaveBalance->fresh()->toArray());

        return redirect()->route('leave-balances.index', ['year' => $leaveBalance->year])
            ->with('success', 'Entitlement updated.');
    }
}
