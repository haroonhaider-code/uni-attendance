<?php

// Yeh file schedule karti hai ke kaunsa artisan command kab chale —
// backup, queue, offline alert, auto check-out, rollover.
// Scheduler sirf tab chalta hai jab server cron install ho (DEPLOY.md §4).
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Inspire command: Laravel ki stock misaal — aik inspiring quote dikhata hai.
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Raat ka database backup (app/Console/Commands/BackupDatabase.php):
// storage/app/backups mein aakhri 7 backups rakhta hai. Scheduler sirf
// tab chalta hai jab neeche wala server cron install ho (DEPLOY.md §4).
// Scheduler ke baghair yeh commands khud nahi chalti — cron hi in ko waqt par bulata hai.
// Kyun: backup bina cron ke kabhi chalega hi nahi — schedule sirf tab kaam karta hai jab cron har minute artisan ko bulaye.
// Output log file mein jata hai, kabhi /dev/null mein nahi — 02:00 wala
// backup fail ho to nazar aana chahiye:
//   * * * * * cd /var/www/uni-attendance && php artisan schedule:run >> /var/log/uni-attendance-schedule.log 2>&1
// withoutOverlapping() bina argument ke 1440 minute (24 ghante) lock karta hai —
// aik queue:work jo beech mein mar gaya, worker ko poora din rok deta tha, aur
// slow backup agle raat ke backup ko bhi rok deta tha. Is liye lock ab har job
// ke asal worst case tak mehdood hai: per-minute worker ke liye 10 minute
// (--max-time=55 se waise hi capped hai), raat ke backup ke liye 60 minute
// (is database ka pg_dump seconds se kuch minute leta hai; 60 mein kaafi
// gunjaish hai aur agle raat ke run se pehle khatam bhi ho jata hai).
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=55')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/schedule-queue.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled queue:work FAILED — check storage/logs/schedule-queue.log.');
    });

// Roz raat 02:00 database backup — upar wale comment mein lock aur log ki wajah likhi hai.
Schedule::command('backup:database')
    ->daily()->at('02:00')
    ->withoutOverlapping(60)
    ->appendOutputTo(storage_path('logs/schedule-backup.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled backup:database FAILED — check storage/logs/schedule-backup.log and storage/app/backups.');
    });

// Device Offline Alert (2026-12-04): har 5 minute, woh devices flag karo
// jin ki last_seen_at threshold se purani hai, aur Admin + IT ko aik dafa
// alert karo har offline episode par (email bhi, jab SMTP live ho — AlertMailer
// kabhi jhoota send nahi dikhata jab tak MAIL_MAILER=log hai).
// Device dobara nazar aaye to recovery log hoti hai. Kabhi ping nahi
// hoti — offline sirf last_seen_at se tay hota hai.
Schedule::command('devices:check-offline')
    ->everyFiveMinutes()
    ->withoutOverlapping(5)
    ->appendOutputTo(storage_path('logs/schedule-device-offline.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled devices:check-offline FAILED — check storage/logs/schedule-device-offline.log.');
    });

// Auto check-out (Haroon, 2026-12-04): woh employees check-out karo jo
// check-in karke check-out karna bhool gaye, shift end (+ grace) par.
// Global switch OFF ho (default) ya shift ne opt-in na kiya ho to KUCH NAHI
// karta — dekho AutoCheckoutService. Har 15 minute chalta hai taake chhooti
// hui check-out usi shaam band ho jaye.
Schedule::command('attendance:auto-checkout')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/schedule-auto-checkout.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled attendance:auto-checkout FAILED — check storage/logs/schedule-auto-checkout.log.');
    });

// Weekend Work OT sync (2026-12-05): off din par punch ho to
// us din ke kaam ke minutes PENDING overtime entry bante hain
// (Head/HR approve karte hain, tabhi payroll mein count hota
// hai). Roz 01:00 — pichle din ke liye, auto check-out ke
// baad, taake Out punch bhi aa chuka ho.
Schedule::command('overtime:sync-weekend-work')
    ->daily()->at('01:00')
    ->withoutOverlapping(60)
    ->appendOutputTo(storage_path('logs/schedule-weekend-work.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled overtime:sync-weekend-work FAILED — check storage/logs/schedule-weekend-work.log.');
    });

// Year-end leave rollover (Master Report 8 P1-31): saal mein aik dafa, 1 January 02:30 — raat ke
// backup (02:00) ke baad aur kisi ke kaam shuru karne se pehle. Command
// default last year -> this year leti hai, jo 1 January par standard pair hai.
// Casual/sick lapse ho jate hain, earned max 5 carry hota hai, koi encashment
// nahi (encashment report sirf maloomat ke liye print hoti hai — kabhi
// khud-ba-khud payment nahi hoti). Dobara chalana safe hai (carry sirf
// aik dafa add hota hai). Admin haath se bhi kabhi chala sakta hai:
// Kyun 02:30: backup ho chuka hota hai, aur koi user abhi system par nahi hota.
//   php artisan leave:year-rollover 2026 2027
// Ghalat year pair ke liye --force chahiye (warna command mana kar deti hai,
// taake aik typo se ghalat saal ki rows na khul jayein).
Schedule::command('leave:year-rollover')
    ->yearlyOn(1, 1, '02:30')
    ->withoutOverlapping(60)
    ->appendOutputTo(storage_path('logs/schedule-rollover.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled leave:year-rollover FAILED — check storage/logs/schedule-rollover.log.');
    });

// Apply due shift changes (Haroon, 2026-12-04): FUTURE date ke liye approved
// shift change usi date par lagni chahiye. Roz 00:05 wala run har approved,
// unapplied request lagata hai jis ki effective date aa gayi ho. Overlap-lock
// ka wahi rule hai jo backup wala hai (bounded, kabhi 1440-minute default nahi).
// Kyun: shift waqt par na badli to employee ghalat shift par hazri lagayega.
Schedule::command('shift-changes:apply-due')
    ->daily()->at('00:05')
    ->withoutOverlapping(60)
    ->appendOutputTo(storage_path('logs/schedule-shift-changes.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled shift-changes:apply-due FAILED — check storage/logs/schedule-shift-changes.log.');
    });
