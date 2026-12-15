<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\OvertimeApproval;
use App\Models\PunchCorrectionRequest;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Employee hard-delete (Haroon, 2026-12-06, Phase 3 - extracted
 * from EmployeeController::destroy so the maker-checker executor
 * runs the EXACT same delete, with the same guards, when a second
 * admin approves it).
 *
 * delete() returns null on success, or an error message when the
 * delete is refused (same messages the controller showed). The
 * caller turns the result into its redirect. The guards run twice
 * by design: once when the delete is REQUESTED (so a bad request
 * is refused up front) and once here at execution time (state may
 * have changed between request and approval - e.g. a punch was
 * recorded, or the last admin changed).
 *
 * The last-admin / last-super_admin counts here duplicate the
 * small queries in EmployeeController (which still needs them for
 * deactivation) - keep the two in step.
 */
class EmployeeDeletionService
{
    /**
     * Guards only - no writes. Runs when a delete is REQUESTED
     * (so a bad request is refused up front) and again inside
     * delete() at execution time (state may have changed between
     * request and approval). Returns null when the delete may go
     * ahead, or an error message when it is refused.
     */
    public static function check(Employee $employee, int $actorUserId): ?string
    {
        // Never delete your own record, and never delete the last
        // admin/super_admin - the system must always have one admin.
        if ($employee->user && (int) $employee->user->id === $actorUserId) {
            return 'You cannot delete your own record.';
        }
        if ((in_array($employee->role, ['admin', 'super_admin'], true)
            || ($employee->user && in_array($employee->user->role, ['admin', 'super_admin'], true)))
            && self::countEffectiveAdmins() <= 1
        ) {
            return 'The last admin cannot be deleted - make someone else an admin first.';
        }
        if (($employee->role === 'super_admin'
            || ($employee->user && $employee->user->role === 'super_admin'))
            && self::countEffectiveSuperAdmins() <= 1
        ) {
            return 'The last super_admin cannot be deleted - make someone else a super_admin first.';
        }

        // NEVER hard-delete an employee who has history - deactivate
        // instead (is_active = false); the record stays for reports.
        if ($employee->punches()->exists() || $employee->leaves()->exists()) {
            return 'This employee has punch/leave history - hard-delete is not possible. Deactivate the employee first (is_active = false).';
        }
        if (PunchCorrectionRequest::where('employee_id', $employee->id)->where('status', 'pending')->exists()) {
            return 'This employee has a pending punch-correction request - decide it (approve/reject) first, or deactivate the employee instead of deleting.';
        }
        if (LeaveBalance::where('employee_id', $employee->id)->exists()) {
            return 'This employee has leave-balance history - hard-delete is not possible. Deactivate the employee first (is_active = false).';
        }
        if (OvertimeApproval::where('employee_id', $employee->id)->exists()) {
            return 'This employee has overtime history - hard-delete is not possible. Deactivate the employee first (is_active = false).';
        }
        if (ShiftChangeRequest::where('employee_id', $employee->id)->exists()) {
            return 'This employee has shift-change history - hard-delete is not possible. Deactivate the employee first (is_active = false).';
        }

        return null;
    }

    public static function delete(Employee $employee, int $actorUserId): ?string
    {
        if (($error = self::check($employee, $actorUserId)) !== null) {
            return $error;
        }

        $old = $employee->toArray();
        $photoPath = $employee->photo_path;
        $linkedPhotoPath = $employee->user?->photo_path;

        try {
            $error = DB::transaction(function () use ($employee, $old, $photoPath, $actorUserId) {
                // Re-check inside the transaction: a concurrent
                // delete that landed first must be visible here.
                if ((in_array($employee->role, ['admin', 'super_admin'], true)
                    || ($employee->user && in_array($employee->user->role, ['admin', 'super_admin'], true)))
                    && self::countEffectiveAdmins() <= 1
                ) {
                    return 'The last admin cannot be deleted - make someone else an admin first.';
                }
                if (($employee->role === 'super_admin'
                    || ($employee->user && $employee->user->role === 'super_admin'))
                    && self::countEffectiveSuperAdmins() <= 1
                ) {
                    return 'The last super_admin cannot be deleted - make someone else a super_admin first.';
                }

                // Demote the linked login first, so no orphan admin
                // login survives without its employee record.
                $linked = $employee->user;
                if ($linked && $linked->role !== 'employee') {
                    $linked->role = 'employee';
                    $linked->save();
                }
                if ($linked && $linked->photo_path === $photoPath) {
                    $linked->photo_path = null;
                    $linked->save();
                }
                // Team 7 adversarial (2026-12-15): employee delete
                // ke baad linked login unlinked reh jata hai - us ki
                // purani sessions maren, warna woh session email-
                // fallback se kisi aur record ki owner ban sakti hai.
                if ($linked) {
                    DB::table('sessions')->where('user_id', $linked->id)->delete();
                }
                $employee->delete();

                AuditLog::record('employee.deleted', $employee, $old, null);

                return null;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return 'This employee has punch/leave/balance/overtime/shift-change history - hard-delete is not possible. Deactivate the employee first (is_active = false).';
        }

        if ($error !== null) {
            return $error;
        }

        // Delete the photo file(s) after the transaction commits, so
        // a deleted employee's photo never stays on disk (publicly
        // reachable) forever.
        if (! $employee->exists) {
            foreach (array_unique(array_filter([$photoPath, $linkedPhotoPath])) as $stale) {
                ProfilePhotoService::delete($stale);
            }
        }

        return null;
    }

    /** DISTINCT effective super_admin holders (Employee.role OR users.role, linked or unlinked). */
    public static function countEffectiveSuperAdmins(): int
    {
        $employeeIds = Employee::where('role', 'super_admin')->pluck('id');
        $userEmployeeIds = User::where('role', 'super_admin')->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedSuperAdminUsers = User::where('role', 'super_admin')->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedSuperAdminUsers;
    }

    /** DISTINCT effective admin/super_admin holders (same union logic). */
    public static function countEffectiveAdmins(): int
    {
        $employeeIds = Employee::whereIn('role', ['admin', 'super_admin'])->pluck('id');
        $userEmployeeIds = User::whereIn('role', ['admin', 'super_admin'])->whereNotNull('employee_id')->pluck('employee_id');
        $unlinkedAdminUsers = User::whereIn('role', ['admin', 'super_admin'])->whereNull('employee_id')->count();

        return $employeeIds->merge($userEmployeeIds)->unique()->count() + $unlinkedAdminUsers;
    }
}
