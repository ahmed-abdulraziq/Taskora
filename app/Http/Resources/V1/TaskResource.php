<?php

namespace App\Http\Resources\V1;

use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Support\Workload;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->whenLoaded('project', fn () => $this->ref),
            'number' => $this->number,
            'project_id' => $this->project_id,
            'parent_id' => $this->parent_id,
            'milestone_id' => $this->milestone_id,
            'sprint_id' => $this->sprint_id,
            'status_id' => $this->status_id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type->value,
            'priority' => $this->priority->value,
            'story_points' => $this->story_points,
            'estimate_minutes' => $this->estimate_minutes,
            'starts_on' => $this->starts_on?->toDateString(),
            'due_on' => $this->due_on?->toDateString(),
            // The project's own fields, by their id.
            'fields' => (object) ($this->field_values ?? []),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'is_done' => $this->completed_at !== null,
            'is_overdue' => app(Workload::class)->isOverdue($this->resource),
            'is_blocked' => $this->when(
                $this->resource->relationLoaded('blockers') || array_key_exists('has_open_blockers', $this->resource->getAttributes()),
                fn () => $this->isBlocked(),
            ),
            'repeat' => $this->whenLoaded('repeat', fn () => $this->repeat?->present()),
            'position' => $this->position,
            'project' => $this->whenLoaded('project', fn () => $this->project->only(['id', 'key', 'name', 'color', 'icon'])),
            'status' => $this->whenLoaded('status', fn () => (new TaskStatusResource($this->status))->resolve()),
            'assignees' => $this->whenLoaded('assignees', fn () => $this->assignees->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'avatar_url' => $u->avatar_url,
            ])->values()),
            'labels' => $this->whenLoaded('labels', fn () => LabelResource::collection($this->labels)->resolve()),
            'subtasks_count' => $this->whenCounted('subtasks'),
            'subtasks_done_count' => $this->whenCounted('subtasksDone'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
