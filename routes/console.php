<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly database backup (app/Console/Commands/BackupDatabase.php):
// keeps the last 7 backups in storage/app/backups. The scheduler only
// runs when the server cron below is installed (see DEPLOY.md §4):
//   * * * * * cd /var/www/uni-attendance && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('backup:database')->daily()->at('02:00');
