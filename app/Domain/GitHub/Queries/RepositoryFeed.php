<?php

namespace App\Domain\GitHub\Queries;

use App\Domain\GitHub\Models\GitHubEvent;
use App\Domain\GitHub\Models\ProjectRepository;
use App\Domain\Projects\Models\Project;

/**
 * The project's GitHub tab: its repositories and what happened in them,
 * newest first.
 */
class RepositoryFeed
{
    public const PAGE = 50;

    /**
     * @return array{repositories: array<int, array<string, mixed>>, items: array<int, array<string, mixed>>, next: int|null}
     */
    public function for(Project $project, ?int $before = null): array
    {
        $rows = GitHubEvent::query()
            ->where('project_id', $project->id)
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')
            ->limit(self::PAGE + 1)
            ->get();
        $more = $rows->count() > self::PAGE;
        $rows = $rows->take(self::PAGE);

        return [
            'repositories' => $this->repositories($project),
            'items' => $rows->map(fn (GitHubEvent $event) => $event->present())->values()->all(),
            'next' => $more ? $rows->last()?->id : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function repositories(Project $project): array
    {
        return $project->repositories()->get()->map(fn (ProjectRepository $link) => [
            'id' => $link->id,
            'repository' => $link->repository,
            'last_delivery_at' => $link->last_delivery_at?->toIso8601String(),
        ])->values()->all();
    }
}
