<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\LeaveBalance;
use Illuminate\Console\Command;

/**
 * Year-end leave rollover (Panel P1 fix, 2026-12-03).
 *
 * Applies the documented year-end rule (LeaveBalance::YEAR-END LEAVE
 * RULE): unused casual lapses, unused sick lapses, unused earned
 * carries forward up to 5 days. Run once, in January, after the last
 * December decision is made:
 *
 *   php artisan leave:year-rollover 2026 2027
 *
 * Both years default to last year / this year when omitted. Safe to
 * re-run: the carry is only added once per employee/type (see
 * LeaveBalance::rolloverYear()).
 */
class RolloverLeaveYear extends Command
{
    protected $signature = 'leave:year-rollover
        {fromYear? : Year being closed (default: last year)}
        {toYear? : Year being opened (default: this year)}';

    protected $description = 'Close the leave year: casual/sick lapse, earned carries forward up to 5 days (see LeaveBalance year-end rule).';

    public function handle(): int
    {
        $fromYear = (int) ($this->argument('fromYear') ?? now()->subYear()->year);
        $toYear = (int) ($this->argument('toYear') ?? now()->year);
        if ($toYear <= $fromYear) {
            $this->error('toYear must be after fromYear.');

            return self::FAILURE;
        }

        $summary = LeaveBalance::rolloverYear($fromYear, $toYear);

        AuditLog::record('leave.rollover', null, null, [
            'from_year' => $fromYear,
            'to_year' => $toYear,
            'employees' => $summary['employees'],
            'earned_carried' => $summary['earned_carried'],
            'run_by' => auth()->id(),
        ]);

        $this->info("Leave year rolled over {$fromYear} -> {$toYear}: {$summary['employees']} employees, {$summary['earned_carried']} earned day(s) carried forward (max 5 per employee). Casual and sick days lapsed.");

        return self::SUCCESS;
    }
}
