<?php

namespace App\Domain\Collaboration\Notifications;

use App\Domain\Collaboration\Support\NotificationPreferences;
use App\Domain\Tasks\Models\Task;

/**
 * A task you're assigned to is due soon (tomorrow by default).
 */
class TaskDueSoon extends WorkNotification
{
    public function __construct(public Task $task, public string $projectKey) {}

    public function kind(): string
    {
        return NotificationPreferences::DUE_SOON;
    }

    public function data(): array
    {
        return [
            'company_id' => $this->task->company_id,
            'task_id' => $this->task->id,
            'project_key' => $this->projectKey,
            'number' => $this->task->number,
            'title' => $this->task->title,
            'due_on' => $this->task->due_on?->toDateString(),
        ];
    }
}
