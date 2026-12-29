<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Erp\Support\FinancialRecords;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a task with its subtasks. Its number isn't reused.
 */
class DeleteTask
{
    public function __construct(private FinancialRecords $records) {}

    public function handle(Task $task): void
    {
        $this->records->assertTaskDeletable($task);

        DB::transaction(function () use ($task) {
            $task->subtasks()->get()->each->delete();
            $task->delete();
        });
    }
}
