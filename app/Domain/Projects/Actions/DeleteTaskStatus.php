<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Enums\StatusCategory;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a status. Its tasks must move to another status of the same
 * project first, and the last "done" status can't go.
 */
class DeleteTaskStatus
{
    public function handle(TaskStatus $status, ?int $moveToId): void
    {
        $project = $status->project;

        if ($status->category === StatusCategory::Done
            && $project->statuses()->where('category', StatusCategory::Done)->count() <= 1) {
            throw ValidationException::withMessages(['status' => __('projects.errors.last_done_status')]);
        }

        $hasTasks = Task::withoutGlobalScopes()->where('status_id', $status->id)->exists();
        $target = $moveToId ? $project->statuses()->whereKey($moveToId)->whereKeyNot($status->id)->first() : null;

        if ($hasTasks && ! $target) {
            throw ValidationException::withMessages(['move_to' => __('projects.errors.status_has_tasks')]);
        }

        DB::transaction(function () use ($status, $target) {
            if ($target) {
                // One by one, so completed_at and progress follow the move.
                Task::withoutGlobalScopes()->where('status_id', $status->id)->get()
                    ->each(fn (Task $task) => $task->forceFill(['status_id' => $target->id])->save());
            }

            $status->delete();
        });
    }
}
