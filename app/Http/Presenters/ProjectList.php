<?php

namespace App\Http\Presenters;

use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Http\Resources\V1\ProjectResource;
use App\Http\Resources\V1\TaskResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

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
        $projects = $this->projectsQuery($user, $archived)->get();

        return [
            'projects' => ProjectResource::collection($projects)->resolve(),
            'tasks' => $archived ? [] : $this->tasksOf($projects->modelKeys()),
        ];
    }

    /**
     * The projects alone: the dashboard loads their tasks after the page
     * (T-208), so it opens quickly however many there are.
     *
     * @return array<int, mixed>
     */
    public function projects(User $user): array
    {
        return ProjectResource::collection($this->projectsQuery($user)->get())->resolve();
    }

    /**
     * @return array<int, mixed>
     */
    public function tasks(User $user): array
    {
        return $this->tasksOf($this->projectsQuery($user)->pluck('projects.id')->all());
    }

    /**
     * @return Builder<Project>
     */
    private function projectsQuery(User $user, bool $archived = false): Builder
    {
        return $this->access->visibleProjects($user)
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->with('teams')
            ->withCount(['tasks', 'tasks as open_tasks_count' => fn ($q) => $q->whereNull('completed_at')])
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * @param  array<int, int>  $projectIds
     * @return array<int, mixed>
     */
    private function tasksOf(array $projectIds): array
    {
        $tasks = Task::query()
            ->whereIn('project_id', $projectIds)
            ->topLevel()
            ->withListData()
            ->orderBy('position')
            ->orderBy('id')
            ->limit(self::TASK_LIMIT)
            ->get();

        return TaskResource::collection($tasks)->resolve();
    }
}
