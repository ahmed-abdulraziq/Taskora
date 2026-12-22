<?php

namespace App\Domain\Collaboration\Support;

use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;

/**
 * Who may listen to a project's live updates (T-404): active members of
 * its company who can see the project, checked inside that company.
 */
class ProjectChannels
{
    public function __construct(private CurrentCompany $current, private ProjectAccess $access) {}

    public function project(User $user, int $companyId, int $projectId): bool
    {
        $company = Company::query()->find($companyId);
        $membership = $company?->memberships()->where('user_id', $user->id)->where('status', MemberStatus::Active)->first();

        if (! $company || ! $membership) {
            return false;
        }

        return (bool) $this->current->runAs($company, function () use ($company, $membership, $user, $projectId) {
            $this->current->set($company, $membership);
            $project = Project::query()->find($projectId);

            return $project !== null && $this->access->canView($user, $project);
        });
    }
}
