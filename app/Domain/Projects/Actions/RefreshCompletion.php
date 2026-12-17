<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Models\Task;

/**
 * After a status changes category, sets or clears completed_at on its
 * tasks and recalculates the project's progress.
 */
class RefreshCompletion
{
    public function __construct(private CalculateProjectProgress $progress) {}

    public function handle(TaskStatus $status): void
    {
        $tasks = Task::withoutGlobalScopes()->where('status_id', $status->id);

        $status->category->isDone()
            ? $tasks->whereNull('completed_at')->update(['completed_at' => now()])
            : $tasks->whereNotNull('completed_at')->update(['completed_at' => null]);

        $this->progress->handle($status->project_id);
    }
}
