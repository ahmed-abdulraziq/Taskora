<?php

namespace App\Domain\Files\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Files\Enums\FolderKind;
use App\Domain\Files\Models\Folder;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The four kinds of root folder (company, department, project, My files),
 * made the first time they're needed, and the folder that holds a task's
 * attachments.
 */
class FolderRoots
{
    public function __construct(private ProjectAccess $projects) {}

    public function company(Company $company): Folder
    {
        return $this->root($company->id, FolderKind::Company, []);
    }

    public function department(Department $department): Folder
    {
        return $this->root($department->company_id, FolderKind::Department, ['department_id' => $department->id]);
    }

    public function project(Project $project): Folder
    {
        return $this->root($project->company_id, FolderKind::Project, ['project_id' => $project->id]);
    }

    public function personal(Company $company, User $user): Folder
    {
        return $this->root($company->id, FolderKind::Personal, ['owner_id' => $user->id]);
    }

    /**
     * A task's attachments go in a folder named after the task, inside its
     * project's folder, so they share the project's access (T-115).
     */
    public function task(Task $task): Folder
    {
        $root = $this->project($task->project);

        $folder = Folder::withTrashed()
            ->where('parent_id', $root->id)
            ->where('task_id', $task->id)
            ->first();

        if ($folder?->trashed()) {
            $folder->restore();
        }

        return $folder ?? Folder::create([
            'company_id' => $task->company_id,
            'parent_id' => $root->id,
            'kind' => FolderKind::Folder,
            'name' => $task->project->key.'-'.$task->number,
            'task_id' => $task->id,
            'created_by' => $task->created_by ?? null,
        ]);
    }

    /**
     * The roots a member sees in the tree, in order: company files, their
     * departments (all of them for admins), their projects, then My files.
     * The roots that exist come in one query, with the user's project roles
     * for the access checks that follow.
     *
     * @return Collection<int, Folder>
     */
    public function forUser(Company $company, User $user, Membership $membership): Collection
    {
        $guest = $membership->role === CompanyRole::Guest;
        /** @var EloquentCollection<int, Department> $departments */
        $departments = new EloquentCollection;
        /** @var EloquentCollection<int, Project> $projects */
        $projects = new EloquentCollection;

        if (! $guest) {
            $departments = Department::query()
                ->when(
                    ! $membership->can(CompanyPermission::ManageFiles),
                    fn ($q) => $q->where(fn ($q) => $q->whereKey($membership->department_id ?? 0)->orWhere('head_user_id', $user->id)),
                )
                ->orderBy('name')
                ->get();

            $projects = $this->projects->visibleProjects($user)
                ->whereNull('archived_at')
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            $this->projects->loadRoles($user, $projects);
        }

        $existing = Folder::withoutGlobalScopes()->withTrashed()
            ->where('company_id', $company->id)
            ->whereNull('parent_id')
            ->where(fn ($q) => $q
                ->where('kind', FolderKind::Company->value)
                ->orWhere(fn ($q) => $q->where('kind', FolderKind::Department->value)->whereIn('department_id', $departments->modelKeys()))
                ->orWhere(fn ($q) => $q->where('kind', FolderKind::Project->value)->whereIn('project_id', $projects->modelKeys()))
                ->orWhere(fn ($q) => $q->where('kind', FolderKind::Personal->value)->where('owner_id', $user->id)))
            ->get();

        $roots = collect();

        if (! $guest) {
            $roots->push($this->root($company->id, FolderKind::Company, [], $existing));

            foreach ($departments as $department) {
                $roots->push($this->root($department->company_id, FolderKind::Department, ['department_id' => $department->id], $existing)->setRelation('department', $department));
            }

            foreach ($projects as $project) {
                $roots->push($this->root($project->company_id, FolderKind::Project, ['project_id' => $project->id], $existing)->setRelation('project', $project));
            }
        }

        $roots->push($this->root($company->id, FolderKind::Personal, ['owner_id' => $user->id], $existing));

        return $roots;
    }

    /**
     * @param  array<string, int>  $keys
     * @param  Collection<int, Folder>|null  $loaded  the company's roots, already loaded: looked through instead of the database
     */
    private function root(int $companyId, FolderKind $kind, array $keys, ?Collection $loaded = null): Folder
    {
        $attributes = ['company_id' => $companyId, 'kind' => $kind->value, 'parent_id' => null, ...$keys];

        $folder = $loaded !== null
            ? $loaded->first(fn (Folder $f) => (int) $f->company_id === $companyId && $f->kind === $kind && $this->matches($f, $keys))
            : Folder::withoutGlobalScopes()->withTrashed()->where($attributes)->first();

        if ($folder?->trashed()) {
            $folder->restore();
        }

        return $folder ?? Folder::withoutGlobalScopes()->create([...$attributes, 'name' => $kind->value]);
    }

    /**
     * @param  array<string, int>  $keys
     */
    private function matches(Folder $folder, array $keys): bool
    {
        foreach ($keys as $column => $id) {
            if ((int) $folder->getAttribute($column) !== $id) {
                return false;
            }
        }

        return true;
    }
}
