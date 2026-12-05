<?php

namespace App\Console\Commands;

use App\Http\Controllers\ShiftChangeRequestController;
use App\Models\AuditLog;
use App\Models\ShiftChangeRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Due shift changes lagana (Haroon, 2026-12-04).
 *
 * Jo shift change FUTURE effective date ke liye approve hui ho woh
 * employee ki shift US date par badalni chahiye — approve hote hi nahi
 * (bohot jaldi: attendance nayi shift se judge hone lagti jab ke woh
 * shuru hi nahi hui) aur kabhi nahi bhi nahi (request approved magar
 * hamesha unapplied reh jati). Yeh command roz raat 00:05 chalti hai
 * (dekhein routes/console.php) aur har approved, unapplied request
 * lagati hai jis ki effective_from aaj ya pehle ki ho.
 *
 * Har application apni transaction mein chalti hai, request aur employee
 * rows par lock laga kar, dobara check karta hai ke employee abhi bhi
 * active hai aur pehle se us shift par to nahi hai, aur audit entry
 * ('shift-change.applied') likhta hai jis mein purani -> nayi shift ho —
 * wohi applyShift() jo final approval bhi istemal karta hai jab date
 * pehle se due ho, taa ke dono raste kabhi alag na ho jayen. Ek request
 * par failure log hoti hai aur skip hoti hai, baaki kabhi nahi rukti.
 */
class ApplyDueShiftChanges extends Command
{
    protected $signature = 'shift-changes:apply-due';

    protected $description = 'Apply approved shift changes whose effective date is due (daily at 00:05).';

    /**
     * Due shift changes lagata hai: approved + unapplied requests jin ki
     * effective_from aaj ya pehle ki ho, ek ek karke transaction mein apply
     * karta hai. Scheduler roz raat 00:05 chalata hai. Return karta hai
     * SUCCESS (exit code 0) — ek request fail ho bhi jaye to baaki chalti
     * rehti hain, is liye command hamesha SUCCESS return karti hai.
     */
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
                        $this->warn("Shift change #{$locked->id}: employee inactive or missing — skipped.");
                        return;
                    }
                    // Master Report 8 P0: target shift approval ke baad
                    // delete ho gayi ho (to_shift_id nullOnDelete hai) —
                    // NULL ko kabhi 0 na banao, employee ki shift kabhi 0
                    // par na set karo, request ko kabhi applied na mark karo.
                    // Audit entry ke saath skip karo; insan dobara live shift
                    // ke khilaf file kare.
                    if ($locked->to_shift_id === null || (int) $locked->to_shift_id <= 0) {
                        AuditLog::record('shift-change.apply_skipped', $locked, $locked->toArray(), array_merge($locked->toArray(), ['reason' => 'Target shift was deleted (to_shift_id is NULL) — request left unapplied, never set to shift 0.']));
                        $this->warn("Shift change #{$locked->id}: target shift deleted — skipped, left unapplied.");
                        return;
                    }
                    if ((int) $employee->shift_id === (int) $locked->to_shift_id) {
                        // Pehle se requested shift par hai (masalan admin ne
                        // haath se badal di) — applied mark karo taa ke dobara
                        // kabhi retry na ho, aur no-op ko audit karo.
                        $locked->applied_at = now();
                        $locked->save();
                        AuditLog::record('shift-change.applied', $locked, $locked->toArray(), array_merge($locked->fresh()->toArray(), ['note' => 'Already on the requested shift — marked applied, no shift change needed.']));

                        return;
                    }

                    ShiftChangeRequestController::applyShift($locked->fresh(), $employee);
                });

                // Baad mein row ki asal state se gino: inactive-employee
                // skip applied_at NULL chhor deta hai, is liye us ko
                // applied nahi gina jana chahiye.
                if (ShiftChangeRequest::where('id', $change->id)->value('applied_at') !== null) {
                    $applied++;
                    $this->info("Shift change #{$change->id} applied: employee #{$change->employee_id} is now on shift #{$change->to_shift_id}.");
                } else {
                    $skipped++;
                    // Master Report 10: purana aakhri message HAMESHA kehta
                    // tha "employee inactive or missing" — jab ke asal wajah
                    // DELETE hui target shift hoti thi (to_shift_id NULL,
                    // shift-change.apply_skipped ke tor par audit hua) — is
                    // liye operator ghalat wajah ke peeche bhagta tha. Batao
                    // ke wajah kaun si thi.
                    $fresh = ShiftChangeRequest::where('id', $change->id)->first();
                    if ($fresh && ($fresh->to_shift_id === null || (int) $fresh->to_shift_id <= 0)) {
                        $this->warn("Shift change #{$change->id} skipped (target shift deleted — request left unapplied, re-file against a live shift).");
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
