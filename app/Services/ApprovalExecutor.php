<?php

namespace App\Services;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeApproval;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/**
 * Maker-checker execution (Haroon, 2026-12-06, Phase 3): runs a
 * requested sensitive action when a second admin approves it.
 *
 * execute() returns null on success, or an error message when the
 * action refused at execution time — the request then stays
 * pending, so it can be retried after the cause is fixed (e.g. a
 * punch recorded after the request now blocks the delete). The
 * request itself is marked approved only after execute() returns
 * null (see ApprovalRequest::approveBy()).
 *
 * The execution reuses the exact code paths the old single-step
 * actions used (EmployeeDeletionService, OvertimeApprovalService,
 * the backup:restore command) — the guards and audits are the
 * same, only the trigger changed from "one admin clicks" to "a
 * second admin approves".
 */
class ApprovalExecutor
{
    /**
     * Run the approved action. Returns null on success, or an
     * error message when the action refused at execution time.
     *
     * M-6 (2026-12-07): execute() sirf null/error nahi batata -
     * $request->executionOutcome par 'applied' ya 'queued' bhi
     * likhta hai. Backup restore queue driver par sirf QUEUE
     * hota hai (Artisan::queue), apply nahi hota - queue worker
     * na chal raha ho to kuch bhi nahi hota, aur request phir
     * bhi approved mark ho jati hai. Is liye controller
     * 'Approved and applied' sirf 'applied' par likhta hai,
     * 'queued' par 'Approved - restore queued' likhta hai.
     * WHAT THIS IS NOT FOR: yeh queue worker ki sehat nahi
     * batata - sirf yeh ke kaam queue hua ya run ho gaya.
     */
    public function execute(ApprovalRequest $request, User $approver): ?string
    {
        return match ($request->action) {
            'employee.delete' => $this->executeEmployeeDelete($request, $approver),
            'backup.restore' => $this->executeBackupRestore($request, $approver),
            'overtime.approve' => $this->executeOvertimeApprove($request, $approver),
            default => 'Unknown action "'.$request->action.'" — nothing was executed.',
        };
    }

    protected function executeEmployeeDelete(ApprovalRequest $request, User $approver): ?string
    {
        $employee = Employee::find((int) ($request->payload['employee_id'] ?? 0));
        if (! $employee) {
            return 'The employee record no longer exists — nothing to delete.';
        }

        $error = EmployeeDeletionService::delete($employee, (int) $approver->id);
        if ($error === null) {
            $request->executionOutcome = 'applied';
        }

        return $error;
    }

    protected function executeBackupRestore(ApprovalRequest $request, User $approver): ?string
    {
        $name = basename((string) ($request->payload['file'] ?? ''));
        // D4 (2026-12-06): restore bhi 'backups' disk se check
        // karta hai — wahi folder jahan backup:database likhta hai
        // aur UI padhti hai (pehle local disk ka galat folder tha).
        if ($name === '' || ! Storage::disk('backups')->exists($name)) {
            return 'The backup file no longer exists — the restore cannot run.';
        }

        // Mirror BackupController::restore: synchronous when the
        // queue driver is sync, queued otherwise. The restore
        // command itself is the audit logger (backup.restored /
        // backup.restore_failed) — this method logs nothing on the
        // normal paths, only when the call itself throws.
        // M-6: sync run ho to outcome 'applied' hai; queue hua to
        // 'queued' - restore abhi hua NAHI hai, sirf queue mein
        // gaya hai, aur approveBy() ke baad controller wahi
        // batata hai (overclaim nahi karta).
        if (config('queue.default') === 'sync') {
            try {
                $exitCode = Artisan::call('backup:restore', ['file' => $name, '--force' => true]);
            } catch (\Throwable $e) {
                AuditLog::record('backup.restore_failed', null, null, [
                    'trigger' => 'restore approved in maker-checker queue',
                    'file' => $name,
                    'error' => $e->getMessage(),
                    'note' => 'Artisan call threw before the command could run/log — this is the only audit entry for this attempt.',
                ]);

                return 'Restore FAILED: '.$e->getMessage();
            }
            if ($exitCode !== 0) {
                return 'Restore FAILED (exit code '.$exitCode.'). The live database was not changed — check the logs.';
            }

            $request->executionOutcome = 'applied';

            return null;
        }

        try {
            Artisan::queue('backup:restore', ['file' => $name, '--force' => true]);
        } catch (\Throwable $e) {
            AuditLog::record('backup.restore_failed', null, null, [
                'trigger' => 'restore approved in maker-checker queue',
                'file' => $name,
                'error' => $e->getMessage(),
                'note' => 'Queue dispatch threw before the command could run/log — this is the only audit entry for this attempt.',
            ]);

            return 'Restore could not be queued: '.$e->getMessage();
        }

        $request->executionOutcome = 'queued';

        return null;
    }

    protected function executeOvertimeApprove(ApprovalRequest $request, User $approver): ?string
    {
        $entry = OvertimeApproval::find((int) ($request->payload['overtime_approval_id'] ?? 0));
        if (! $entry) {
            return 'The overtime entry no longer exists — nothing to approve.';
        }

        // Same self-decision rule as the controller: nobody approves
        // their own overtime entry — the approver here is the second
        // admin, so they must not be the entry's owner either.
        if (OvertimeApprovalService::actorEmployeeIdFor($approver) > 0
            && OvertimeApprovalService::actorEmployeeIdFor($approver) === (int) $entry->employee_id
        ) {
            return 'You cannot approve your own overtime entry — ask another admin or HR to decide it.';
        }

        $error = OvertimeApprovalService::approve($entry, (int) $approver->id);
        if ($error === null) {
            $request->executionOutcome = 'applied';
        }

        return $error;
    }
}
