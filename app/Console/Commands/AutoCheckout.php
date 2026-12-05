<?php

namespace App\Console\Commands;

use App\Services\AutoCheckoutService;
use Illuminate\Console\Command;

/**
 * Auto check-out (Haroon, 2026-12-04).
 *
 *   php artisan attendance:auto-checkout
 *
 * Scheduler se har 15 minute mein chalti hai (routes/console.php).
 * Un employees ko check out karta hai jo check in kar ke check out
 * karna bhool gaye, un ki shift end (+ grace) par — sirf working days,
 * night shifts shift date se. Punch ka source 'auto' likha jata hai,
 * kabhi biometric punch nahi. Dobara chalana safe hai: doosri run kuch nahi banati.
 */
class AutoCheckout extends Command
{
    protected $signature = 'attendance:auto-checkout';

    protected $description = 'Auto check-out: check out employees who checked in but never checked out, at shift end (+ grace).';

    /**
     * Auto check-out chalata hai: AutoCheckoutService::run() ko call karta
     * hai aur natija console par batata hai. Scheduler har 15 minute mein
     * chalata hai. Hamesha SUCCESS return karta hai — agar setting OFF ho
     * ya koi due na ho to bhi sirf maloomat print hoti hai.
     */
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
