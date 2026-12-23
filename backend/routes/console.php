<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Expired CSV exports (files + rows) are removed once a day. Needs `php artisan schedule:work` (or a cron
// entry running `schedule:run` every minute) — see docs/environment.md.
Schedule::command('exports:prune')->daily();
Schedule::command('online-orders:expire')->everyTenMinutes();
