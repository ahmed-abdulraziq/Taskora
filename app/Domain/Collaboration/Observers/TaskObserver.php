<?php

namespace App\Domain\Collaboration\Observers;

use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Collaboration\Support\LiveUpdates;
use App\Domain\Projects\Actions\PostToChannel;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\TaskField;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Support\BulkTasks;
use BackedEnum;
use DateTimeInterface;

/**
 * Logs what happens to a task (T-402), tells open Boards about it (T-404)
 * and the project's Teams channel when it's added or done (T-506),
 * whichever screen, API call or job made the change.
 */
class TaskObserver
{
    /** Fields whose old and new values are logged. */
    private const FIELDS = ['title', 'type', 'priority', 'story_points', 'estimate_minutes', 'starts_on', 'due_on'];

    public function __construct(private ActivityLog $log, private LiveUpdates $live, private PostToChannel $channel, private BulkTasks $bulk) {}

    public function created(Task $task): void
    {
        $this->log->task($task, ActivityLog::TASK_CREATED, ['parent_id' => $task->parent_id], $task->created_by);
        $this->live->project($task->company_id, $task->project_id, 'task', $task->id);

        // The project's Teams channel hears about tasks, not subtasks (T-506),
        // nor about each of many added at once.
        if ($task->parent_id === null && ! $this->bulk->running()) {
            $this->channel->task($task, 'created');
        }
    }

    public function updated(Task $task): void
    {
        $changes = $task->getChanges();
        $this->live->project($task->company_id, $task->project_id, 'task', $task->id);

        if (array_key_exists('completed_at', $changes) && $task->completed_at !== null && $task->getOriginal('completed_at') === null && $task->parent_id === null) {
            $this->channel->task($task, 'completed');
        }

        if (array_key_exists('status_id', $changes)) {
            $names = TaskStatus::query()->withoutGlobalScopes()
                ->whereKey([(int) $task->getOriginal('status_id'), $task->status_id])
                ->pluck('name', 'id');

            $this->log->task($task, ActivityLog::TASK_STATUS, [
                'from' => $names[(int) $task->getOriginal('status_id')] ?? null,
                'to' => $names[$task->status_id] ?? null,
                // For the performance page.
                'reopened' => $task->completed_at === null && $task->getOriginal('completed_at') !== null,
            ]);
        }

        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $changes)) {
                $this->log->task($task, ActivityLog::TASK_FIELD, [
                    'field' => $field,
                    'from' => $this->plain($task->getOriginal($field)),
                    'to' => $this->plain($task->getAttribute($field)),
                ]);
            }
        }

        if (array_key_exists('milestone_id', $changes)) {
            $names = Milestone::query()->withoutGlobalScopes()
                ->whereKey(array_filter([(int) $task->getOriginal('milestone_id'), (int) $task->milestone_id]))
                ->pluck('name', 'id');

            $this->log->task($task, ActivityLog::TASK_FIELD, [
                'field' => 'milestone',
                'from' => $names[(int) $task->getOriginal('milestone_id')] ?? null,
                'to' => $names[(int) $task->milestone_id] ?? null,
            ]);
        }

        if (array_key_exists('sprint_id', $changes)) {
            $names = Sprint::query()->withoutGlobalScopes()
                ->whereKey(array_filter([(int) $task->getOriginal('sprint_id'), (int) $task->sprint_id]))
                ->pluck('name', 'id');

            $this->log->task($task, ActivityLog::TASK_FIELD, [
                'field' => 'sprint',
                'from' => $names[(int) $task->getOriginal('sprint_id')] ?? null,
                'to' => $names[(int) $task->sprint_id] ?? null,
            ]);
        }

        if (array_key_exists('field_values', $changes)) {
            $before = $task->getOriginal('field_values') ?? [];
            $after = $task->field_values ?? [];
            $names = TaskField::query()->withoutGlobalScopes()->whereKey(array_keys($before + $after))->pluck('name', 'id');

            foreach ($names as $id => $name) {
                if (($before[$id] ?? null) !== ($after[$id] ?? null)) {
                    $this->log->task($task, ActivityLog::TASK_FIELD, ['field' => 'custom', 'name' => $name, 'from' => $before[$id] ?? null, 'to' => $after[$id] ?? null]);
                }
            }
        }

        // A description can be long: the log says it changed, not how.
        if (array_key_exists('description', $changes)) {
            $this->log->task($task, ActivityLog::TASK_FIELD, ['field' => 'description']);
        }
    }

    public function deleted(Task $task): void
    {
        $this->log->task($task, ActivityLog::TASK_DELETED);
        $this->live->project($task->company_id, $task->project_id, 'task');
    }

    private function plain(mixed $value): string|int|null
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_int($value), is_string($value) => $value,
            default => null,
        };
    }
}
