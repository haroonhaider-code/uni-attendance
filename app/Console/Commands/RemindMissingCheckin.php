<?php

namespace App\Console\Commands;

use App\Services\MissedCheckinReminder;
use Illuminate\Console\Command;

/**
 * Missed check-in reminder (Haroon, 2026-12-06).
 *
 *   php artisan attendance:remind-missing-checkin
 *
 * Runs from the scheduler every 15 minutes (routes/console.php).
 * Shift start ke 1 ghante baad bhi jis employee ne In punch nahi
 * lagaya, use ONE alert jata hai (us din mein ek dafa) - in-app +
 * email. Leave / holiday / weekly off / joining se pehle ka din
 * ho to alert BILKUL nahi banta. Safe to re-run: dedup table ek
 * din mein doosri dafa alert nahi banne deti.
 */
class RemindMissingCheckin extends Command
{
    protected $signature = 'attendance:remind-missing-checkin';

    protected $description = 'Remind employees who have not checked in 1 hour after their shift start (working days only; never on leave, holiday or weekly off).';

    public function handle(): int
    {
        $summary = MissedCheckinReminder::run();

        $alerted = count($summary['alerted']);
        $this->info("Missed check-in reminder ran: checked {$summary['checked']} active employee(s), {$alerted} alert(s) sent"
            .($alerted > 0 ? ' ('.implode(', ', $summary['alerted']).')' : '')
            ." - skipped: no shift {$summary['skipped_no_shift']}, not a working day {$summary['skipped_not_working_day']}, on leave {$summary['skipped_on_leave']}, not due yet {$summary['skipped_not_due']}, already checked in {$summary['skipped_has_in']}, already alerted today {$summary['skipped_already_alerted']}, no recipient {$summary['skipped_no_recipient']}.");

        return self::SUCCESS;
    }
}
