<?php

use App\Domain\TimeTracking\Actions\NotifyLongRunningTimers;
use App\Domain\TimeTracking\Actions\RemindTimesheets;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('time:long-timers', function (NotifyLongRunningTimers $notify) {
    $this->info('Notified '.$notify->handle().' people about long-running timers.');
})->purpose('Email people whose timer has been running for more than 12 hours');

Artisan::command('time:remind-timesheets', function (RemindTimesheets $remind) {
    $this->info('Reminded '.$remind->handle().' people to submit their timesheet.');
})->purpose('Remind people to submit their week on the last work day');

Schedule::command('time:long-timers')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('time:remind-timesheets')->hourly()->withoutOverlapping();
