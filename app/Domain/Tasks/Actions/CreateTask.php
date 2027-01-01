<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Support\FieldValues;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a task or a subtask. Numbers go up by one inside each project
 * (VTX-1, VTX-2...) and are never reused.
 */
class CreateTask
{
    public function __construct(private TaskRelations $relations, private FieldValues $fields) {}

    /**
     * @param  array<string, mixed>  $data  Validated input: title, and optionally description, type, priority, story_points, estimate_minutes, starts_on, due_on, status_id, parent_id, milestone_id, sprint_id, assignee_ids, label_ids
     */
    public function handle(Project $project, User $creator, array $data): Task
    {
        $parent = null;

        if (! empty($data['parent_id'])) {
            $parent = Task::query()->where('project_id', $project->id)->find((int) $data['parent_id']);

            // One level only: a subtask can't have subtasks of its own.
            if (! $parent || $parent->parent_id !== null) {
                throw ValidationException::withMessages(['parent_id' => __('tasks.errors.invalid_parent')]);
            }
        }

        $statusId = isset($data['status_id'])
            ? $this->relations->statusId($project, (int) $data['status_id'])
            : (int) $project->statuses()->value('id');

        // A subtask follows its parent's milestone unless told otherwise.
        $milestoneId = array_key_exists('milestone_id', $data)
            ? $this->relations->milestoneId($project, $data['milestone_id'] === null ? null : (int) $data['milestone_id'])
            : $parent?->milestone_id;

        // A subtask is always in its parent's sprint (T-501).
        $sprintId = $parent
            ? $parent->sprint_id
            : (array_key_exists('sprint_id', $data) ? $this->relations->sprintId($project, $data['sprint_id'] === null ? null : (int) $data['sprint_id']) : null);

        return DB::transaction(function () use ($project, $creator, $data, $parent, $statusId, $milestoneId, $sprintId) {
            // Lock the project row so two tasks created at once can't get
            // the same number.
            $locked = $project->newQuery()->withoutGlobalScopes()->lockForUpdate()->findOrFail($project->id);
            $number = $locked->task_counter + 1;
            $locked->forceFill(['task_counter' => $number])->save();

            $task = Task::create([
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'parent_id' => $parent?->id,
                'milestone_id' => $milestoneId,
                'sprint_id' => $sprintId,
                'status_id' => $statusId,
                'number' => $number,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'] ?? 'feature',
                'priority' => $data['priority'] ?? 'medium',
                'story_points' => $data['story_points'] ?? null,
                'estimate_minutes' => $data['estimate_minutes'] ?? null,
                'starts_on' => $data['starts_on'] ?? null,
                'due_on' => $data['due_on'] ?? null,
                'position' => (int) Task::withoutGlobalScopes()->where('project_id', $project->id)->max('position') + 1,
                'created_by' => $creator->id,
                // Copies of a task bring theirs as they were.
                'field_values' => empty($data['fields']) ? ($data['field_values'] ?? null) ?: null : $this->fields->merge($project, (array) $data['fields']),
            ]);

            if (! empty($data['assignee_ids'])) {
                $this->relations->syncAssignees($task, array_map('intval', (array) $data['assignee_ids']));
            }

            if (! empty($data['label_ids'])) {
                $this->relations->syncLabels($task, array_map('intval', (array) $data['label_ids']));
            }

            $task->setRelation('project', $project);

            return $task;
        });
    }
}
