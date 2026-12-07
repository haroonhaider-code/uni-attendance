<?php

namespace App\Console\Commands;

use App\Http\Controllers\ShiftChangeRequestController;
use App\Models\AuditLog;
use App\Models\ShiftChangeRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Apply due shift changes (Haroon, 2026-12-04).
 *
 * A shift change approved for a FUTURE effective date must change
 * the employee's shift ON that date - not at approval time (too
 * early: attendance would be judged against the new shift before
 * it starts) and not never (the request would stay approved but
 * unapplied forever). This command runs daily at 00:05 (see
 * routes/console.php) and applies every approved, unapplied
 * request whose effective_from is today or past.
 *
 * Each application runs in its own transaction behind locks on
 * the request and employee rows, re-checks that the employee is
 * still active and not already on the requested shift, and writes
 * an audit entry ('shift-change.applied') recording old -> new -
 * the same applyShift() the final approval uses when the date is
 * already due, so the two paths can never drift apart. A failure
 * on one request is logged and skipped, never stops the rest.
 */
class ApplyDueShiftChanges extends Command
{
    protected $signature = 'shift-changes:apply-due';

    protected $description = 'Apply approved shift changes whose effective date is due (daily at 00:05).';

    public function handle(): int
    {
        $due = ShiftChangeRequest::where('status', 'approved')
            ->whereNull('applied_at')
            ->whereDate('effective_from', '<=', Carbon::today())
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get();

        $applied = 0;
        $skipped = 0;

        foreach ($due as $change) {
            try {
                DB::transaction(function () use ($change) {
                    $locked = ShiftChangeRequest::where('id', $change->id)->lockForUpdate()->firstOrFail();
                    if ($locked->status !== 'approved' || $locked->applied_at !== null) {
                        return;
                    }

                    $employee = \App\Models\Employee::where('id', $locked->employee_id)->lockForUpdate()->first();
                    if (! $employee || ! $employee->is_active) {
                        $this->warn("Shift change #{$locked->id}: employee inactive or missing - skipped.");
                        return;
                    }
                    // Master Report 8 P0: the target shift may have
                    // been deleted since approval (to_shift_id is
                    // nullOnDelete) - NEVER cast NULL to 0, NEVER set
                    // the employee's shift to 0, NEVER mark the
                    // request applied. Skip with an audit entry; a
                    // human re-files against a live shift.
                    if ($locked->to_shift_id === null || (int) $locked->to_shift_id <= 0) {
                        AuditLog::record('shift-change.apply_skipped', $locked, $locked->toArray(), array_merge($locked->toArray(), ['reason' => 'Target shift was deleted (to_shift_id is NULL) - request left unapplied, never set to shift 0.']));
                        $this->warn("Shift change #{$locked->id}: target shift deleted - skipped, left unapplied.");
                        return;
                    }
                    if ((int) $employee->shift_id === (int) $locked->to_shift_id) {
                        // Already on the requested shift (e.g. an admin
                        // changed it by hand) - mark applied so it is
                        // never retried, and audit the no-op.
                        $locked->applied_at = now();
                        $locked->save();
                        AuditLog::record('shift-change.applied', $locked, $locked->toArray(), array_merge($locked->fresh()->toArray(), ['note' => 'Already on the requested shift - marked applied, no shift change needed.']));

                        return;
                    }

                    ShiftChangeRequestController::applyShift($locked->fresh(), $employee);
                });

                // Count by the row's real state afterwards: an
                // inactive-employee skip leaves applied_at NULL, so it
                // must not be counted as applied.
                if (ShiftChangeRequest::where('id', $change->id)->value('applied_at') !== null) {
                    $applied++;
                    $this->info("Shift change #{$change->id} applied: employee #{$change->employee_id} is now on shift #{$change->to_shift_id}.");
                } else {
                    $skipped++;
                    // Master Report 10: the old final message ALWAYS
                    // said "employee inactive or missing" - even when
                    // the real reason was a DELETED target shift
                    // (to_shift_id NULL, audited as
                    // shift-change.apply_skipped) - so the operator
                    // chased the wrong cause. Say which it was.
                    $fresh = ShiftChangeRequest::where('id', $change->id)->first();
                    if ($fresh && ($fresh->to_shift_id === null || (int) $fresh->to_shift_id <= 0)) {
                        $this->warn("Shift change #{$change->id} skipped (target shift deleted - request left unapplied, re-file against a live shift).");
                    } else {
                        $this->warn("Shift change #{$change->id} skipped (employee inactive or missing).");
                    }
                }
            } catch (\Throwable $e) {
                $skipped++;
                $this->error("Shift change #{$change->id} FAILED: {$e->getMessage()}");
                \Illuminate\Support\Facades\Log::error("shift-changes:apply-due failed for request #{$change->id}: {$e->getMessage()}");
            }
        }

        $this->info("Done: {$applied} applied, {$skipped} failed, {$due->count()} due in total.");

        return self::SUCCESS;
    }
}
