<?php

namespace App\Http\Resources\V1;

use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskField;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'icon' => $this->icon,
            'color' => $this->color,
            'status' => $this->status->value,
            'client_id' => $this->client_id,
            'client' => $this->whenLoaded('client', fn () => $this->client ? ['id' => $this->client->id, 'name' => $this->client->name] : null),
            'billable' => (bool) $this->billable,
            'github_merge_status_id' => $this->github_merge_status_id,
            'starts_on' => $this->starts_on?->toDateString(),
            'due_on' => $this->due_on?->toDateString(),
            'progress' => $this->progress,
            'archived' => $this->archived_at !== null,
            'archived_at' => $this->archived_at?->toIso8601String(),
            'tasks_count' => $this->whenCounted('tasks'),
            'open_tasks_count' => $this->whenCounted('openTasks'),
            'teams' => $this->whenLoaded('teams', fn () => $this->teams->map(fn ($t) => $t->only(['id', 'name', 'color']))->values()),
            'members' => $this->whenLoaded('members', fn () => $this->members->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'avatar_url' => $u->avatar_url,
                'role' => $u->getRelationValue('membership')->role->value,
            ])->values()),
            'statuses' => $this->whenLoaded('statuses', fn () => TaskStatusResource::collection($this->statuses)->resolve()),
            'labels' => $this->whenLoaded('labels', fn () => LabelResource::collection($this->labels)->resolve()),
            'task_fields' => $this->whenLoaded('taskFields', fn () => $this->taskFields->map(fn (TaskField $f) => $f->present())->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
