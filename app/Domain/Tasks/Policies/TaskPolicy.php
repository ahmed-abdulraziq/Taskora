<?php

namespace App\Domain\Tasks\Policies;

use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Models\User;

/**
 * A task's rights are its project's: who can see the project sees its
 * tasks, who can edit there edits them.
 */
class TaskPolicy
{
    public function __construct(private ProjectAccess $access) {}

    public function view(User $user, Task $task): bool
    {
        return $this->access->canView($user, $task->project);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->access->canEdit($user, $task->project);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->access->canEdit($user, $task->project);
    }

    /**
     * Track time on the task: whoever works on the project (Leads and
     * Members). Viewers and Guests don't track time.
     */
    public function logTime(User $user, Task $task): bool
    {
        return $this->access->canEdit($user, $task->project);
    }
}
