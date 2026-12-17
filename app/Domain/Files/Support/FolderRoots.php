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
     *
     * @return Collection<int, Folder>
     */
    public function forUser(Company $company, User $user, Membership $membership): Collection
    {
        $roots = collect();

        if ($membership->role !== CompanyRole::Guest) {
            $roots->push($this->company($company));

            $departments = Department::query()
                ->when(
                    ! $membership->can(CompanyPermission::ManageFiles),
                    fn ($q) => $q->where(fn ($q) => $q->whereKey($membership->department_id ?? 0)->orWhere('head_user_id', $user->id)),
                )
                ->orderBy('name')
                ->get();

            foreach ($departments as $department) {
                $roots->push($this->department($department)->setRelation('department', $department));
            }

            $projects = $this->projects->visibleProjects($user)
                ->whereNull('archived_at')
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            foreach ($projects as $project) {
                $roots->push($this->project($project)->setRelation('project', $project));
            }
        }

        $roots->push($this->personal($company, $user));

        return $roots;
    }

    /**
     * @param  array<string, int>  $keys
     */
    private function root(int $companyId, FolderKind $kind, array $keys): Folder
    {
        $attributes = ['company_id' => $companyId, 'kind' => $kind->value, 'parent_id' => null, ...$keys];

        $folder = Folder::withoutGlobalScopes()->withTrashed()->where($attributes)->first();

        if ($folder?->trashed()) {
            $folder->restore();
        }

        return $folder ?? Folder::withoutGlobalScopes()->create([...$attributes, 'name' => $kind->value]);
    }
}
