<?php

namespace App\Domain\GitHub\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\GitHub\Models\ProjectRepository;
use App\Domain\GitHub\Support\RepositoryName;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Links GitHub repositories to a project and unlinks them. A project can
 * have several, and a repository can be in several projects.
 */
class ManageProjectRepositories
{
    /** The most repositories one project can have. */
    public const LIMIT = 20;

    public function link(Project $project, User $actor, string $input): ProjectRepository
    {
        $name = RepositoryName::parse($input);

        if ($name === null) {
            $this->refuse('name');
        }

        $key = RepositoryName::key($name);

        if ($project->repositories()->where('repository_key', $key)->exists()) {
            $this->refuse('linked');
        }

        if ($project->repositories()->count() >= self::LIMIT) {
            $this->refuse('limit');
        }

        $link = ProjectRepository::query()->create([
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'repository' => $name,
            'repository_key' => $key,
            'created_by' => $actor->id,
        ]);
        AuditLog::record($actor, 'repository.linked', $project, ['name' => $project->name, 'repository' => $name]);

        return $link;
    }

    /**
     * What already happened in it stays on the project's GitHub tab.
     */
    public function unlink(ProjectRepository $link, User $actor): void
    {
        $link->delete();
        AuditLog::record($actor, 'repository.unlinked', $link->project, ['name' => $link->project->name, 'repository' => $link->repository]);
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['repository' => __('projects.repositories.errors.'.$why, ['limit' => self::LIMIT])]);
    }
}
