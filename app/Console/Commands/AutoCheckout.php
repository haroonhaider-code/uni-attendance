<?php

namespace App\Console\Commands;

use App\Services\AutoCheckoutService;
use Illuminate\Console\Command;

/**
 * Auto check-out (Haroon, 2026-12-04).
 *
 *   php artisan attendance:auto-checkout
 *
 * Runs from the scheduler every 15 minutes (routes/console.php).
 * Checks out employees who checked in but never checked out, at
 * their shift end (+ grace) — working days only, night shifts by
 * shift date. The punch is marked source 'auto', never a biometric
 * punch. Safe to re-run: a second run creates nothing.
 */
class AutoCheckout extends Command
{
    protected $signature = 'attendance:auto-checkout';

    protected $description = 'Auto check-out: check out employees who checked in but never checked out, at shift end (+ grace).';

    public function handle(): int
    {
        $summary = AutoCheckoutService::run();

        if (! $summary['enabled']) {
            $this->info('Auto check-out is OFF globally (default) — nothing was checked out. Turn it ON in Auto Check-Out Settings, and opt in each shift.');

            return self::SUCCESS;
        }

        $count = count($summary['checked_out']);
        if ($count === 0) {
            $this->info('Auto check-out ran: nobody was due a check-out.');

            return self::SUCCESS;
        }

        $this->info("Auto check-out ran: {$count} employee(s) checked out automatically (marked 'Auto check-out', never biometric): ".implode(', ', $summary['checked_out']));

        return self::SUCCESS;
    }
}
