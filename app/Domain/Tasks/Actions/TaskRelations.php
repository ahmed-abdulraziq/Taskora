<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Collaboration\Notifications\TaskAssigned;
use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Membership;
use App\Domain\Projects\Models\Label;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Support\BulkTasks;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Checks and saves what a task points at: its status, assignees and
 * labels, all of which must belong to the task's own project.
 */
class TaskRelations
{
    public function __construct(private ActivityLog $log, private BulkTasks $bulk, private ProjectAccess $access) {}

    public function statusId(Project $project, int $statusId): int
    {
        if (! $project->statuses()->whereKey($statusId)->exists()) {
            throw ValidationException::withMessages(['status_id' => __('tasks.errors.unknown_status')]);
        }

        return $statusId;
    }

    /**
     * A milestone must be one of the task's own project, or none.
     */
    public function milestoneId(Project $project, ?int $milestoneId): ?int
    {
        if ($milestoneId !== null && ! $project->milestones()->whereKey($milestoneId)->exists()) {
            throw ValidationException::withMessages(['milestone_id' => __('tasks.errors.unknown_milestone')]);
        }

        return $milestoneId;
    }

    /**
     * A sprint must be a planned or running one of the task's own project,
     * or none (the backlog). Completed sprints are history.
     */
    public function sprintId(Project $project, ?int $sprintId): ?int
    {
        if ($sprintId !== null && ! $project->sprints()->open()->whereKey($sprintId)->exists()) {
            throw ValidationException::withMessages(['sprint_id' => __('tasks.errors.unknown_sprint')]);
        }

        return $sprintId;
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

        $joining = array_diff($userIds, $inProject);
        $actor = Auth::user();

        // A freelancer gives tasks to the project's people, and brings
        // nobody else in.
        if ($joining !== [] && $actor && $this->access->isGuest($actor, $project->company_id)) {
            throw ValidationException::withMessages(['assignee_ids' => __('companies.errors.unknown_member')]);
        }

        foreach ($joining as $userId) {
            $project->members()->attach($userId, [
                'role' => ($memberships[$userId]->role === CompanyRole::Guest ? ProjectRole::Viewer : ProjectRole::Member)->value,
            ]);
        }

        $changes = $task->assignees()->sync($userIds);
        /** @var array<int, int> $attached */
        $attached = array_map('intval', $changes['attached']);
        /** @var array<int, int> $detached */
        $detached = array_map('intval', $changes['detached']);

        if ($attached === [] && $detached === []) {
            return;
        }

        $people = User::query()->whereKey([...$attached, ...$detached])->get()->keyBy('id');
        $names = fn (array $ids) => array_values(array_filter(array_map(fn (int $id) => $people[$id]->name ?? null, $ids)));

        if ($attached !== []) {
            $this->log->task($task, ActivityLog::TASK_ASSIGNED, ['users' => $names($attached)]);
        }

        if ($detached !== []) {
            $this->log->task($task, ActivityLog::TASK_UNASSIGNED, ['users' => $names($detached)]);
        }

        // Everyone newly assigned hears about it, except whoever did it.
        foreach ($attached as $userId) {
            if ($userId === $actor?->id || ! isset($people[$userId])) {
                continue;
            }

            if ($this->bulk->running()) {
                $this->bulk->assigned($userId, $task);
            } else {
                $people[$userId]->notify(new TaskAssigned($task, $project->key, $actor?->name));
            }
        }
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

        $changes = $task->labels()->sync($labelIds);
        $added = array_map('intval', $changes['attached']);
        $removed = array_map('intval', $changes['detached']);

        if ($added === [] && $removed === []) {
            return;
        }

        $names = Label::query()->whereKey([...$added, ...$removed])->pluck('name', 'id');

        $this->log->task($task, ActivityLog::TASK_LABELS, [
            'added' => array_values(array_filter(array_map(fn (int $id) => $names[$id] ?? null, $added))),
            'removed' => array_values(array_filter(array_map(fn (int $id) => $names[$id] ?? null, $removed))),
        ]);
    }
}
