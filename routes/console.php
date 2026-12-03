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
// Round 5 P1 #13: output goes to a log file, never /dev/null — a
// failed 02:00 backup must be visible:
//   * * * * * cd /var/www/uni-attendance && php artisan schedule:run >> /var/log/uni-attendance-schedule.log 2>&1
// P1 Perf: a silent 02:00 failure used to be invisible (the old
// schedule had no overlap guard, no failure hook and no output log).
// withoutOverlapping() stops a slow backup piling up; onFailure()
// logs loudly; output goes to a real log file, never /dev/null.
Schedule::command('backup:database')
    ->daily()->at('02:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/schedule-backup.log'))
    ->onFailure(function () {
        \Illuminate\Support\Facades\Log::error('Scheduled backup:database FAILED — check storage/logs/schedule-backup.log and storage/app/backups.');
    });
