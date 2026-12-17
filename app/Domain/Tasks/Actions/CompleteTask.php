<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Tasks\Enums\StatusCategory;
use App\Domain\Tasks\Models\Task;

/**
 * The checkbox in the project list: moves a task to the project's first
 * "done" status, or back to its first "to do" one.
 */
class CompleteTask
{
    public function handle(Task $task, bool $done = true): Task
    {
        $statuses = $task->project->statuses()->get();
        $target = $done
            ? $statuses->firstWhere('category', StatusCategory::Done)
            : ($statuses->firstWhere('category', StatusCategory::Todo) ?? $statuses->first(fn ($s) => $s->category !== StatusCategory::Done));

        if ($target && $target->id !== $task->status_id) {
            $task->status_id = $target->id;
            $task->save();
        }

        return $task;
    }
}
