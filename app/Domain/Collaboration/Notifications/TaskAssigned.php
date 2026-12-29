<?php

namespace App\Domain\Collaboration\Notifications;

use App\Domain\Collaboration\Support\NotificationPreferences;
use App\Domain\Tasks\Models\Task;

/**
 * Someone assigned you to a task.
 */
class TaskAssigned extends WorkNotification
{
    public function __construct(public Task $task, public string $projectKey, public ?string $by) {}

    public function kind(): string
    {
        return NotificationPreferences::ASSIGNED;
    }

    public function data(): array
    {
        return [
            'company_id' => $this->task->company_id,
            'task_id' => $this->task->id,
            'project_key' => $this->projectKey,
            'number' => $this->task->number,
            'title' => $this->task->title,
            'by' => $this->by,
        ];
    }
}
