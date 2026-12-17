<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\TimesheetLock;
use Illuminate\Validation\ValidationException;

/**
 * Changes an entry: its task, day, duration, note or billable flag. A
 * running timer keeps measuring itself, so only its note, task and flag
 * can change. Neither the old nor the new week may be closed.
 */
class UpdateTimeEntry
{
    public function __construct(private TimesheetLock $lock) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(TimeEntry $entry, array $data, ?Task $task = null): TimeEntry
    {
        $this->lock->assertOpen($entry->user_id, $entry->spent_on);

        if (isset($data['spent_on'])) {
            $this->lock->assertOpen($entry->user_id, (string) $data['spent_on']);
        }

        if ($entry->isRunning() && (isset($data['minutes']) || isset($data['spent_on']))) {
            throw ValidationException::withMessages(['minutes' => __('time.errors.running')]);
        }

        if ($task) {
            $entry->task_id = $task->id;
            $entry->project_id = $task->project_id;
        }

        if (array_key_exists('spent_on', $data) && $data['spent_on']) {
            $entry->setAttribute('spent_on', (string) $data['spent_on']);
        }

        if (array_key_exists('minutes', $data) && $data['minutes'] !== null) {
            $entry->duration_seconds = (int) $data['minutes'] * 60;
        }

        if (array_key_exists('note', $data)) {
            $entry->note = $data['note'];
        }

        if (array_key_exists('billable', $data)) {
            $entry->billable = (bool) $data['billable'];
        }

        $entry->save();

        return $entry;
    }
}
