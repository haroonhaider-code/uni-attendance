<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly database backup (app/Console/Commands/BackupDatabase.php):
// keeps the last 7 backups in storage/app/backups. The scheduler only
// runs when the server cron below is installed (see DEPLOY.md §4).
// Round 5 P1 #13: output goes to a log file, never /dev/null - a
// failed 02:00 backup must be visible:
//   * * * * * cd /var/www/uni-attendance && php artisan schedule:run >> /var/log/uni-attendance-schedule.log 2>&1
// Round 5 fix (Technical P1-5): withoutOverlapping() with NO
// argument locks for 1440 minutes (24 hours) - a queue:work run that
// died mid-minute blocked the worker for a whole day, and a slow
// backup blocked the next night's backup the same way. The locks are
// now bounded to the job's real worst case: 15 minutes for the
// per-minute worker, 60 minutes for the nightly backup (pg_dump
// of this database takes seconds to a few minutes; 60 leaves
// ample headroom and still expires before the next night's run).
// Reliability (Team 6, 2026-12-12): queue:work ka default job
// timeout 60 second hai, lekin UI se queue hua backup/restore
// andar pg_dump/psql ko 600 second deta hai. Bina --timeout ke
// worker 60 second par job maar deta tha, phir tries usi adhoore
// kaam ko dobara chalate thay. Ab --timeout=660 hai (600 + margin)
// aur overlap lock 15 minute hai taake lamba job chalte hue doosra
// scheduled worker na ghus aaye. --max-time=55 waisa hi hai, woh
// sirf naye job uthana rokta hai, chal raha job poora hota hai.
// Yeh timeout job ko tez NAHI karta, sirf waqt se pehle maarna
// rokta hai. Queue ka retry_after bhi is se bara rakha hai
// (config/queue.php), warna doosra worker wahi job dobara utha
// leta jab pehla abhi chal raha hota.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=55 --timeout=660')
    ->everyMinute()
    ->withoutOverlapping(15)
    ->appendOutputTo(storage_path('logs/schedule-queue.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled queue:work FAILED - check storage/logs/schedule-queue.log.');
    });

Schedule::command('backup:database')
    ->daily()->at('02:00')
    ->withoutOverlapping(60)
    ->appendOutputTo(storage_path('logs/schedule-backup.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled backup:database FAILED - check storage/logs/schedule-backup.log and storage/app/backups.');
    });

// Device Offline Alert (2026-12-04): every 5 minutes, flag devices
// whose last_seen_at is older than their threshold and alert Admin +
// IT once per offline episode (email too, when SMTP is live - see
// AlertMailer, which never fakes a send while MAIL_MAILER=log).
// Recovery is logged when a device is seen again. No ping is ever
// attempted - offline is last_seen_at only.
Schedule::command('devices:check-offline')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->appendOutputTo(storage_path('logs/schedule-device-offline.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled devices:check-offline FAILED - check storage/logs/schedule-device-offline.log.');
    });

// Auto check-out (Haroon, 2026-12-04): checks out employees who
// checked in but never checked out, at shift end (+ grace).
// Does NOTHING while the global switch is OFF (default) or the
// shift never opted in - see AutoCheckoutService. Runs every 15
// minutes so a missed check-out is closed the same evening.
Schedule::command('attendance:auto-checkout')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/schedule-auto-checkout.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled attendance:auto-checkout FAILED - check storage/logs/schedule-auto-checkout.log.');
    });

// Missed check-in reminder (Haroon, 2026-12-06): 1 hour after
// shift start, employees on a working day with no In punch get
// ONE alert for the day (in-app + email via AlertMailer; leave /
// holiday / weekly off / before-joining never get one). Runs
// every 15 minutes so the alert goes out soon after the trigger.
Schedule::command('attendance:remind-missing-checkin')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/schedule-missed-checkin.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled attendance:remind-missing-checkin FAILED - check storage/logs/schedule-missed-checkin.log.');
    });

// Weekend Work OT sync (2026-12-05): off din par punch ho to
// us din ke kaam ke minutes PENDING overtime entry bante hain
// (Head/HR approve karte hain, tabhi payroll mein count hota
// hai). Roz 01:00 - pichle din ke liye, auto check-out ke
// baad, taake Out punch bhi aa chuka ho.
Schedule::command('overtime:sync-weekend-work')
    ->daily()->at('01:00')
    ->withoutOverlapping(60)
    ->appendOutputTo(storage_path('logs/schedule-weekend-work.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled overtime:sync-weekend-work FAILED - check storage/logs/schedule-weekend-work.log.');
    });

// Year-end leave rollover (Master Report 8 P1-31): once a year,
// 1 January at 02:30 - after the nightly backup (02:00) and
// before anyone works. The command defaults to last year ->
// this year, which is exactly the standard pair on 1 January.
// Casual/sick lapse, earned carries max 5, no encashment (the
// encashment report is printed informationally only - nothing is
// ever paid automatically). Re-running is safe (the carry is
// only added once). An admin may still run it by hand any time:
//   php artisan leave:year-rollover 2026 2027
// A non-standard year pair needs --force (the command refuses it
// otherwise, so a typo cannot open the wrong year's rows).
Schedule::command('leave:year-rollover')
    ->yearlyOn(1, 1, '02:30')
    ->withoutOverlapping(60)
    ->appendOutputTo(storage_path('logs/schedule-rollover.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled leave:year-rollover FAILED - check storage/logs/schedule-rollover.log.');
    });

// Apply due shift changes (Haroon, 2026-12-04): a shift change
// approved for a FUTURE effective date must change the employee's
// shift ON that date. The daily 00:05 run applies every approved,
// unapplied request whose effective date is due. Same overlap-lock
// rule as the backup (bounded, never the 1440-minute default).
Schedule::command('shift-changes:apply-due')
    ->daily()->at('00:05')
    ->withoutOverlapping(60)
    ->appendOutputTo(storage_path('logs/schedule-shift-changes.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled shift-changes:apply-due FAILED - check storage/logs/schedule-shift-changes.log.');
    });

// Abandoned import cleanup (L-3, 2026-12-07; staged photos added
// tech review 2026-12-08): a CSV import file never confirmed
// leaves its file in storage/app/private/imports/ forever. Daily
// 03:00 deletes files older than a day - a file younger than a
// day may still be under review. Same run deletes staged bulk
// photos older than 30 days (see the command).
Schedule::command('imports:cleanup-abandoned')
    ->daily()->at('03:00')
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/schedule-imports-cleanup.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled imports:cleanup-abandoned FAILED - check storage/logs/schedule-imports-cleanup.log.');
    });

// Unconfirmed 2FA secret purge (L-10, 2026-12-07): the setup page
// saves a secret even when enrolment is never confirmed. Daily
// 03:15 clears secrets unconfirmed for over 7 days - confirmed
// enrolments are never touched.
Schedule::command('two-factor:purge-unconfirmed')
    ->daily()->at('03:15')
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/schedule-two-factor-purge.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled two-factor:purge-unconfirmed FAILED - check storage/logs/schedule-two-factor-purge.log.');
    });

// Ingestion-log retention (L-13, 2026-12-07): device_ingestion_logs
// grows one row per pushed line. Daily 03:30 prunes receipts older
// than 90 days (DeviceIngestionLog::prunable) - accepted punches
// themselves live in attendance_punches and are never pruned here.
Schedule::command('model:prune --model=App\Models\DeviceIngestionLog')
    ->daily()->at('03:30')
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/schedule-ingestion-prune.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled ingestion-log prune FAILED - check storage/logs/schedule-ingestion-prune.log.');
    });
