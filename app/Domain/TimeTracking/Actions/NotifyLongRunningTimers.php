<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Notifications\LongRunningTimer;
use App\Models\User;

/**
 * Emails everyone whose timer has run longer than the limit (12 hours by
 * default), once per timer. Runs from the scheduler.
 */
class NotifyLongRunningTimers
{
    public function handle(): int
    {
        $hours = (int) config('taskora.time.long_timer_hours', 12);
        $sent = 0;

        TimeEntry::withoutGlobalScopes()
            ->whereNotNull('running_user_id')
            ->whereNull('long_running_notified_at')
            ->where('started_at', '<=', now()->subHours($hours))
            ->orderBy('id')
            ->chunkById(200, function ($entries) use (&$sent) {
                foreach ($entries as $entry) {
                    $user = User::query()->find($entry->user_id);
                    $company = Company::query()->find($entry->company_id);
                    $task = Task::withoutGlobalScopes()->with(['project' => fn ($q) => $q->withoutGlobalScopes()])->find($entry->task_id);

                    if ($user && $company && $task) {
                        $user->notify((new LongRunningTimer($entry, $company->slug, $task->ref))->locale($user->locale ?? $company->locale));
                        $sent++;
                    }

                    TimeEntry::withoutGlobalScopes()->whereKey($entry->id)->update(['long_running_notified_at' => now()]);
                }
            });

        return $sent;
    }
}
