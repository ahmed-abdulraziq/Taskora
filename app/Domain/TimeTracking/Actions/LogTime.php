<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Enums\TimeEntrySource;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\TimesheetLock;
use App\Models\User;

/**
 * Adds time by hand: a task, a day, how long, a note and whether it is
 * billable.
 */
class LogTime
{
    public function __construct(private TimesheetLock $lock) {}

    /**
     * @param  array<string, mixed>  $data  spent_on (Y-m-d), minutes, note, billable (left out: the project's)
     */
    public function handle(User $user, Task $task, array $data): TimeEntry
    {
        $this->lock->assertOpen($user->id, (string) $data['spent_on']);

        return TimeEntry::query()->create([
            'user_id' => $user->id,
            'project_id' => $task->project_id,
            'task_id' => $task->id,
            'spent_on' => (string) $data['spent_on'],
            'duration_seconds' => (int) $data['minutes'] * 60,
            'source' => TimeEntrySource::Manual,
            'note' => $data['note'] ?? null,
            'billable' => isset($data['billable']) ? (bool) $data['billable'] : (bool) $task->project->billable,
        ]);
    }
}
