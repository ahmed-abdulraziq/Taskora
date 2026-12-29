<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Blocked by" links between tasks of the same company. A task can't wait
 * for itself, and no chain of links may come back to where it started
 * (A waits for B, B waits for A).
 */
class ManageDependency
{
    public function __construct(private ActivityLog $log) {}

    public function add(Task $task, Task $blocker): void
    {
        if ($task->id === $blocker->id || $task->company_id !== $blocker->company_id) {
            throw ValidationException::withMessages(['depends_on_id' => __('tasks.errors.dependency_self')]);
        }

        if ($this->reaches($blocker->id, $task->id)) {
            throw ValidationException::withMessages(['depends_on_id' => __('tasks.errors.dependency_cycle')]);
        }

        $changes = $task->blockers()->syncWithoutDetaching([$blocker->id]);

        if ($changes['attached'] !== []) {
            $this->log->task($task, ActivityLog::TASK_BLOCKER, ['added' => true, 'blocker' => $this->ref($blocker)]);
        }
    }

    public function remove(Task $task, Task $blocker): void
    {
        if ($task->blockers()->detach($blocker->id) > 0) {
            $this->log->task($task, ActivityLog::TASK_BLOCKER, ['added' => false, 'blocker' => $this->ref($blocker)]);
        }
    }

    /**
     * The blocker's reference, read without loading its whole project.
     */
    private function ref(Task $blocker): string
    {
        $key = Project::query()->whereKey($blocker->project_id)->value('key');

        return $key.'-'.$blocker->number;
    }

    /**
     * Whether $from already waits, directly or through others, for $to.
     */
    private function reaches(int $from, int $to): bool
    {
        $seen = [];
        $queue = [$from];

        while ($queue) {
            $current = array_shift($queue);

            if ($current === $to) {
                return true;
            }

            if (isset($seen[$current])) {
                continue;
            }

            $seen[$current] = true;

            foreach (DB::table('task_dependencies')->where('task_id', $current)->pluck('depends_on_id') as $next) {
                $queue[] = (int) $next;
            }
        }

        return false;
    }
}
