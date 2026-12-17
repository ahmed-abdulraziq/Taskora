<?php

namespace App\Http\Resources\V1;

use App\Domain\TimeTracking\Models\TimeEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeEntry
 */
class TimeEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'task_id' => $this->task_id,
            'project_id' => $this->project_id,
            'spent_on' => $this->spent_on->toDateString(),
            'started_at' => $this->started_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'seconds' => $this->elapsedSeconds(),
            'running' => $this->isRunning(),
            'source' => $this->source->value,
            'note' => $this->note,
            'billable' => $this->billable,
            'user' => $this->whenLoaded('user', fn () => $this->user->only(['id', 'name', 'avatar_url'])),
            'task' => $this->whenLoaded('task', fn () => [
                'id' => $this->task->id,
                'ref' => $this->task->relationLoaded('project') ? $this->task->ref : null,
                'title' => $this->task->title,
                'estimate_minutes' => $this->task->estimate_minutes,
                'project' => $this->task->relationLoaded('project')
                    ? $this->task->project->only(['id', 'key', 'name', 'color'])
                    : null,
            ]),
        ];
    }
}
