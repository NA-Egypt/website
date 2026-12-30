<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('model:prune')->daily();
Schedule::command('api-logs:aggregate')->dailyAt('00:05');
Schedule::command('onedrive:sync-archives')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('storagebox:cache-archives')->everyThirtyMinutes();
// Between syncs, while the OneDrive sign-in they renew is still valid.
Schedule::command('onedrive:refresh-shared-folders')->cron('10,40 * * * *')->withoutOverlapping();
Schedule::command('whatsapp:broadcast-jft')->dailyAt('07:00')->timezone('Africa/Cairo')->withoutOverlapping();

// Operational emails to OPS_ALERT_EMAIL (nothing is sent when there is nothing to report).
Schedule::command('ops:error-digest')->hourly();
Schedule::command('ops:whatsapp-lines')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('ops:failed-jobs')->dailyAt('08:00')->timezone('Africa/Cairo');
