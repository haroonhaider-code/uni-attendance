<?php

namespace App\Services;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeApproval;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Overtime approval (Haroon, 2026-12-06, Phase 3 — extracted from
 * OvertimeApprovalController::approve so the maker-checker executor
 * runs the EXACT same approval, with the same re-checks, when a
 * second admin approves it).
 *
 * approve() returns null on success, or an error message when the
 * entry cannot be approved (already decided, employee inactive,
 * stay cannot be verified, minutes exceed the actual stay). The
 * caller turns the result into its redirect. The pending / active /
 * cap checks run inside ONE transaction behind a row lock, exactly
 * as the controller did — a punch recorded between request and
 * approval is visible here, so a stale approval can never land.
 */
class OvertimeApprovalService
{
    public static function approve(OvertimeApproval $overtimeApproval, int $deciderUserId): ?string
    {
        if (! $overtimeApproval->isPending()) {
            return 'Only a pending overtime entry can be approved.';
        }

        return DB::transaction(function () use ($overtimeApproval, $deciderUserId) {
            $locked = OvertimeApproval::where('id', $overtimeApproval->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                return 'Only a pending overtime entry can be approved — this entry was already decided.';
            }
            $employee = Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
            if (! $employee || ! $employee->is_active) {
                return 'This employee is inactive — the overtime entry cannot be approved.';
            }
            $rawMinutes = self::rawAfterShiftMinutes($employee, $locked->date->toDateString());
            if ($rawMinutes === null) {
                return 'Overtime cannot be verified — the employee has no shift end time.';
            }
            if ((int) $locked->minutes > $rawMinutes) {
                return "Overtime exceeds the actual stay: this employee stayed {$rawMinutes} minute(s) after shift end on {$locked->date->toDateString()}, but {$locked->minutes} minute(s) were recorded.";
            }

            $old = $locked->toArray();
            // 'status' / decided_* are NOT mass-assignable — explicit
            // assignment on the LOCKED row.
            $locked->status = 'approved';
            $locked->decided_by = $deciderUserId;
            $locked->decided_at = now();
            $locked->save();

            AuditLog::record('overtime.approved', $overtimeApproval, $old, $locked->fresh()->toArray());

            return null;
        });
    }

    /**
     * Who is acting, resolved the same way as
     * LeaveController::actorEmployeeId() (Master Report 7,
     * Technical P1-1): the linked users.employee_id first (fresh
     * DB read, not the hydrated model), else the employee record
     * whose email matches the login's email. A login with neither
     * a link nor a matching record gets 0 and owns nothing (fail
     * closed). Used for the self-decision check at approval time.
     */
    public static function actorEmployeeIdFor(User $user): int
    {
        $linked = (int) (DB::table('users')->where('id', $user->id)->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = $user->email;

        return $email
            ? (int) (Employee::whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->value('id') ?? 0)
            : 0;
    }

    /**
     * The employee's ACTUAL after-shift stay on $date, in minutes,
     * from their punches — the cap store() validates claimed
     * minutes against. The last 'out' punch on the day (a pre-noon
     * Out the next morning belongs to a night shift's day) minus
     * the shift's end_time; 0 when the employee left on time or
     * early, or never checked out. Returns null when the stay
     * cannot be verified at all (no shift, or no end_time on the
     * shift). Off day (Weekend Work): the cap is the whole day's
     * effective worked minutes.
     */
    public static function rawAfterShiftMinutes(Employee $employee, string $date): ?int
    {
        if (WorkSchedule::isOffDay($employee, $date)) {
            return WorkSchedule::weekendWorkMinutes($employee, $date);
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
