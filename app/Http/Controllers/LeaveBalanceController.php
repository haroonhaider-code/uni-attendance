<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Support\LikeSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;

/**
 * LeaveBalanceController - v5 PROFESSIONAL (Senior team, 2026-12-03).
 * NEW controller (Panel Round 2, P1 #8: "entitlement adjust karne ka
 * UI nahi" - HR entitled days screen se badal hi nahi sakta).
 *
 * HR and admin may adjust the ENTITLED days per employee/type/year.
 * `used` is never edited here - it is only moved by approve/reject/
 * update/cancel in LeaveController, so the balance can never be
 * faked by hand. Every change is audit-logged.
 */
class LeaveBalanceController extends Controller
{
    public function index(Request $request)
    {
        // Role Testing fix: Leave Balances is Admin/HR ONLY - a
        // department manager no longer views balances at all (the
        // view-leave-balances gate is Admin/HR only, so a DM 403s
        // here). store/update still need manage-leave-balances.
        Gate::authorize('view-leave-balances');

        $year = (int) ($request->input('year', Carbon::now()->year));
        if ($year < 2020 || $year > 2100) {
            $year = Carbon::now()->year;
        }

        $user = auth()->user();
        $managedDepartmentId = $user->isDepartmentManager() ? $user->managedDepartmentId() : null;

        // H-3 fix (review 2026-12-07): scoping existed only for a
        // Department Head - an IT / plain-employee viewer who got
        // here through the toggle / a per-user grant saw EVERY
        // employee's balances. Same pattern as
        // LeaveEncashmentController::index: Admin/HR see all, a Head
        // sees their own department, everyone else sees only their
        // own row. An unlinked viewer (actor id 0) sees nothing.
        $isOwnRowScoped = ! $user->isAdmin() && ! $user->isHr() && ! $user->isDepartmentManager();
        $ownEmployeeId = $isOwnRowScoped ? $this->actorEmployeeId() : 0;
        $ownDepartmentId = null;
        if ($isOwnRowScoped && $ownEmployeeId > 0) {
            $ownDepartmentId = Employee::where('id', $ownEmployeeId)->value('department_id');
        }

        // F56: employee / department search - applies to both the
        // active and the inactive sections (same filters, same scope).
        $search = $request->input('search');
        // Q7 (security audit 2026-12-08): LIKE wildcard escape -
        // `%` ya `_` search mein aaye to woh wildcard na banein.
        // $search khud view ko waisa hi jata hai jaisa user ne
        // likha, query mein sirf $likeSearch istemal hota hai.
        $likeSearch = LikeSearch::pattern((string) $search);
        $departmentId = $request->input('department_id');
        $searchFilters = function ($query) use ($search, $likeSearch, $departmentId) {
            $query
                ->when($search, fn ($q) => $q->where(function ($s) use ($likeSearch) {
                    $s->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch])
                        ->orWhereRaw("LOWER(employee_id) LIKE LOWER(?) ESCAPE '\\'", [$likeSearch]);
                }))
                ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId));
        };

        // Round 5 fix (Team 2 P2-16): both employee lists were unbounded
        // get() calls on every balances-page load. Capped at 500 rows
        // each, with the totals passed to the view so a truncated list
        // says so instead of silently showing a partial staff list.
        $activeQuery = Employee::where('is_active', true)
            ->when($managedDepartmentId !== null, fn ($q) => $q->where('department_id', $managedDepartmentId))
            ->when($user->isDepartmentManager() && $managedDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($isOwnRowScoped, fn ($q) => $q->where('id', $ownEmployeeId > 0 ? $ownEmployeeId : -1))
            ->when(true, $searchFilters)
            ->orderBy('name');
        $activeTotal = (clone $activeQuery)->count();
        $employees = (clone $activeQuery)->limit(500)->get();

        // P2-05: inactive (left) employees' balances were invisible -
        // the index listed active staff only, so a leaver's balances
        // could neither be seen nor audited. They are listed in a
        // SEPARATE, clearly labelled section below (read-only: store/
        // update still refuse inactive employees, so nothing here is
        // editable - the rows are history, not live entitlements).
        $inactiveQuery = Employee::where('is_active', false)
            ->when($managedDepartmentId !== null, fn ($q) => $q->where('department_id', $managedDepartmentId))
            ->when($user->isDepartmentManager() && $managedDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($isOwnRowScoped, fn ($q) => $q->where('id', $ownEmployeeId > 0 ? $ownEmployeeId : -1))
            ->when(true, $searchFilters)
            ->orderBy('name');
        $inactiveTotal = (clone $inactiveQuery)->count();
        $inactiveEmployees = (clone $inactiveQuery)->limit(500)->get();
        $inactiveRows = LeaveBalance::where('year', $year)
            ->whereIn('employee_id', $inactiveEmployees->pluck('id')->all())
            ->get()
            ->groupBy('employee_id')
            ->map(fn ($group) => $group->keyBy('type'));
        $inactiveBalances = [];
        foreach ($inactiveEmployees as $employee) {
            $inactiveBalances[$employee->id] = $inactiveRows->get($employee->id, collect());
        }

        // P1 Perf: the old code called LeaveBalance::forEmployee() per
        // employee - 3 firstOrCreate() writes EACH, on a GET. Now ONE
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

        // H-3: the department filter dropdown is scoped like the
        // rows - an own-row viewer only ever sees their own
        // department there, never the full department list.
        $departments = \App\Models\Department::orderBy('name')
            ->when($isOwnRowScoped && $ownDepartmentId !== null, fn ($q) => $q->where('id', $ownDepartmentId))
            ->when($isOwnRowScoped && $ownDepartmentId === null, fn ($q) => $q->whereRaw('1 = 0'))
            ->get();

        return view('leave-balances.index', [
            'employees' => $employees,
            'balances' => $balances,
            'inactiveEmployees' => $inactiveEmployees,
            'inactiveBalances' => $inactiveBalances,
            'activeTotal' => $activeTotal,
            'inactiveTotal' => $inactiveTotal,
            'year' => $year,
            'search' => $search,
            'departmentId' => $departmentId,
            'departments' => $departments,
        ]);
    }

    /**
     * Who is acting, resolved the same way as
     * EmployeeController::actorEmployeeId() (Master Report 7,
     * Technical P1-1): the linked users.employee_id first (fresh
     * DB read, not the hydrated model), else the employee record
     * whose email matches the login's email. A login with neither
     * a link nor a matching record gets 0 and owns nothing (fail
     * closed). Used only for the own-row scope in index() - it
     * never grants access by itself, the gate already ran.
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        return $email
            ? (int) (Employee::whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->value('id') ?? 0)
            : 0;
    }

    /**
     * Create a missing balance row (POST, from the index view when an
     * employee/type has no row yet). Entitlement is created, never
     * silently on a GET - see index().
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
        // HR Fix (Team A): 'entitled' must accept halves - the model
        // casts entitled/used to float (numeric(8,1)) and half-day
        // leaves consume 0.5, but 'integer' validation rejected 15.5.
        // Anything finer than 0.5 (e.g. 15.25) is still rejected.
        if (fmod((float) $data['entitled'] * 2, 1) !== 0.0) {
            return back()->withInput()->withErrors([
                'entitled' => 'Entitled days must be a whole or half day (e.g. 15 or 15.5).',
            ]);
        }

        // Round 3 (Team 1 P2): no entitlement for a deactivated employee.
        $targetEmployee = Employee::find($data['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive - leave entitlements cannot be set for them.',
            ]);
        }

        // Round 3 (Team 2 P2): the old firstOrCreate() raced - two
        // concurrent creates could both miss and one died on the unique
        // index. insertOrIgnore() is atomic against the unique index,
        // then the row is locked and updated inside this transaction,
        // so the entitled-vs-used guard below always sees the latest
        // `used` value.
        $existingBefore = LeaveBalance::where('employee_id', $data['employee_id'])
            ->where('year', $data['year'])->where('type', $data['type'])->first();
        try {
            $balance = DB::transaction(function () use ($data) {
                LeaveBalance::query()->insertOrIgnore([
                    'employee_id' => $data['employee_id'],
                    'year' => $data['year'],
                    'type' => $data['type'],
                    'entitled' => $data['entitled'],
                    'used' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $balance = LeaveBalance::where('employee_id', $data['employee_id'])
                    ->where('year', $data['year'])->where('type', $data['type'])
                    ->lockForUpdate()->firstOrFail();
                // Fix (Technical P1-10 / P2-04): entitled must never drop below days already
                // used - an existing row with used=10 could be lowered to entitled=5,
                // leaving a negative remaining balance. Refuse loudly with a
                // named error, do not clamp silently (see also
                // LeaveBalance::remaining(), which no longer clamps at 0).
                if ((float) $data['entitled'] < (float) $balance->used) {
                    throw new \InvalidArgumentException("Entitled days ({$data['entitled']}) cannot be below days already used ({$balance->used}) for this employee/type/year.");
                }
                if ((float) $balance->entitled !== (float) $data['entitled']) {
                    $balance->update(['entitled' => $data['entitled']]);
                }

                return $balance->fresh();
            });
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['entitled' => $e->getMessage()]);
        }
        if (! $existingBefore) {
            AuditLog::record('leave-balance.created', $balance, null, $balance->toArray());
        } elseif ((float) $existingBefore->entitled !== (float) $balance->entitled) {
            AuditLog::record('leave-balance.updated', $balance, $existingBefore->toArray(), $balance->toArray());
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
        // HR Fix (Team A): halves accepted - see store() above.
        if (fmod((float) $data['entitled'] * 2, 1) !== 0.0) {
            return back()->withInput()->withErrors([
                'entitled' => 'Entitled days must be a whole or half day (e.g. 15 or 15.5).',
            ]);
        }

        // Round 3 (Team 1 P2): no entitlement change for a deactivated
        // employee (same rule as store()).
        if ($leaveBalance->employee && ! $leaveBalance->employee->is_active) {
            return back()->withInput()->withErrors([
                'entitled' => 'This employee is inactive - leave entitlements cannot be changed for them.',
            ]);
        }

        // Round 3 (Team 2 P2): the entitled-vs-used guard now runs under
        // a row lock inside a transaction, like store() - a concurrent
        // approval cannot push `used` up between the check and the write.
        try {
            $old = null;
            $updated = DB::transaction(function () use ($leaveBalance, $data, &$old) {
                $row = LeaveBalance::where('id', $leaveBalance->id)->lockForUpdate()->firstOrFail();
                // Fix (Technical P1-10 / P2-04): same guard on update - entitled < used is refused.
                if ((float) $data['entitled'] < (float) $row->used) {
                    throw new \InvalidArgumentException("Entitled days ({$data['entitled']}) cannot be below days already used ({$row->used}) for this employee/type/year.");
                }
                $old = $row->toArray();
                $row->update(['entitled' => $data['entitled']]);

                return $row->fresh();
            });
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['entitled' => $e->getMessage()]);
        }

        AuditLog::record('leave-balance.updated', $updated, $old, $updated->toArray());

        return redirect()->route('leave-balances.index', ['year' => $leaveBalance->year])
            ->with('success', 'Entitlement updated.');
    }
}
