<?php

use App\Domain\Assets\Actions\RemindAssets;
use App\Domain\Chat\Actions\ChatHousekeeping;
use App\Domain\Collaboration\Actions\RemindDueTasks;
use App\Domain\Collaboration\Actions\SendNotificationDigests;
use App\Domain\Companies\Actions\DeleteCompany;
use App\Domain\Companies\Jobs\ExportCompany;
use App\Domain\Erp\Actions\RemindClients;
use App\Domain\Erp\Actions\RemindContracts;
use App\Domain\Erp\Actions\RemindLeads;
use App\Domain\Erp\Actions\RepeatStatement;
use App\Domain\Files\Actions\FileLifecycle;
use App\Domain\Files\Support\FileStorage;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Identity\Models\SecurityEvent;
use App\Domain\Meetings\Actions\CheckMeetingConnections;
use App\Domain\Meetings\Actions\RemindMeetings;
use App\Domain\Meetings\Actions\SyncMeetingAttendance;
use App\Domain\Meetings\Jobs\SyncAttendance;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Platform\Models\PlatformAuditLog;
use App\Domain\Projects\Actions\ManageProjectBudget;
use App\Domain\Sprints\Actions\SprintSnapshots;
use App\Domain\Tasks\Actions\RepeatTask;
use App\Domain\TimeTracking\Actions\NotifyLongRunningTimers;
use App\Domain\TimeTracking\Actions\RemindTimesheets;
use App\Models\User;
use App\Support\Backup\Backups;
use App\Support\Health\Health;
use App\Support\Health\QueueHeartbeat;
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

Artisan::command('notifications:digest', function (SendNotificationDigests $digests) {
    $this->info('Sent '.$digests->handle().' notification emails.');
})->purpose('Email each person what is still unread in their notifications, in one email');

Artisan::command('tasks:remind-due', function (RemindDueTasks $remind) {
    $this->info('Sent '.$remind->handle().' due date reminders.');
})->purpose('Tell the people assigned to an open task that it is due soon');

Artisan::command('tasks:repeat', function (RepeatTask $repeat) {
    $this->info('Made '.$repeat->due().' repeating tasks.');
})->purpose('Make the next of each repeating task whose day has come');

Artisan::command('sprints:snapshot', function (SprintSnapshots $snapshots) {
    $this->info('Recorded '.$snapshots->handle().' running sprints.');
})->purpose('Record what is left of each running sprint today, for its burndown');

Artisan::command('meetings:remind', function (RemindMeetings $remind) {
    $this->info('Sent '.$remind->handle().' meeting reminders.');
})->purpose('Email attendees 15 minutes before their meetings');

Artisan::command('meetings:sync-attendance', function (SyncMeetingAttendance $sync) {
    $count = 0;

    $sync->due()->select(['id', 'company_id'])->orderBy('id')->each(function (Meeting $meeting) use (&$count) {
        SyncAttendance::dispatch($meeting->company_id, $meeting->id);
        $count++;
    });

    $this->info('Queued '.$count.' attendance reads.');
})->purpose('Read Teams attendance reports after meetings end');

Artisan::command('meetings:check-connections', function (CheckMeetingConnections $check) {
    $this->info('Reminded '.$check->handle().' companies about secrets running out.');
})->purpose('Remind admins 30 days before their Teams app secret runs out');

Artisan::command('assets:remind', function (RemindAssets $remind) {
    $this->info('Reminded '.$remind->handle().' people to give something back.');
})->purpose('Email people the day before they give something back');

Artisan::command('erp:remind-contracts', function (RemindContracts $remind) {
    $this->info('Told people about '.$remind->handle().' contracts, trial periods and IDs that run out soon.');
})->purpose('Email whoever runs contracts about what runs out soon');

Artisan::command('erp:remind-clients', function (RemindClients $remind) {
    $this->info('Reminded '.$remind->handle().' clients of what they are late to pay.');
})->purpose('Email clients of companies that turned it on about overdue statements');

Artisan::command('erp:remind-leads', function (RemindLeads $remind) {
    $this->info('Told people about '.$remind->handle().' possible clients to get back to.');
})->purpose('Email people the possible clients they are to get back to today');

Artisan::command('projects:check-budgets', function (ManageProjectBudget $budgets) {
    $this->info('Told people about '.$budgets->check().' budgets.');
})->purpose('Tell project leads when 80% of a budget is spent, and all of it');

Artisan::command('erp:repeat-statements', function (RepeatStatement $repeat) {
    $this->info('Wrote '.$repeat->due().' repeating statements.');
})->purpose('Write the drafts of statements whose day to repeat has come');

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

    $this->info("Removed {$removed} exports.");
})->purpose('Delete company and personal exports whose download link has run out');

Artisan::command('taskora:super-admin {email : The person’s email} {--revoke : Take the access away}', function () {
    $email = $this->argument('email');
    $user = is_string($email) ? User::query()->where('email', strtolower($email))->whereNull('anonymized_at')->first() : null;

    if (! $user) {
        $this->error('Nobody has that email.');

        return 1;
    }

    $revoke = (bool) $this->option('revoke');
    $user->forceFill(['super_admin_at' => $revoke ? null : now()])->save();
    PlatformAuditLog::record(null, $revoke ? 'admin.revoked' : 'admin.granted', $user, ['via' => 'command line']);

    $this->info($revoke
        ? "{$user->email} can no longer open the platform admin panel."
        : "{$user->email} can open the platform admin panel at /admin, once two-factor sign-in is on.");

    return 0;
})->purpose('Let someone open the platform admin panel (or stop them with --revoke)');

Artisan::command('taskora:purge-deleted', function (DeleteCompany $companies, DeleteAccount $accounts) {
    $this->info('Erased '.$accounts->purge().' accounts and queued '.$companies->purge().' companies for erasing.');
})->purpose('Erase the accounts and companies deleted more than 14 days ago');

Artisan::command('taskora:backup {--keep-old : Skip deleting backups older than TASKORA_BACKUP_KEEP_DAYS}', function (Backups $backups) {
    $name = $backups->create();
    $this->info('Backed up to '.$name.' on the "'.config('taskora.backup.disk').'" disk.');

    if (! $this->option('keep-old')) {
        $this->info('Deleted '.$backups->prune().' old backups.');
    }
})->purpose('Back up the database and the stored files');

Artisan::command('taskora:restore {backup? : The backup’s name; the newest when left out} {--database-only : Leave the stored files as they are} {--strict : Fail when a table’s rows differ from the backup’s} {--force : Restore without asking}', function (Backups $backups) {
    $given = $this->argument('backup');
    $name = is_string($given) && $given !== '' ? $given : ($backups->all()[0]['name'] ?? '');

    if ($name === '') {
        $this->error('There are no backups on the "'.config('taskora.backup.disk').'" disk.');

        return 1;
    }

    if (! $this->option('force') && ! $this->confirm("Replace the whole database with {$name}? Everything since is lost.")) {
        return 1;
    }

    $result = $backups->restore($name, ! $this->option('database-only'));
    $this->call('cache:clear');

    foreach ($result['differences'] as $table => [$then, $now]) {
        $this->warn("{$table}: ".($then ?? 'no table').' rows in the backup, '.($now ?? 'no table').' now.');
    }

    if ($this->option('strict') && $result['differences'] !== []) {
        $this->error('Some tables differ from the backup.');

        return 1;
    }

    $this->info("Restored {$name}, made {$result['created_at']}. Run php artisan queue:restart, then php artisan up.");

    return 0;
})->purpose('Restore a backup of the database and the stored files');

Artisan::command('taskora:health', function (Health $health, Backups $backups) {
    $healthy = true;

    foreach ($health->check() as $name => $problem) {
        if ($problem === null) {
            $this->info("✓ {$name}");
        } else {
            $this->error("✗ {$name}: {$problem}");
            $healthy = false;
        }
    }

    if (config('taskora.backup.enabled')) {
        $latest = $backups->all()[0] ?? null;

        if (! $latest || $latest['created_at']->lt(now()->subHours(26))) {
            $this->error('✗ backup: '.($latest ? 'the newest is from '.$latest['created_at']->toDateTimeString() : 'none yet'));
            $healthy = false;
        } else {
            $this->info("✓ backup: {$latest['name']}");
        }
    }

    return $healthy ? 0 : 1;
})->purpose('Check the database, cache, files disk, heartbeats and the newest backup');

Schedule::command('sanctum:prune-expired --hours=24')->daily()->withoutOverlapping();
Schedule::command('companies:prune-exports')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('taskora:purge-deleted')->hourly()->withoutOverlapping();

if (config('taskora.backup.enabled')) {
    Schedule::command('taskora:backup')->dailyAt((string) config('taskora.backup.at', '01:30'))->withoutOverlapping();
}

// Heartbeats for /up (H15): proof that the scheduler and a queue worker run.
if (config('taskora.health.heartbeats')) {
    Schedule::call(fn () => app(Health::class)->beat('scheduler'))->everyMinute()->name('health:scheduler');
    Schedule::job(new QueueHeartbeat)->everyMinute()->name('health:queue');
}
Schedule::command('model:prune', ['--model' => [SecurityEvent::class]])->dailyAt('02:30')->withoutOverlapping();
Schedule::command('chat:digest')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('notifications:digest')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('tasks:repeat')->hourly()->withoutOverlapping();
Schedule::command('tasks:remind-due')->hourly()->withoutOverlapping();
Schedule::command('sprints:snapshot')->hourly()->withoutOverlapping();
Schedule::command('chat:prune')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('meetings:remind')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('meetings:sync-attendance')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('meetings:check-connections')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('assets:remind')->dailyAt('07:15')->withoutOverlapping();
Schedule::command('erp:remind-contracts')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('projects:check-budgets')->hourly()->withoutOverlapping();
Schedule::command('erp:repeat-statements')->hourly()->withoutOverlapping();
Schedule::command('erp:remind-leads')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('erp:remind-clients')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('files:prune')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('time:long-timers')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('time:remind-timesheets')->hourly()->withoutOverlapping();
