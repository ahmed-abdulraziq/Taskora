<?php

namespace App\Http\Resources\V1;

use App\Domain\Projects\Models\TaskStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TaskStatus
 */
class TaskStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'color' => $this->color,
            'category' => $this->category->value,
            'position' => $this->position,
            'tasks_count' => $this->whenCounted('tasks'),
        ];
    }
}
