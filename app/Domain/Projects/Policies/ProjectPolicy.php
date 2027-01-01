<?php

namespace App\Domain\Projects\Policies;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;

class ProjectPolicy
{
    public function __construct(private ProjectAccess $access, private CurrentCompany $current) {}

    public function create(User $user): bool
    {
        return $this->current->can(CompanyPermission::CreateProjects);
    }

    public function view(User $user, Project $project): bool
    {
        return $this->access->canView($user, $project);
    }

    /**
     * Settings, archive, members, statuses and labels.
     */
    public function update(User $user, Project $project): bool
    {
        return $this->access->canManage($user, $project);
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->current->can(CompanyPermission::DeleteProjects);
    }

    /**
     * Add, edit and move tasks.
     */
    public function editTasks(User $user, Project $project): bool
    {
        return $this->access->canEdit($user, $project);
    }

    /**
     * Milestones, sprints and imports: whoever works on the project, but
     * not a freelancer on an agreement.
     */
    public function plan(User $user, Project $project): bool
    {
        return $this->access->canPlan($user, $project);
    }

    /**
     * Comment on the project or its tasks: anyone who sees it, while it's
     * not archived (T-401).
     */
    public function comment(User $user, Project $project): bool
    {
        return $this->access->canView($user, $project) && ! $project->isArchived();
    }
}
