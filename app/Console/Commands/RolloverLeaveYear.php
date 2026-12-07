<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\LeaveBalance;
use App\Services\LeaveEncashmentCalculator;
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
        {toYear? : Year being opened (default: this year)}
        {--force : Required when the year pair is not the standard (last year -> this year) rollover - guards against a typo rolling over the wrong years}
        {--run-by= : Who is running this (default: the OS user running the command)}';

    protected $description = 'Close the leave year: casual/sick lapse, earned carries forward up to 5 days (see LeaveBalance year-end rule).';

    public function handle(): int
    {
        $fromYear = (int) ($this->argument('fromYear') ?? now()->subYear()->year);
        $toYear = (int) ($this->argument('toYear') ?? now()->year);
        if ($toYear <= $fromYear) {
            $this->error('toYear must be after fromYear.');

            return self::FAILURE;
        }

        // Round 5 fix (Technical P2-10): the old code accepted ANY year
        // pair silently - `leave:year-rollover 2026 2029` (a typo)
        // would open 2029 rows and carry earned days three years early,
        // with no way back except hand-editing balances. A non-standard
        // pair now needs --force, and the operator is told exactly what
        // is non-standard about it.
        $isStandardPair = $fromYear === now()->subYear()->year && $toYear === now()->year;
        if (! $isStandardPair && ! $this->option('force')) {
            $this->error("Non-standard year pair {$fromYear} -> {$toYear} (standard rollover is ".now()->subYear()->year.' -> '.now()->year."). Re-run with --force if this is really what you mean - a typo here opens the wrong year's rows.");

            return self::FAILURE;
        }

        // Round 5 fix (Technical P2-10): run_by was auth()->id() - null
        // on every CLI run, so the audit row never said WHO rolled the
        // year over. --run-by names the operator; default is the OS user
        // running the command (get_current_user()), never null.
        $runBy = $this->option('run-by') ?: get_current_user() ?: 'cli';

        $summary = LeaveBalance::rolloverYear($fromYear, $toYear);

        AuditLog::record('leave.rollover', null, null, [
            'from_year' => $fromYear,
            'to_year' => $toYear,
            'employees' => $summary['employees'],
            'earned_carried' => $summary['earned_carried'],
            'run_by' => $runBy,
        ]);

        $this->info("Leave year rolled over {$fromYear} -> {$toYear}: {$summary['employees']} employees, {$summary['earned_carried']} earned day(s) carried forward (max 5 per employee). Casual and sick days lapsed.");
        // Year-end encashment (Haroon, 2026-12-04): INFORMATION ONLY.
        // The rollover above never pays or encashes anything. When the
        // Admin/HR setting for $fromYear is ON, this prints the
        // calculated report totals so the operator can see them - the
        // amounts still have to be marked Paid by hand, one employee at
        // a time, on the Year-End Encashment page. When OFF (default),
        // nothing is calculated and the default rule stands.
        $encashment = \Illuminate\Support\Facades\Schema::hasTable('leave_encashment_settings')
            ? LeaveEncashmentCalculator::report($fromYear)
            : ['enabled' => false, 'total_days' => 0.0, 'total_amount' => null];
        if (! $encashment['enabled']) {
            $this->info('Leave encashment is OFF for '.$fromYear.' (default) - no encashment calculated, default lapse/carry rule stands.');
        } elseif ($encashment['total_days'] <= 0) {
            $this->info('Leave encashment is ON for '.$fromYear.' but no employee has encashable days above the carry.');
        } else {
            $amount = $encashment['total_amount'] !== null ? 'Rs '.number_format($encashment['total_amount'], 2) : 'amount not set (no rate yet)';
            $this->info("Leave encashment (ON, report only - NOT paid): {$encashment['total_days']} encashable day(s), {$amount}. Mark payment by hand on the Year-End Encashment page.");
        }
        // Round 3 (Team 2 P1): a skipped carry is reported, never silent
        // - it means the next-year row was already hand-adjusted, so the
        // carry was not stacked on top of it. The skip behaviour itself
        // is unchanged (re-runs never double-add a carry).
        if (($summary['skipped_carries'] ?? 0) > 0) {
            $this->warn("{$summary['skipped_carries']} earned carry(ies) were SKIPPED because the next-year entitlement was already changed by hand - check those rows in Leave Entitlements if the carry was expected.");
        }

        return self::SUCCESS;
    }
}
