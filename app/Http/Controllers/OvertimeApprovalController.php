<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Overtime approvals (Payroll Export, Haroon 2026-12-04).
 *
 * Admin/HR record OT entries for any employee and then approve or
 * reject them; a plain employee (or DM / IT) may FILE their own OT
 * entry only (file-overtime gate — store() forces employee_id to
 * the filer's own record and 403s any other employee). Only
 * APPROVED entries count in the payroll export — a pending or
 * rejected entry never adds hours. Approve/reject stay Admin/HR
 * only (manage-overtime) and nobody ever decides their own entry
 * (blockSelfDecision).
 */
class OvertimeApprovalController extends Controller
{
    public function index(Request $request)
    {
        // Role Testing fix: any active login may OPEN this page —
        // Admin/HR (manage-overtime) see every entry, everyone else
        // (file-overtime) sees only their OWN entries. Approve/reject
        // stay manage-overtime only (see approve()/reject()).
        $isManager = Gate::allows('manage-overtime');
        if (! $isManager && ! Gate::allows('file-overtime')) {
            abort(403);
        }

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
            // A non-manager sees only their own entries — the gate
            // alone must never show another employee's OT. An
            // unlinked login (actor id 0) matches nothing (fail
            // closed) instead of seeing the whole list.
            ->when(! $isManager, fn ($q) => $q->where('employee_id', $this->actorEmployeeId()))
            ->orderBy('date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        // The record form's employee dropdown: Admin/HR pick any
        // active employee; a self-filer gets only their own record
        // (or an empty list when their login is not linked — the
        // view then shows "ask an admin to link it" instead of a
        // dropdown that can never submit).
        $employees = $isManager
            ? Employee::where('is_active', true)->orderBy('name')->get()
            : Employee::where('id', $this->actorEmployeeId())->where('is_active', true)->orderBy('name')->get();

        return view('overtime-approvals.index', [
            'month' => $month,
            'status' => $status,
            'approvals' => $approvals,
            'employees' => $employees,
        ]);
    }

    public function store(Request $request)
    {
        // Role Testing fix: Admin/HR (manage-overtime) file for any
        // employee; anyone else (file-overtime) files ONLY for
        // themselves — the employee_id check below enforces it.
        $isManager = Gate::allows('manage-overtime');
        if (! $isManager && ! Gate::allows('file-overtime')) {
            abort(403);
        }

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'date' => [
                'required', 'date', 'before_or_equal:today',
                // One LIVE OT record per employee per day — a second
                // entry for the same day is a duplicate, not a second
                // OT block. Master Report 8 P1-6: the DB unique is
                // partial (pending + approved only, migration
                // 2026_12_04_000010), so this rule scopes to the same
                // live statuses — a REJECTED entry never blocks a
                // fresh filing for the same day.
                Rule::unique('overtime_approvals')->where(fn ($q) => $q->where('employee_id', $request->input('employee_id'))->whereIn('status', ['pending', 'approved'])),
            ],
            'minutes' => ['required', 'integer', 'min:1', 'max:720'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'date.unique' => 'An overtime entry for this employee on this date already exists.',
        ]);

        // Master Report 8 P2: an OT entry for an inactive (left)
        // employee is refused — the index dropdown only lists active
        // employees, but a crafted request could still file one.
        $targetEmployee = Employee::find((int) $validated['employee_id']);
        if (! $targetEmployee || ! $targetEmployee->is_active) {
            return back()->withInput()->withErrors([
                'employee_id' => 'This employee is inactive — overtime cannot be recorded for them.',
            ]);
        }

        // Role Testing fix (self-filing): a non-manager files ONLY
        // their own OT. An unlinked login owns nothing (fail closed);
        // filing for any other employee is a 403, not a silent
        // re-scope — the filer must see the refusal, not a mystery
        // entry under someone else's name.
        if (! $isManager) {
            $actorId = $this->actorEmployeeId();
            if ($actorId <= 0) {
                return back()->withInput()->withErrors([
                    'employee_id' => 'Your login is not linked to an employee record — ask an admin to link it before filing overtime.',
                ]);
            }
            if ($actorId !== (int) $validated['employee_id']) {
                abort(403, 'You can only file overtime for yourself.');
            }
        }

        // Master Report 8 P1: an ADMIN/HR user never records overtime
        // for themselves — an admin/HR recording their own OT would be
        // the first step of approving it themselves. Another
        // admin/HR may record it for them (approve() still 403s the
        // owner — see blockSelfDecision()). This block is manager-only:
        // a plain employee filing their OWN entry is the self-filing
        // above, not this refusal.
        if ($isManager && $this->actorEmployeeId() > 0 && $this->actorEmployeeId() === (int) $validated['employee_id']) {
            return back()->withInput()->withErrors([
                'employee_id' => 'You cannot record overtime for yourself — ask another admin or HR to record it.',
            ]);
        }

        // Master Report 8 P1: minutes are capped by the employee's
        // ACTUAL after-shift stay that day (punches), never by the
        // number typed in. A claim above the real stay is refused
        // outright — ReportController already counts only approved
        // OT, so an inflated approved entry would have paid hours
        // nobody worked.
        $rawMinutes = $this->rawAfterShiftMinutes($targetEmployee, $validated['date']);
        // Round 8 fix (Panel): rawAfterShiftMinutes() returns null
        // when the stay cannot be verified at all (no shift, or no
        // end_time on the shift) — the old code then skipped the cap
        // entirely, so an employee with no shift could record up to
        // the 720-minute form max with zero punches. No cap is ever
        // invented: without a verifiable after-shift stay the entry
        // is refused outright.
        if ($rawMinutes === null) {
            return back()->withInput()->withErrors([
                'minutes' => 'overtime cannot be verified - employee has no shift end time',
            ]);
        }
        if ((int) $validated['minutes'] > $rawMinutes) {
            return back()->withInput()->withErrors([
                'minutes' => "Overtime exceeds the actual stay: this employee stayed {$rawMinutes} minute(s) after shift end on {$validated['date']} (last check-out punch), but {$validated['minutes']} minute(s) were entered. Record the missing punch (or a correction) first, then record overtime.",
            ]);
        }

        // Master Report 8 P1-10: the create can still race the
        // Rule::unique check above (two filings at once) — a 23xxx
        // violation is a friendly duplicate error, never a 500.
        try {
            $approval = OvertimeApproval::create([
                'employee_id' => $validated['employee_id'],
                'date' => $validated['date'],
                'minutes' => $validated['minutes'],
                'note' => $validated['note'] ?? null,
            ]);
            // 'status' is NOT mass-assignable (OvertimeApproval::
            // $fillable, Master Report 8 P1-23) — set it explicitly
            // after create() (the DB default is 'pending' too, but
            // the explicit assignment is the auditable intent).
            $approval->status = 'pending';
            $approval->save();
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return back()->withInput()->withErrors([
                    'date' => 'An overtime entry for this employee on this date already exists.',
                ]);
            }
            throw $e;
        }

        AuditLog::record('overtime.created', $approval, null, $approval->toArray());

        return redirect()->route('overtime-approvals.index', ['month' => Carbon::parse($validated['date'])->format('Y-m')])
            ->with('success', 'Overtime entry recorded as pending — approve it for the hours to count in payroll.');
    }

    public function approve(OvertimeApproval $overtimeApproval)
    {
        Gate::authorize('manage-overtime');
        $this->blockSelfDecision($overtimeApproval);

        if (! $overtimeApproval->isPending()) {
            return back()->with('error', 'Only a pending overtime entry can be approved.');
        }

        // Master Report 8 P1-10: decide in ONE transaction behind a
        // row lock, and re-check everything inside it — pending
        // status, the employee still being active, and the minutes
        // cap against the ACTUAL after-shift stay (punches may have
        // changed since the entry was recorded).
        return DB::transaction(function () use ($overtimeApproval) {
            $locked = OvertimeApproval::where('id', $overtimeApproval->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                return back()->with('error', 'Only a pending overtime entry can be approved — this entry was already decided.');
            }
            $employee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
            if (! $employee || ! $employee->is_active) {
                return back()->with('error', 'This employee is inactive — the overtime entry cannot be approved.');
            }
            $rawMinutes = $this->rawAfterShiftMinutes($employee, $locked->date->toDateString());
            if ($rawMinutes === null) {
                return back()->with('error', 'Overtime cannot be verified — the employee has no shift end time.');
            }
            if ((int) $locked->minutes > $rawMinutes) {
                return back()->with('error', "Overtime exceeds the actual stay: this employee stayed {$rawMinutes} minute(s) after shift end on {$locked->date->toDateString()}, but {$locked->minutes} minute(s) were recorded.");
            }

            $old = $locked->toArray();
            // 'status' / decided_* are NOT mass-assignable — explicit
            // assignment on the LOCKED row.
            $locked->status = 'approved';
            $locked->decided_by = auth()->id();
            $locked->decided_at = now();
            $locked->save();

            AuditLog::record('overtime.approved', $overtimeApproval, $old, $locked->fresh()->toArray());

            return back()->with('success', 'Overtime approved — the hours now count in the payroll export.');
        });
    }

    public function reject(Request $request, OvertimeApproval $overtimeApproval)
    {
        Gate::authorize('manage-overtime');
        $this->blockSelfDecision($overtimeApproval);

        if (! $overtimeApproval->isPending()) {
            return back()->with('error', 'Only a pending overtime entry can be rejected.');
        }

        $validated = $request->validate([
            'decision_note' => ['required', 'string', 'max:500'],
        ]);

        // Master Report 10 P1-1: rejection must ALWAYS be possible.
        // The old code re-validated the minutes cap + employee-active
        // check here (same as approve()), so a pending entry whose
        // employee had since been deactivated, or whose recorded
        // minutes no longer matched the punches, could be neither
        // approved NOR rejected — undecidable forever — while the
        // pending row still blocked any re-filing for that date.
        // Rejecting records that the entry does NOT count; it needs
        // no verifiable stay and no active employee. The cap/active
        // checks live in store() and approve() only. The transaction
        // + row lock + pending re-check stay: a decision racing
        // another decision must still see the locked row's truth.
        return DB::transaction(function () use ($overtimeApproval, $validated) {
            $locked = OvertimeApproval::where('id', $overtimeApproval->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                return back()->with('error', 'Only a pending overtime entry can be rejected — this entry was already decided.');
            }

            $old = $locked->toArray();
            // 'status' / decided_* are NOT mass-assignable — explicit
            // assignment on the LOCKED row.
            $locked->status = 'rejected';
            $locked->decision_note = $validated['decision_note'];
            $locked->decided_by = auth()->id();
            $locked->decided_at = now();
            $locked->save();

            AuditLog::record('overtime.rejected', $overtimeApproval, $old, $locked->fresh()->toArray());

            return back()->with('success', 'Overtime rejected — the hours do not count in payroll.');
        });
    }

    /**
     * Master Report 8 P1: nobody approves or rejects their OWN
     * overtime entry — same self-decision rule as
     * LeaveController::blockSelfDecision(). The row's employee_id
     * is compared against the actor's resolved employee id
     * (linked users.employee_id, else the email-matched record).
     * A 403, exactly like a cross-department decision.
     */
    protected function blockSelfDecision(OvertimeApproval $overtimeApproval): void
    {
        $actorEmployeeId = $this->actorEmployeeId();
        if ($actorEmployeeId > 0 && $actorEmployeeId === (int) $overtimeApproval->employee_id) {
            abort(403, 'You cannot approve or reject your own overtime entry — ask another admin or HR to decide it.');
        }
    }

    /**
     * Who is acting, resolved the same way as
     * LeaveController::actorEmployeeId() (Master Report 7,
     * Technical P1-1): the linked users.employee_id first (fresh
     * DB read, not the hydrated model), else the employee record
     * whose email matches the login's email. A login with neither
     * a link nor a matching record gets 0 and owns nothing (fail
     * closed).
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        // Full-function audit 2026-12-05: email fallback is
        // case-insensitive (LOWER(TRIM())) — isLeaveOwner() already
        // compares this way; a login whose email case differs from
        // the employee email resolved as owner in destroy() but as
        // nobody here (show/edit/approve/scope), a 403 for the owner.
        return $email
            ? (int) (Employee::whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->value('id') ?? 0)
            : 0;
    }

    /**
     * Master Report 8 P1: the employee's ACTUAL after-shift stay
     * on $date, in minutes, from their punches — the cap store()
     * validates claimed minutes against. The last 'out' punch on
     * the day (a pre-noon Out the next morning belongs to a night
     * shift's day, same rule as ReportController::nightShiftDayKey())
     * minus the shift's end_time; 0 when the employee left on time
     * or early, or never checked out. Returns null when the stay
     * cannot be verified at all (no shift, or no end_time on the
     * shift) — then there is no honest cap to enforce and store()
     * refuses the entry outright instead of inventing one (Round 8
     * fix: the old code skipped the cap entirely when null).
     *
     * Schedule (2026-12-05): an OFF day has no "after shift" —
     * the WHOLE day is Weekend Work, so the cap is the effective
     * minutes actually worked that day (WorkSchedule::
     * weekendWorkMinutes), not minutes after end_time. A Saturday
     * 09:00–17:00 shift is 480 minutes of OT, not 0.
     */
    protected function rawAfterShiftMinutes(Employee $employee, string $date): ?int
    {
        // Off day (Weekend Work): the cap is the whole day's
        // effective worked minutes — no shift end_time needed.
        if (\App\Services\WorkSchedule::isOffDay($employee, $date)) {
            return \App\Services\WorkSchedule::weekendWorkMinutes($employee, $date);
        }

        $shift = $employee->shift;
        if (! $shift || empty($shift->end_time)) {
            return null;
        }

        $day = Carbon::parse($date)->startOfDay();
        $windowEnd = $shift->is_night_shift
            ? $day->copy()->addDay()->setTime(12, 0, 0)
            : $day->copy()->endOfDay();

        $lastOut = AttendancePunch::where('employee_id', $employee->employee_id)
            ->where('punch_type', 'out')
            ->whereBetween('punch_time', [$day->copy()->startOfDay(), $windowEnd])
            ->orderByDesc('punch_time')
            ->first();
        if (! $lastOut) {
            return 0;
        }

        $endAt = $day->copy()->setTimeFromTimeString($shift->end_time);
        if ($shift->is_night_shift) {
            $endAt->addDay();
        }
        $outAt = Carbon::parse($lastOut->punch_time);

        return $outAt->gt($endAt) ? $endAt->diffInMinutes($outAt) : 0;
    }
}
