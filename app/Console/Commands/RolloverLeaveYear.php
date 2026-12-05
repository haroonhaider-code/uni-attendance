<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\LeaveBalance;
use App\Services\LeaveEncashmentCalculator;
use Illuminate\Console\Command;

/**
 * Saal ke end par leave rollover (Panel P1 fix, 2026-12-03).
 *
 * LeaveBalance ka YEAR-END LEAVE RULE: bachi hui Casual lapse,
 * bachi hui Sick lapse, bachi hui Earned aage carry hoti hai,
 * zyada se zyada 5 din. Wajah: Casual/Sick sirf usi saal ki
 * hoti hain; Earned kaam se kamayi jati hai, lekin bina had ke
 * bari liability ban jati, is liye 5 din ki had hai.
 * January mein ek dafa chalani hai, jab December ke aakhri faisle ho chuke hon:
 *
 *   php artisan leave:year-rollover 2026 2027
 *
 * Dono saal na likhe hon to default pichla saal / is saal hota hai. Dobara chalana safe hai: carry sirf ek dafa add hoti hai (dekhein LeaveBalance::rolloverYear()).
 */
class RolloverLeaveYear extends Command
{
    protected $signature = 'leave:year-rollover
        {fromYear? : Year being closed (default: last year)}
        {toYear? : Year being opened (default: this year)}
        {--force : Required when the year pair is not the standard (last year -> this year) rollover — guards against a typo rolling over the wrong years}
        {--run-by= : Who is running this (default: the OS user running the command)}';

    protected $description = 'Close the leave year: casual/sick lapse, earned carries forward up to 5 days (see LeaveBalance year-end rule).';

    /**
     * Rollover chalata hai: saal band karta hai (LeaveBalance::rolloverYear()),
     * audit likhta hai aur encashment ki report dikhata hai. Operator
     * January mein haath se chalata hai (scheduler se nahi). Return karta
     * hai SUCCESS ya FAILURE (exit code).
     */
    public function handle(): int
    {
        $fromYear = (int) ($this->argument('fromYear') ?? now()->subYear()->year);
        $toYear = (int) ($this->argument('toYear') ?? now()->year);
        if ($toYear <= $fromYear) {
            $this->error('toYear must be after fromYear.');

            return self::FAILURE;
        }

        // Round 5 fix (Technical P2-10): purana code KOI BHI saal ka
        // jora chup chaap maan leta tha — `leave:year-rollover 2026 2029`
        // (ek typo) 2029 ki rows khol deta aur earned din teen saal pehle
        // hi carry kar deta, aur wapas jaane ka koi tareeqa nahi tha siwaaye
        // balances ko haath se theek karne ke. Jo jora standard nahi hai us
        // ke liye ab --force chahiye, aur operator ko saaf bataya jata hai.
        $isStandardPair = $fromYear === now()->subYear()->year && $toYear === now()->year;
        if (! $isStandardPair && ! $this->option('force')) {
            $this->error("Non-standard year pair {$fromYear} -> {$toYear} (standard rollover is ".now()->subYear()->year.' -> '.now()->year."). Re-run with --force if this is really what you mean — a typo here opens the wrong year's rows.");

            return self::FAILURE;
        }

        // Round 5 fix (Technical P2-10): run_by pehle auth()->id() tha —
        // CLI par woh hamesha null hota tha, is liye audit row mein kabhi
        // nahi likha hota tha ke saal kis ne rollover kiya. --run-by operator
        // ka naam deta hai; default OS user hai (get_current_user()), kabhi null nahi.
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
        // Saal ke end ki encashment (Haroon, 2026-12-04): SIRF MALOOMAT.
        // Upar wala rollover kabhi kuch pay ya encash nahi karta. Jab
        // $fromYear ke liye Admin/HR ki setting ON ho to yeh hisaab ki
        // report ke totals print karta hai taa ke operator dekh sake —
        // raqam phir bhi ek ek employee ki haath se Paid mark karni hoti
        // hai, Year-End Encashment page par. Jab OFF ho (default) to kuch
        // hisaab nahi hota aur default lapse/carry rule hi chalta hai.
        $encashment = \Illuminate\Support\Facades\Schema::hasTable('leave_encashment_settings')
            ? LeaveEncashmentCalculator::report($fromYear)
            : ['enabled' => false, 'total_days' => 0.0, 'total_amount' => null];
        if (! $encashment['enabled']) {
            $this->info('Leave encashment is OFF for '.$fromYear.' (default) — no encashment calculated, default lapse/carry rule stands.');
        } elseif ($encashment['total_days'] <= 0) {
            $this->info('Leave encashment is ON for '.$fromYear.' but no employee has encashable days above the carry.');
        } else {
            $amount = $encashment['total_amount'] !== null ? 'Rs '.number_format($encashment['total_amount'], 2) : 'amount not set (no rate yet)';
            $this->info("Leave encashment (ON, report only — NOT paid): {$encashment['total_days']} encashable day(s), {$amount}. Mark payment by hand on the Year-End Encashment page.");
        }
        // Round 3 (Team 2 P1): jo carry skip hui woh report hoti hai,
        // kabhi chup chaap nahi — is ka matlab hai ke agle saal ki row
        // pehle hi haath se badli ja chuki thi, is liye carry us ke upar
        // dobara nahi jodi gayi. Skip ka rule waisa hi hai (dobara chalane par carry kabhi double-add nahi hoti).
        if (($summary['skipped_carries'] ?? 0) > 0) {
            $this->warn("{$summary['skipped_carries']} earned carry(ies) were SKIPPED because the next-year entitlement was already changed by hand — check those rows in Leave Entitlements if the carry was expected.");
        }

        return self::SUCCESS;
    }
}
