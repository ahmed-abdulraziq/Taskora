<?php

namespace App\Domain\Tasks\Support;

use App\Domain\Collaboration\Notifications\TaskAssigned;
use App\Domain\Collaboration\Notifications\TasksAssigned;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Many tasks added to a project at once. The project's Teams channel
 * isn't told of each, and each person hears once about all of theirs.
 */
class BulkTasks
{
    private bool $running = false;

    /** @var array<int, array{count: int, task: Task}> */
    private array $assigned = [];

    public function running(): bool
    {
        return $this->running;
    }

    public function assigned(int $userId, Task $task): void
    {
        $this->assigned[$userId] = ['count' => ($this->assigned[$userId]['count'] ?? 0) + 1, 'task' => $task];
    }

    /**
     * @param  callable(): void  $work
     */
    public function run(Project $project, ?User $actor, callable $work): void
    {
        $this->running = true;

        try {
            $work();
        } finally {
            $this->running = false;
            $assigned = $this->assigned;
            $this->assigned = [];
        }

        DB::afterCommit(function () use ($assigned, $project, $actor) {
            $people = User::query()->whereKey(array_keys($assigned))->get()->keyBy('id');

            foreach ($assigned as $userId => ['count' => $count, 'task' => $task]) {
                $people->get($userId)?->notify($count === 1
                    ? new TaskAssigned($task, $project->key, $actor?->name)
                    : new TasksAssigned($project, $count, $actor?->name));
            }
        });
    }
}
