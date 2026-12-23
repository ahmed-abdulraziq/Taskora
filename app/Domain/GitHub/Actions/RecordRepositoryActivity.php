<?php

namespace App\Domain\GitHub\Actions;

use App\Domain\Collaboration\Support\LiveUpdates;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\GitHub\Models\GitHubEvent;
use App\Domain\GitHub\Models\ProjectRepository;
use App\Domain\GitHub\Notifications\RepositoryActivity;
use App\Domain\GitHub\Support\RepositoryEvents;
use App\Domain\GitHub\Support\RepositoryName;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Puts what happened in a repository on the GitHub tab of every project it
 * is linked to, and tells their members. Guests neither see the tab nor
 * hear about it; an archived project keeps the record but tells nobody.
 */
class RecordRepositoryActivity
{
    public function __construct(private RepositoryEvents $events, private LiveUpdates $live) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $repository, string $event, array $payload): void
    {
        $id = data_get($payload, 'repository.id');
        $links = $this->links($repository, is_int($id) ? $id : null);

        if ($links->isEmpty()) {
            return;
        }

        $happened = $this->events->read($event, $payload);

        if ($happened === null) {
            return;
        }

        foreach ($links->unique('project_id') as $link) {
            $record = GitHubEvent::query()->create([
                'company_id' => $link->company_id,
                'project_id' => $link->project_id,
                'repository' => $repository,
                ...$happened,
            ]);

            $this->live->project($link->company_id, $link->project_id, 'github');

            if ($record->kind->notifies() && ! $link->project->isArchived()) {
                Notification::send($this->people($link->project), new RepositoryActivity($record, $link->project));
            }
        }
    }

    /**
     * The projects' links to this repository, by GitHub's id or by name,
     * brought up to date with its name now.
     *
     * @return Collection<int, ProjectRepository>
     */
    private function links(string $repository, ?int $id): Collection
    {
        $key = RepositoryName::key($repository);
        $links = ProjectRepository::query()
            ->where(fn ($q) => $q->where('repository_key', $key)->when($id, fn ($q) => $q->orWhere('github_id', $id)))
            ->with('project')
            ->get();

        foreach ($links as $link) {
            $link->forceFill(['github_id' => $id ?? $link->github_id, 'last_delivery_at' => now()]);

            // Renamed on GitHub, unless the project has the new name already.
            if ($link->repository_key === $key || ! $links->contains(fn (ProjectRepository $other) => $other->project_id === $link->project_id && $other->repository_key === $key)) {
                $link->forceFill(['repository' => $repository, 'repository_key' => $key]);
            }

            $link->save();
        }

        return $links;
    }

    /**
     * The project's members who are active in the company, but not Guests.
     *
     * @return Collection<int, User>
     */
    private function people(Project $project): Collection
    {
        return $project->members()
            ->whereHas('memberships', fn ($q) => $q
                ->where('company_id', $project->company_id)
                ->where('status', MemberStatus::Active)
                ->where('role', '!=', CompanyRole::Guest))
            ->get();
    }
}
