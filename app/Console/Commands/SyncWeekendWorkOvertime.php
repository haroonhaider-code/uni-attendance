<?php

namespace App\Console\Commands;

use App\Models\AttendancePunch;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\OvertimeApproval;
use App\Services\WorkSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Weekend Work OT sync (2026-12-05, Haroon ki clarification).
 *
 * Off din par punch = "Weekend Work" — us din ke kaam ke
 * minutes OT approval flow mein jane chahiye (Head/HR ki
 * approval se pehle OT count nahi hota — wahi purana rule).
 *
 * Ye command kal ke (ya --date wale din ke) off-day punches
 * ko scan karti hai aur har employee ke liye ek PENDING
 * overtime entry banati hai — minutes = us din ke effective
 * worked minutes (paired In->Out). Approve/reject wahi
 * OvertimeApprovalController ka flow hai (Head/HR, self-decision
 * block samet); ye command sirf PENDING entry banati hai, kabhi
 * approve nahi karti.
 *
 * Idempotent: jis din ki live (pending/approved) entry pehle
 * se ho, dobara nahi banti. Rejected entry dobara file hone
 * se nahi rokti (wahi partial-unique rule jo store() mein hai).
 * Sirf active employees, sirf off days, sirf jab punch ho.
 *
 * Scheduler: roz 01:00 (routes/console.php) — pichle din ke
 * liye. Haath se bhi chala sakte ho:
 *   php artisan overtime:sync-weekend-work --date=2026-12-06
 *   php artisan overtime:sync-weekend-work --date=2026-12-06 --dry-run
 */
class SyncWeekendWorkOvertime extends Command
{
    protected $signature = 'overtime:sync-weekend-work
        {--date= : Date to sync (Y-m-d). Default: yesterday.}
        {--dry-run : List what would be created, create nothing.}';

    protected $description = 'Create pending overtime entries for Weekend Work (punches on scheduled off days).';

    public function handle(): int
    {
        $date = $this->option('date')
            ? Carbon::parse($this->option('date'))->startOfDay()
            : Carbon::yesterday()->startOfDay();
        $dateStr = $date->toDateString();
        $dryRun = (bool) $this->option('dry-run');

        $employees = Employee::with('shift')->where('is_active', true)->get();
        $created = 0;
        $skippedWorkingDay = 0;
        $skippedNoPunch = 0;
        $skippedExists = 0;

        foreach ($employees as $employee) {
            if (! WorkSchedule::isOffDay($employee, $date)) {
                $skippedWorkingDay++;
                continue;
            }
            $minutes = WorkSchedule::weekendWorkMinutes($employee, $date);
            if ($minutes <= 0) {
                $skippedNoPunch++;
                continue;
            }
            $exists = OvertimeApproval::where('employee_id', $employee->id)
                ->where('date', $dateStr)
                ->whereIn('status', ['pending', 'approved'])
                ->exists();
            if ($exists) {
                $skippedExists++;
                continue;
            }

            $note = "Weekend Work — {$dateStr} ({$employee->shift?->name}) par {$minutes} minute kaam; Head/HR ki approval ka intezar hai.";
            if ($dryRun) {
                $this->line("WOULD CREATE: {$employee->employee_id} {$employee->name} — {$dateStr} — {$minutes} min");
                $created++;
                continue;
            }

            try {
                // Full-function audit 2026-12-05: 'status' is NOT
                // mass-assignable (OvertimeApproval::$fillable) — the
                // old create() silently dropped it and the row only
                // read 'pending' from the DB column default. Set it
                // explicitly after create(), like
                // OvertimeApprovalController::store() does, so the
                // status never depends on the column default.
                $approval = OvertimeApproval::create([
                    'employee_id' => $employee->id,
                    'date' => $dateStr,
                    'minutes' => $minutes,
                    'note' => mb_substr($note, 0, 500),
                ]);
                $approval->status = 'pending';
                $approval->save();
            } catch (\Illuminate\Database\QueryException $e) {
                // Race: doosri run ne abhi entry bana li — dobara
                // banane ki koshish unique index par atki; ye error
                // nahi, idempotency hai.
                if (str_starts_with((string) $e->getCode(), '23')) {
                    $skippedExists++;
                    continue;
                }
                throw $e;
            }

            AuditLog::record('overtime.weekend_work_created', $approval, null, [
                'employee_id' => $employee->id,
                'date' => $dateStr,
                'minutes' => $minutes,
                'source' => 'weekend-work-sync',
            ]);
            $created++;
        }

        $this->info("Weekend Work OT sync ({$dateStr}): {$created} pending " . ($dryRun ? 'would be created' : 'created') . ", {$skippedWorkingDay} working-day, {$skippedNoPunch} no-punch, {$skippedExists} already-exists.");

        return self::SUCCESS;
    }
}
