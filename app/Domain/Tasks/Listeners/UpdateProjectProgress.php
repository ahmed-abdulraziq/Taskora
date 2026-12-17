<?php

namespace App\Domain\Tasks\Listeners;

use App\Domain\Projects\Actions\CalculateProjectProgress;
use App\Domain\Tasks\Events\TaskChanged;

/**
 * Keeps projects.progress current. Runs in the same request (not queued),
 * so the new number is there as soon as the page reloads.
 */
class UpdateProjectProgress
{
    public function __construct(private CalculateProjectProgress $calculate) {}

    public function handle(TaskChanged $event): void
    {
        $task = $event->task;

        // Only what can move the number: a new or deleted task, its status,
        // its points, or turning into a subtask.
        if ($task->exists && ! $task->wasRecentlyCreated && ! $task->wasChanged(['status_id', 'story_points', 'parent_id', 'completed_at'])) {
            return;
        }

        $this->calculate->handle($task->project_id);
    }
}
