<?php

use App\Domain\Chat\Actions\ChatHousekeeping;
use App\Domain\Companies\Jobs\ExportCompany;
use App\Domain\Files\Actions\FileLifecycle;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Identity\Models\SecurityEvent;
use App\Domain\Meetings\Actions\RemindMeetings;
use App\Domain\TimeTracking\Actions\NotifyLongRunningTimers;
use App\Domain\TimeTracking\Actions\RemindTimesheets;
use App\Support\PageTimings;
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

Artisan::command('taskora:perf {--companies=3 : How many companies to measure, from the biggest down} {--runs=3 : Requests per page; the median counts} {--json= : Also write the results to this file}', function (PageTimings $timings) {
    $rows = [];

    foreach ($timings->samples((int) $this->option('companies')) as $sample) {
        $company = $sample['company'];
        $pages = $timings->pagesFor($company);

        foreach ($sample['people'] as $role => $user) {
            foreach ($timings->measure($user, $pages, (int) $this->option('runs')) as $row) {
                $rows[] = ['company' => $company->slug, 'people' => $company->memberships()->count(), 'as' => $role, ...$row];
            }
        }
    }

    $this->table(
        ['Company', 'People', 'As', 'Page', 'Status', 'ms', 'Queries', 'Query ms', 'Same query'],
        array_map(fn (array $r) => [$r['company'], $r['people'], $r['as'], $r['page'], $r['status'], $r['ms'], $r['queries'], $r['query_ms'], $r['repeated']], $rows),
    );

    foreach ($rows as $r) {
        if ($r['repeated'] >= 10) {
            $this->warn("{$r['page']} ({$r['as']}, {$r['company']}) ran this {$r['repeated']} times: ".mb_substr($r['repeated_sql'], 0, 240));
        }
    }

    $path = $this->option('json');

    if (is_string($path) && $path !== '') {
        file_put_contents($path, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    // 403 is fine: not every page is open to a Member (approvals, say).
    return collect($rows)->contains(fn (array $r) => ! in_array($r['status'], [200, 403], true)) ? 1 : 0;
})->purpose('Time the main pages and count their queries (after LoadTestSeeder)');

Artisan::command('companies:prune-exports', function (FileStorage $storage) {
    $disk = $storage->disk();
    $cutoff = now()->subHours(ExportCompany::LINK_HOURS)->getTimestamp();
    $removed = 0;

    foreach ($disk->allFiles('exports') as $path) {
        if ($disk->lastModified($path) < $cutoff) {
            $disk->delete($path);
            $removed++;
        }
    }

    $this->info("Removed {$removed} company exports.");
})->purpose('Delete company exports whose download link has run out');

Schedule::command('sanctum:prune-expired --hours=24')->daily()->withoutOverlapping();
Schedule::command('companies:prune-exports')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [SecurityEvent::class]])->dailyAt('02:30')->withoutOverlapping();
Schedule::command('chat:digest')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('chat:prune')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('meetings:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('files:prune')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('time:long-timers')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('time:remind-timesheets')->hourly()->withoutOverlapping();
