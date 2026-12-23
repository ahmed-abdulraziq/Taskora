<?php

namespace App\Domain\Collaboration\Actions;

use App\Domain\Collaboration\Notifications\TaskDueSoon;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Actions\PostToChannel;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Support\CompanyCalendar;

/**
 * Tells the people assigned to an open task that it's due soon: today or
 * within the next due_soon_days work days in the company's time zone
 * (T-403). Reminders go out on work days only (T-118): the last one before
 * a weekend or a holiday also covers what's due during it. Once per due
 * date: moving the date sends a new reminder.
 */
class RemindDueTasks
{
    public function __construct(private CurrentCompany $current, private CompanyCalendar $calendar, private PostToChannel $channel) {}

    /**
     * @return int reminders sent
     */
    public function handle(): int
    {
        $sent = 0;

        Company::query()->orderBy('id')->chunkById(100, function ($companies) use (&$sent) {
            foreach ($companies as $company) {
                $sent += (int) $this->current->runAs($company, fn () => $this->remindIn());
            }
        });

        return $sent;
    }

    private function remindIn(): int
    {
        $today = $this->calendar->today();

        if (! $this->calendar->isWorkDay($today)) {
            return 0;
        }

        // Up to the day before the work day after the window.
        $until = $this->calendar->workDaysAfter($today, max(0, (int) config('taskora.notifications.due_soon_days', 1)) + 1)->subDay();
        $sent = 0;

        $tasks = Task::query()
            ->with(['project', 'assignees'])
            ->whereNull('completed_at')
            // Compared as text so SQLite's stored times don't drop the last day.
            ->where('due_on', '>=', $today->toDateString())
            ->where('due_on', '<', $until->addDay()->toDateString())
            ->where(fn ($q) => $q->whereNull('due_reminded_on')->orWhereColumn('due_reminded_on', '!=', 'due_on'))
            ->whereHas('assignees')
            ->whereHas('project', fn ($q) => $q->whereNull('archived_at'))
            ->get();

        foreach ($tasks as $task) {
            foreach ($task->assignees as $person) {
                $person->notify(new TaskDueSoon($task, $task->project->key));
                $sent++;
            }

            // The project's Teams channel hears it too (T-506).
            if ($task->parent_id === null) {
                $this->channel->task($task, 'due_soon');
            }

            // Quietly: a reminder is not a change to the task.
            $task->forceFill(['due_reminded_on' => $task->due_on])->saveQuietly();
        }

        return $sent;
    }
}
