<?php

namespace App\Domain\Projects\Policies;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Models\User;

class ProjectTemplatePolicy
{
    public function __construct(private CurrentCompany $current) {}

    /**
     * Whoever saved it, and whoever manages every project.
     */
    public function delete(User $user, ProjectTemplate $template): bool
    {
        return $this->current->can(CompanyPermission::ManageAllProjects)
            || ($template->created_by === $user->id && $this->current->can(CompanyPermission::CreateProjects));
    }
}
