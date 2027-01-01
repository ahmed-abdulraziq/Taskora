<?php

namespace App\Domain\Projects\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * What a user may do in a project: their project role, raised or capped by
 * their company role.
 *
 * - Owners and Admins (projects.manage-all) act as Lead everywhere.
 * - Anyone with projects.view-all sees every project, as Viewer where they
 *   aren't a member.
 * - Everyone else sees only the projects they were added to.
 * - Guests are Viewers, whatever their project role says, unless a
 *   marketplace agreement gave them their place: a freelancer works on the
 *   project's tasks as a Member, until the agreement ends.
 */
class ProjectAccess
{
    public function __construct(private CurrentCompany $current) {}

    public function roleFor(User $user, Project $project): ?ProjectRole
    {
        $membership = $this->membership($user, $project->company_id);

        if (! $membership) {
            return null;
        }

        if ($membership->can(CompanyPermission::ManageAllProjects)) {
            return ProjectRole::Lead;
        }

        $place = $project->relationLoaded('members')
            ? $project->members->firstWhere('id', $user->id)?->getRelationValue('membership')
            : $project->placeOf($user);
        $role = $place?->role;

        if ($role && $membership->role === CompanyRole::Guest) {
            return $place->agreement_id !== null && $role === ProjectRole::Member ? $role : ProjectRole::Viewer;
        }

        if (! $role && $membership->can(CompanyPermission::ViewAllProjects)) {
            return ProjectRole::Viewer;
        }

        return $role;
    }

    public function canView(User $user, Project $project): bool
    {
        return $this->roleFor($user, $project) !== null;
    }

    /**
     * Add, edit and move tasks.
     */
    public function canEdit(User $user, Project $project): bool
    {
        return (bool) $this->roleFor($user, $project)?->canEdit() && ! $project->isArchived();
    }

    /**
     * Plan the work and track time on it: milestones, sprints, imports,
     * removing tasks. A freelancer works on tasks but doesn't do these.
     */
    public function canPlan(User $user, Project $project): bool
    {
        return $this->canEdit($user, $project) && ! $this->isGuest($user, $project->company_id);
    }

    /**
     * Project settings, members, statuses and labels.
     */
    public function canManage(User $user, Project $project): bool
    {
        return (bool) $this->roleFor($user, $project)?->canManage();
    }

    /**
     * Looks up the user's own role in each of these projects in one query,
     * so that roleFor(), canView() and canEdit() on them ask nothing more.
     * It loads a members relation holding only this user: use it on
     * projects loaded for access checks, never on ones whose members are
     * shown.
     *
     * @param  iterable<Project>  $projects
     */
    public function loadRoles(User $user, iterable $projects): void
    {
        $membership = $this->current->membership();

        // Owners and Admins are Leads everywhere: roleFor() doesn't look.
        if ($membership?->user_id === $user->id && $membership->can(CompanyPermission::ManageAllProjects)) {
            return;
        }

        /** @var EloquentCollection<int, Project> $missing */
        $missing = new EloquentCollection;

        foreach ($projects as $project) {
            if (! $project->relationLoaded('members')) {
                $missing->push($project);
            }
        }

        $missing->load(['members' => fn ($q) => $q->where('users.id', $user->id)]);
    }

    /**
     * The projects of the current company that the user can see.
     *
     * @return Builder<Project>
     */
    public function visibleProjects(User $user): Builder
    {
        $query = Project::query();
        $membership = $this->current->membership();

        if (! $membership?->can(CompanyPermission::ViewAllProjects)) {
            $query->withMember($user);
        }

        return $query;
    }

    /**
     * Guests (a client or a contractor) never see internal comments or
     * anyone's hours (T-508).
     */
    public function isGuest(User $user, int $companyId): bool
    {
        return $this->membership($user, $companyId)?->role === CompanyRole::Guest;
    }

    private function membership(User $user, int $companyId): ?Membership
    {
        $membership = $this->current->membership();

        if ($this->current->id() === $companyId && $membership?->user_id === $user->id) {
            return $membership->isActive() ? $membership : null;
        }

        return Membership::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();
    }
}
