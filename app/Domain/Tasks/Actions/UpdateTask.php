<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Support\FieldValues;

/**
 * Changes one or more fields of a task. The drawer saves each field on its
 * own, so every key is optional.
 */
class UpdateTask
{
    public const FIELDS = [
        'title', 'description', 'type', 'priority', 'story_points', 'estimate_minutes',
        'starts_on', 'due_on',
    ];

    public function __construct(private TaskRelations $relations, private FieldValues $fields) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Task $task, array $data): Task
    {
        $task->fill(array_intersect_key($data, array_flip(self::FIELDS)));

        if (array_key_exists('milestone_id', $data)) {
            $task->milestone_id = $this->relations->milestoneId($task->project, $data['milestone_id'] === null ? null : (int) $data['milestone_id']);
        }

        $sprintMoved = false;

        if (array_key_exists('sprint_id', $data)) {
            $task->sprint_id = $this->relations->sprintId($task->project, $data['sprint_id'] === null ? null : (int) $data['sprint_id']);
            $sprintMoved = $task->isDirty('sprint_id');
        }

        if (array_key_exists('status_id', $data) && $data['status_id'] !== null) {
            $task->status_id = $this->relations->statusId($task->project, (int) $data['status_id']);
        }

        if (is_array($data['fields'] ?? null)) {
            $task->field_values = $this->fields->merge($task->project, $data['fields'], $task->field_values ?? []);
        }

        $task->save();

        // A task's subtasks go with it into a sprint or back to the backlog.
        if ($sprintMoved && $task->parent_id === null) {
            Task::query()->where('parent_id', $task->id)->update(['sprint_id' => $task->sprint_id]);
        }

        if (array_key_exists('assignee_ids', $data)) {
            $this->relations->syncAssignees($task, array_map('intval', (array) $data['assignee_ids']));
        }

        if (array_key_exists('label_ids', $data)) {
            $this->relations->syncLabels($task, array_map('intval', (array) $data['label_ids']));
        }

        return $task;
    }
}
