<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Membership;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use Illuminate\Validation\ValidationException;

/**
 * Checks and saves what a task points at: its status, assignees and
 * labels, all of which must belong to the task's own project.
 */
class TaskRelations
{
    public function statusId(Project $project, int $statusId): int
    {
        if (! $project->statuses()->whereKey($statusId)->exists()) {
            throw ValidationException::withMessages(['status_id' => __('tasks.errors.unknown_status')]);
        }

        return $statusId;
    }

    /**
     * Assignees must be active company members. Someone assigned who isn't
     * in the project yet joins it (Guests as Viewers).
     *
     * @param  array<int>  $userIds
     */
    public function syncAssignees(Task $task, array $userIds): void
    {
        $userIds = array_values(array_unique($userIds));
        $memberships = Membership::query()
            ->where('company_id', $task->company_id)
            ->where('status', 'active')
            ->whereIn('user_id', $userIds)
            ->get()
            ->keyBy('user_id');

        if ($memberships->count() !== count($userIds)) {
            throw ValidationException::withMessages(['assignee_ids' => __('companies.errors.unknown_member')]);
        }

        $project = $task->project;
        $inProject = $project->members()->whereIn('users.id', $userIds)->pluck('users.id')->all();

        foreach (array_diff($userIds, $inProject) as $userId) {
            $project->members()->attach($userId, [
                'role' => ($memberships[$userId]->role === CompanyRole::Guest ? ProjectRole::Viewer : ProjectRole::Member)->value,
            ]);
        }

        $task->assignees()->sync($userIds);
    }

    /**
     * @param  array<int>  $labelIds
     */
    public function syncLabels(Task $task, array $labelIds): void
    {
        $labelIds = array_values(array_unique($labelIds));
        $found = $task->project->labels()->whereKey($labelIds)->count();

        if ($found !== count($labelIds)) {
            throw ValidationException::withMessages(['label_ids' => __('tasks.errors.unknown_label')]);
        }

        $task->labels()->sync($labelIds);
    }
}
