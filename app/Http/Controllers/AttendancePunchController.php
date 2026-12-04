<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class AttendancePunchController extends Controller
{
    public function index(Request $request)
    {
        // Fix (Technical P1-5): the month filter was substr()'d straight
        // into whereYear/whereMonth — a bad ?month= (e.g. 'abc') silently
        // filtered everything out (or worse). Validate first: a bad filter
        // redirects back with an error instead of a wrong/empty list.
        $request->validate([
            'employee_id' => 'nullable|string|max:50',
            'date' => 'nullable|date',
            'month' => 'nullable|date_format:Y-m',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);

        $employeeId = $request->input('employee_id');
        $date = $request->input('date');
        $month = $request->input('month');
        $from = $request->input('from');
        $to = $request->input('to');

        // Non-admin, non-HR (employee / IT) is FORCED to their own
        // employee code, whatever the request asked for. HR sees all
        // punches (their job); IT sees only their own, like an
        // employee. Unlinked account: empty list + notice.
        $user = auth()->user();
        $noLinkedEmployee = false;
        // Department Manager (2026-12-03): punches of ONLY their own
        // department (by employee code). Unlinked manager (no
        // department) sees nothing — never all departments.
        $deptEmployeeCodes = null;
        if ($user->isDepartmentManager()) {
            $managed = $user->managedDepartmentId();
            $deptEmployeeCodes = $managed !== null
                ? Employee::where('department_id', $managed)->pluck('employee_id')->all()
                : [];
        }
        if (! $user->isAdmin() && ! $user->isHr() && ! $user->isDepartmentManager()) {
            $myEmployee = $user->employee;
            if ($myEmployee) {
                $employeeId = $myEmployee->employee_id;
            } else {
                $noLinkedEmployee = true;
                $employeeId = '__no_linked_employee__';
            }
        } elseif ($user->isAdmin() && ! $employeeId && ! $date && ! $month && ! $from && ! $to) {
            // Admin default filter: the logged-in user's own employee code
            // when no filter was given and the account is linked
            // (Panel Round 1, P3 #1).
            // P0 #1: this default used to apply to HR too, so an HR
            // user opening Punches saw ONLY their own punches until
            // they cleared the filter. HR now gets NO default filter —
            // all punches, with the employee filter shown (see
            // punches/index.blade.php) so HR can narrow down.
            $employeeId = $user->employee?->employee_id;
        }

        $punches = AttendancePunch::with(['employee', 'employee.shift'])
            ->when($deptEmployeeCodes !== null, function ($query) use ($deptEmployeeCodes) {
                $query->whereIn('employee_id', $deptEmployeeCodes);
            })
            ->when($employeeId, function ($query) use ($employeeId) {
                // Exact match: '704' must NOT match '7044'.
                $query->where('employee_id', $employeeId);
            })
            ->when($date, function ($query) use ($date) {
                $query->whereDate('punch_time', $date);
            })
            ->when($month, function ($query) use ($month) {
                $query->whereYear('punch_time', substr($month, 0, 4))
                    ->whereMonth('punch_time', substr($month, 5, 2));
            })
            ->when($from, function ($query) use ($from) {
                $query->whereDate('punch_time', '>=', $from);
            })
            ->when($to, function ($query) use ($to) {
                $query->whereDate('punch_time', '<=', $to);
            })
            ->orderByDesc('punch_time')
            ->paginate(50)
            ->withQueryString();

        return view('punches.index', [
            'punches' => $punches,
            'employee_id' => $noLinkedEmployee ? null : $employeeId,
            'date' => $date,
            'month' => $month,
            'from' => $from,
            'to' => $to,
            'noLinkedEmployee' => $noLinkedEmployee,
            // Default shift for the Late/Early badge when a punch's
            // employee has no shift of their own (Employee fix
            // 2026-12-03 — the view prefers employee->shift).
            'shift' => Shift::first(),
            // Department manager's filter dropdown lists ONLY their
            // own department's employees (no staff-list leak).
            'employees' => ($user->isDepartmentManager()
                ? Employee::where('department_id', $user->managedDepartmentId() ?? 0)
                : Employee::query())->orderBy('name')->get(['employee_id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        // Manual punch is an HR correction — admin or HR (HR Fix,
        // Team A: Gate 'manage-punches'). Was manage-employees
        // (admin-only), so HR could not record a correction punch.
        Gate::authorize('manage-punches');

        $data = $request->validate([
            'employee_id' => 'required|string|max:50|exists:employees,employee_id',
            // Fix (Technical P1-8): no future punches — a manual punch must
            // never be dated ahead of now.
            'punch_time' => 'required|date|before_or_equal:now',
            'punch_type' => 'required|in:in,out',
            'note' => 'nullable|string|max:255',
        ]);

        // Fix (Technical P1-8): the employee must be ACTIVE — a manual punch
        // for a deactivated (left) employee must not be recorded.
        $targetEmployee = Employee::where('employee_id', $data['employee_id'])->first();
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive (or does not exist) — a manual punch cannot be recorded for them.',
            ]);
        }

        // Fix (Technical P1-8): an Out punch must come AFTER the last In
        // punch — an Out with no preceding In (or before the last In) is
        // an impossible sequence and is refused, not stored.
        if ($data['punch_type'] === 'out') {
            $lastIn = AttendancePunch::where('employee_id', $data['employee_id'])
                ->where('punch_type', 'in')
                ->where('punch_time', '<', $data['punch_time'])
                ->orderByDesc('punch_time')
                ->first();
            if (! $lastIn) {
                return back()->withInput()->withErrors([
                    'punch_time' => 'No In punch exists before this Out time — record the In punch first.',
                ]);
            }
        }

        // Normalise to 'Y-m-d H:i:s' BEFORE the duplicate check and the
        // insert. The form sends datetime-local as '2026-12-03T09:00' but the
        // DB stores '2026-12-03 09:00:00'; on SQLite (laptop testing) the
        // raw string never equals the stored value, so the duplicate check
        // below would silently miss. The DB unique index can't save it
        // either: device_serial is NULL for manual punches and NULLs are
        // distinct in unique indexes, so the same punch would be saved twice.
        $data['punch_time'] = Carbon::parse($data['punch_time'])->format('Y-m-d H:i:s');

        // Round 3 (Team 2 P2): the source enum now has a real 'manual'
        // value (migration 210100) — an HR-correction punch is saved as
        // 'manual', never as 'mobile' and never mistaken for a biometric
        // (fingerprint) punch. The correction reason goes in `note`.
        // Punches stay append-only: no edit/delete routes — a wrong entry
        // is corrected by a new, audited entry, never by editing history.
        $data['source'] = 'manual';
        $data['device_serial'] = null;
        // HR Fix (Team A): label the punch clearly as an HR correction
        // in `note`. The source is 'manual' (migration 210100) — never
        // 'biometric'; the note is what carries the reason the HR user
        // typed.
        $data['note'] = 'HR correction: ' . ($data['note'] ?? 'Manual punch recorded by HR/admin.');

        $exists = AttendancePunch::where('employee_id', $data['employee_id'])
            ->where('punch_time', $data['punch_time'])
            ->where('punch_type', $data['punch_type'])
            ->exists();

        if ($exists) {
            return back()->withErrors(['punch_time' => 'This employee already has a punch at this time.']);
        }

        // P2-02: the exists() check above is check-then-act — a
        // concurrent duplicate (same employee/time/type) hits the DB
        // unique index and used to surface as a raw 500 QueryException.
        // Catch the integrity violation (SQLSTATE class 23) and show
        // the same friendly "already exists" error instead.
        try {
            $punch = AttendancePunch::create($data);
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'punch_time' => 'This employee already has a punch at this time.',
                ]);
            }
            throw $e;
        }

        AuditLog::record('punch.created', $punch, null, $punch->toArray());

        return redirect()->route('punches.index')
            ->with('success', 'Punch saved.');
    }
}
