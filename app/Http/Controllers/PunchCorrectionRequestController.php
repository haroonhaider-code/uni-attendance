<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\PunchCorrectionRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Punch Correction Requests (Round 5 P1 #17 — missed-punch flow).
 *
 * An employee whose fingerprint punch was missed requests a
 * correction (date + claimed In and/or Out time + reason). Admins
 * AND HR decide (HR Fix, Team A — Gate 'manage-punch-corrections').
 * Approving CREATES the missing punch(es) — punches stay
 * append-only, history is never edited or deleted. Nobody decides
 * their own request (self-decision block, same rule as leaves).
 * Every step is audit-logged.
 */
class PunchCorrectionRequestController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        // HR Fix (Team A): a decider (admin or HR) sees every request
        // so corrections can be found and decided; anyone else sees
        // only their own requests. (Routes + nav link already exist.)
        $canDecide = Gate::allows('manage-punch-corrections');
        $myEmployee = $user->employee;
        $status = $request->input('status');
        // Department Manager (2026-12-03): sees/decides ONLY their
        // own department's correction requests.
        $isDeptManager = $user->isDepartmentManager();
        $managedDepartmentId = $isDeptManager ? $user->managedDepartmentId() : null;

        $requests = PunchCorrectionRequest::with(['employee', 'decidedBy'])
            ->when(! $canDecide, function ($query) use ($myEmployee) {
                $query->where('employee_id', $myEmployee?->id ?? 0);
            })
            ->when($isDeptManager && $managedDepartmentId !== null, function ($query) use ($managedDepartmentId) {
                $query->whereHas('employee', fn ($q) => $q->where('department_id', $managedDepartmentId));
            })
            ->when($isDeptManager && $managedDepartmentId === null, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($status, function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->orderByDesc('date')
            ->paginate(20)
            ->withQueryString();

        return view('punch-corrections.index', [
            'requests' => $requests,
            'status' => $status,
            'canDecide' => $canDecide,
            'noLinkedEmployee' => ! $canDecide && ! $myEmployee,
        ]);
    }

    public function create()
    {
        $user = auth()->user();
        // HR Fix (Team A): a decider may file a correction for any
        // employee (same as admin); anyone else files only for self.
        $canDecide = Gate::allows('manage-punch-corrections');

        return view('punch-corrections.create', [
            'canDecide' => $canDecide,
            'myEmployee' => $user->employee,
            // Department manager files corrections only for their own
            // department's employees.
            'employees' => $canDecide
                ? ($user->isDepartmentManager()
                    ? Employee::where('department_id', $user->managedDepartmentId() ?? 0)->orderBy('name')->get()
                    : Employee::orderBy('name')->get())
                : collect(),
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $canDecide = Gate::allows('manage-punch-corrections');

        // Unlinked-user friendly error BEFORE validate(), same as
        // LeaveController::store() (Round 5) — validate() would fail
        // first on the empty employee_id.
        if (! $canDecide && ! $user->employee_id) {
            return back()->withInput()->withErrors([
                'employee_id' => 'Your account is not linked to any employee yet — ask an admin to link it first.',
            ]);
        }

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'date' => 'required|date|before_or_equal:today',
            'claimed_in' => 'nullable|date_format:H:i',
            'claimed_out' => 'nullable|date_format:H:i',
            'reason' => 'required|string|max:1000',
        ]);

        if (! $canDecide) {
            $data['employee_id'] = $user->employee_id;
        }

        // Department Manager (2026-12-03): may file a correction only
        // for an employee of their own department.
        if ($user->isDepartmentManager()) {
            $target = Employee::find($data['employee_id']);
            if (! $target || (int) $target->department_id !== (int) ($user->managedDepartmentId() ?? 0)) {
                abort(403, 'You can only file corrections for your own department.');
            }
        }

        if (empty($data['claimed_in']) && empty($data['claimed_out'])) {
            return back()->withInput()->withErrors([
                'claimed_in' => 'At least one claimed time is required — In time, Out time, or both.',
            ]);
        }

        if (! empty($data['claimed_in']) && ! empty($data['claimed_out'])
            && $data['claimed_out'] <= $data['claimed_in']) {
            // Fix (Review P1-05): a night-shift Out is the NEXT morning, so
            // Out <= In is normal for night shifts (e.g. In 22:00, Out
            // 06:00) — the old rule rejected every night-shift correction.
            // Only day-shift employees are held to Out > In on the same date.
            $target = Employee::find($data['employee_id']);
            $isNightShift = (bool) ($target?->shift?->is_night_shift ?? false);
            if (! $isNightShift) {
                return back()->withInput()->withErrors([
                    'claimed_out' => 'Out time must be after In time.',
                ]);
            }
        }

        // No duplicate pending request for the same employee + date.
        if (PunchCorrectionRequest::where('employee_id', $data['employee_id'])
            ->where('date', $data['date'])
            ->where('status', 'pending')
            ->exists()) {
            return back()->withInput()->withErrors([
                'date' => 'This employee already has a pending correction request for this date.',
            ]);
        }

        $data['status'] = 'pending';

        $correction = PunchCorrectionRequest::create($data);

        AuditLog::record('punch-correction.created', $correction, null, $correction->toArray());

        return redirect()->route('punch-corrections.index')
            ->with('success', 'Correction request submitted — an admin or HR will review it.');
    }

    /** Approve: create the claimed punch(es) that do not exist yet. */
    public function approve(Request $request, PunchCorrectionRequest $punchCorrection)
    {
        // HR Fix (Team A): HR decides corrections too — was
        // manage-employees (admin-only), so HR could never approve.
        Gate::authorize('manage-punch-corrections');
        $this->blockSelfDecision($punchCorrection);
        // Department scope: another department's request is a 403.
        $this->authorizeDepartmentScope($punchCorrection);

        if ($punchCorrection->status !== 'pending') {
            return back()->withErrors(['correction' => 'Only a pending request can be approved.']);
        }

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:1000',
        ]);

        $employee = $punchCorrection->employee;
        // Fix (Technical P1-7): punch creation + request decision were not
        // transactional — a failure halfway left punches created but the
        // request still pending (or vice versa). Both now land together.
        // Fix (Review P1-05): on a night shift an Out at/before the In time
        // belongs to the NEXT morning, so the Out punch is dated +1 day.
        $isNightShift = (bool) ($employee->shift?->is_night_shift ?? false);
        $nightOutNextDay = $isNightShift
            && ! empty($punchCorrection->claimed_in) && ! empty($punchCorrection->claimed_out)
            && $punchCorrection->claimed_out <= $punchCorrection->claimed_in;

        return DB::transaction(function () use ($punchCorrection, $employee, $nightOutNextDay, $data) {
        $created = [];
        foreach (['in' => $punchCorrection->claimed_in, 'out' => $punchCorrection->claimed_out] as $type => $time) {
            if (empty($time)) {
                continue;
            }
            $punchDate = $punchCorrection->date->toDateString();
            if ($type === 'out' && $nightOutNextDay) {
                $punchDate = Carbon::parse($punchDate)->addDay()->toDateString();
            }
            $punchTime = Carbon::parse($punchDate . ' ' . $time)->format('Y-m-d H:i:s');
            // Never create a duplicate punch for the same time + type.
            if (AttendancePunch::where('employee_id', $employee->employee_id)
                ->where('punch_time', $punchTime)
                ->where('punch_type', $type)
                ->exists()) {
                continue;
            }
            $punch = AttendancePunch::create([
                'employee_id' => $employee->employee_id,
                'punch_time' => $punchTime,
                'punch_type' => $type,
                // Same convention as the manual-punch form: there is no
                // 'manual' source value, so a correction punch is saved
                // as 'mobile' and never mistaken for a biometric punch.
                'source' => 'mobile',
                'device_serial' => null,
                'note' => 'Punch correction #' . $punchCorrection->id . ' approved by ' . auth()->user()->name,
            ]);
            AuditLog::record('punch.created', $punch, null, $punch->toArray());
            $created[] = $type . ' ' . $punchTime;
        }

        $old = $punchCorrection->toArray();
        $punchCorrection->update([
            'status' => 'approved',
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        AuditLog::record('punch-correction.approved', $punchCorrection, $old, $punchCorrection->fresh()->toArray());

        return redirect()->route('punch-corrections.index')
            ->with('success', 'Correction request approved.' . ($created ? ' Created punch(es): ' . implode(', ', $created) . '.' : ' (Claimed punches already existed — nothing new created.)'));
        });
    }

    /** Reject: decision note is mandatory, so the employee knows why. */
    public function reject(Request $request, PunchCorrectionRequest $punchCorrection)
    {
        // HR Fix (Team A): HR decides corrections too (see approve()).
        Gate::authorize('manage-punch-corrections');
        $this->blockSelfDecision($punchCorrection);
        // Department scope: another department's request is a 403.
        $this->authorizeDepartmentScope($punchCorrection);

        if ($punchCorrection->status !== 'pending') {
            return back()->withErrors(['correction' => 'Only a pending request can be rejected.']);
        }

        $data = $request->validate([
            'decision_note' => 'required|string|max:1000',
        ]);

        $old = $punchCorrection->toArray();
        $punchCorrection->update([
            'status' => 'rejected',
            'decided_by' => auth()->id(),
            'decided_at' => now(),
            'decision_note' => $data['decision_note'],
        ]);

        AuditLog::record('punch-correction.rejected', $punchCorrection, $old, $punchCorrection->fresh()->toArray());

        return redirect()->route('punch-corrections.index')
            ->with('success', 'Correction request rejected.');
    }

    /**
     * Department scope for correction decisions (approve / reject):
     * a department manager deciding another department's request
     * gets a 403. Admin and global HR are unscoped.
     */
    protected function authorizeDepartmentScope(PunchCorrectionRequest $punchCorrection): void
    {
        $user = auth()->user();
        if (! $user->isDepartmentManager()) {
            return;
        }

        $managed = $user->managedDepartmentId();
        if ($managed === null || (int) ($punchCorrection->employee?->department_id ?? 0) !== $managed) {
            abort(403, 'You can only decide correction requests of your own department.');
        }
    }

    /**
     * HR Fix (Team A): nobody approves or rejects their OWN correction
     * request — same self-decision rule as LeaveController.
     * Round 6: a self-decision is a 403, exactly like a
     * cross-department decision (authorizeDepartmentScope) — the old
     * redirect-with-error was inconsistent. There is no edit path
     * for a correction (no update route), so employee_id cannot be
     * rewritten after filing; the current-employee check is the
     * complete lock, including a decider who filed a request for
     * themselves. Aborts, returns nothing.
     */
    protected function blockSelfDecision(PunchCorrectionRequest $punchCorrection): void
    {
        if (auth()->user()->employee_id
            && (int) auth()->user()->employee_id === (int) $punchCorrection->employee_id) {
            abort(403, 'You cannot approve or reject your own correction request — ask another admin or HR to decide it.');
        }
    }
}
