<?php

use App\Domain\Chat\Actions\ChatHousekeeping;
use App\Domain\Files\Actions\FileLifecycle;
use App\Domain\Meetings\Actions\RemindMeetings;
use App\Domain\TimeTracking\Actions\NotifyLongRunningTimers;
use App\Domain\TimeTracking\Actions\RemindTimesheets;
use App\Support\ProductionCheck;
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

Artisan::command('files:prune', function (FileLifecycle $files) {
    $done = $files->prune();
    $this->info("Removed {$done['shares']} expired shares and {$done['purged']} items from the trash.");
})->purpose('End expired file shares and empty trash older than 30 days');

Artisan::command('meetings:remind', function (RemindMeetings $remind) {
    $this->info('Sent '.$remind->handle().' meeting reminders.');
})->purpose('Email attendees 15 minutes before their meetings');

Artisan::command('chat:digest', function (ChatHousekeeping $chat) {
    $this->info('Sent '.$chat->digest().' chat digests.');
})->purpose('Email unread direct messages and mentions as one digest');

Artisan::command('chat:prune', function (ChatHousekeeping $chat) {
    $this->info('Deleted '.$chat->prune().' messages past their company\'s retention.');
})->purpose('Delete chat messages older than each company keeps them');

Artisan::command('taskora:prod-check', function (ProductionCheck $check) {
    $result = $check->run();

    foreach ($result['errors'] as $error) {
        $this->error('✗ '.$error);
    }

    foreach ($result['warnings'] as $warning) {
        $this->warn('! '.$warning);
    }

    if ($result['errors'] === []) {
        $this->info('Ready for production.');

        return 0;
    }

    return 1;
})->purpose('Fail if the settings are not safe for production');

Schedule::command('sanctum:prune-expired --hours=24')->daily()->withoutOverlapping();
Schedule::command('chat:digest')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('chat:prune')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('meetings:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('files:prune')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('time:long-timers')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('time:remind-timesheets')->hourly()->withoutOverlapping();
