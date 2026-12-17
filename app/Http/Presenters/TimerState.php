<?php

namespace App\Http\Presenters;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;

/**
 * The user's running timer in the current company, for the widget at the
 * top of every page and for the API. The page counts up from started_at,
 * corrected by the gap between the server's clock and the device's.
 */
class TimerState
{
    public function __construct(private CurrentCompany $current) {}

    /**
     * @return array<string, mixed>|null
     */
    public function for(?User $user): ?array
    {
        if (! $user || ! $this->current->check()) {
            return null;
        }

        $entry = TimeEntry::query()
            ->with(['task:id,project_id,number,title', 'task.project:id,key,name,color'])
            ->where('running_user_id', $user->id)
            ->first();

        if (! $entry) {
            return null;
        }

        return [
            'id' => $entry->id,
            'started_at' => $entry->started_at?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'seconds' => $entry->elapsedSeconds(),
            'note' => $entry->note,
            'billable' => $entry->billable,
            'task' => [
                'id' => $entry->task->id,
                'ref' => $entry->task->ref,
                'title' => $entry->task->title,
                'project' => $entry->task->project->only(['id', 'key', 'name', 'color']),
            ],
        ];
    }
}
