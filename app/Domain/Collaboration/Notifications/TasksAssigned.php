<?php

namespace App\Domain\Collaboration\Notifications;

use App\Domain\Collaboration\Support\NotificationPreferences;
use App\Domain\Projects\Models\Project;

/**
 * Someone assigned you to many of a project's tasks at once.
 */
class TasksAssigned extends WorkNotification
{
    public function __construct(public Project $project, public int $count, public ?string $by) {}

    public function kind(): string
    {
        return NotificationPreferences::ASSIGNED;
    }

    public function data(): array
    {
        return [
            'company_id' => $this->project->company_id,
            'project_key' => $this->project->key,
            'title' => $this->project->name,
            'count' => $this->count,
            'by' => $this->by,
        ];
    }
}
