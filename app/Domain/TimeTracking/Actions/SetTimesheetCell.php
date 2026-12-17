<?php

namespace App\Domain\TimeTracking\Actions;

use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Enums\TimeEntrySource;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\TimesheetLock;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Typing in a timesheet cell sets the total time for that task on that
 * day. More time adds a manual entry for the difference; less time
 * shortens that day's entries, newest first, and removes the ones that
 * reach zero. A running timer is never touched.
 */
class SetTimesheetCell
{
    public function __construct(private TimesheetLock $lock) {}

    public function handle(User $user, Task $task, string $day, int $minutes): int
    {
        $this->lock->assertOpen($user->id, $day, 'day');

        return DB::transaction(function () use ($user, $task, $day, $minutes) {
            $entries = TimeEntry::query()
                ->where('user_id', $user->id)
                ->where('task_id', $task->id)
                ->whereDate('spent_on', $day)
                ->finished()
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $current = (int) $entries->sum('duration_seconds');
            $target = $minutes * 60;

            if ($target > $current) {
                TimeEntry::query()->create([
                    'user_id' => $user->id,
                    'project_id' => $task->project_id,
                    'task_id' => $task->id,
                    'spent_on' => $day,
                    'duration_seconds' => $target - $current,
                    'source' => TimeEntrySource::Manual,
                ]);
            }

            $excess = $current - $target;

            foreach ($entries as $entry) {
                if ($excess <= 0) {
                    break;
                }

                if ($entry->duration_seconds <= $excess) {
                    $excess -= $entry->duration_seconds;
                    $entry->delete();
                } else {
                    $entry->duration_seconds -= $excess;
                    $entry->save();
                    $excess = 0;
                }
            }

            return $target;
        });
    }
}
