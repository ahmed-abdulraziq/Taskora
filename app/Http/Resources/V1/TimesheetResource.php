<?php

namespace App\Http\Resources\V1;

use App\Domain\TimeTracking\Models\Timesheet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Timesheet
 */
class TimesheetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'week_start' => $this->week_start->toDateString(),
            'status' => $this->status->value,
            'total_seconds' => $this->total_seconds,
            'billable_seconds' => $this->when($this->resource->getAttribute('billable_seconds') !== null, fn () => (int) $this->resource->getAttribute('billable_seconds')),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_note' => $this->review_note,
            'user' => $this->whenLoaded('user', fn () => [
                ...$this->user->only(['id', 'name', 'avatar_url']),
                'job_title' => $this->user->getAttribute('job_title'),
                'department' => $this->user->getAttribute('department_name'),
            ]),
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer?->only(['id', 'name'])),
        ];
    }
}
