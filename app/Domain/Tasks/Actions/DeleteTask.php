<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a task with its subtasks. Its number isn't reused.
 */
class DeleteTask
{
    public function handle(Task $task): void
    {
        DB::transaction(function () use ($task) {
            $task->subtasks()->get()->each->delete();
            $task->delete();
        });
    }
}
