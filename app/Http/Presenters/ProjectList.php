<?php

namespace App\Http\Presenters;

use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Http\Resources\V1\ProjectResource;
use App\Http\Resources\V1\TaskResource;
use App\Models\User;

/**
 * The project list (T-112): every project the user can see, each with its
 * top-level tasks. Shown on the projects page and the dashboard.
 */
class ProjectList
{
    /** Tasks loaded at most, across all projects. */
    public const TASK_LIMIT = 2000;

    public function __construct(private ProjectAccess $access) {}

    /**
     * @return array{projects: array<int, mixed>, tasks: array<int, mixed>}
     */
    public function for(User $user, bool $archived = false): array
    {
        $projects = $this->access->visibleProjects($user)
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->with('teams')
            ->withCount(['tasks', 'tasks as open_tasks_count' => fn ($q) => $q->whereNull('completed_at')])
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $tasks = $archived ? collect() : Task::query()
            ->whereIn('project_id', $projects->modelKeys())
            ->topLevel()
            ->withListData()
            ->orderBy('position')
            ->orderBy('id')
            ->limit(self::TASK_LIMIT)
            ->get();

        return [
            'projects' => ProjectResource::collection($projects)->resolve(),
            'tasks' => TaskResource::collection($tasks)->resolve(),
        ];
    }
}
