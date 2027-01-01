<?php

namespace App\Domain\Intake\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Support\Erp;
use App\Domain\Intake\Enums\FormTarget;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Where a form's answers can go, and who can look after them.
 */
class FormAccess
{
    public function __construct(private Erp $erp, private ProjectAccess $projects, private CurrentCompany $current) {}

    /**
     * Possible clients are the ERP's, for whoever sells.
     */
    public function canMakeLeads(): bool
    {
        return $this->erp->enabled() && $this->current->can(CompanyPermission::ErpSales);
    }

    /**
     * The projects whose tasks the user may add to from outside.
     *
     * @return Collection<int, Project>
     */
    public function projectsFor(User $user): Collection
    {
        $projects = $this->projects->visibleProjects($user)->whereNull('archived_at')->orderBy('name')->get();
        $this->projects->loadRoles($user, $projects);

        return $projects->filter(fn (Project $project) => $this->projects->canManage($user, $project))->values()->toBase();
    }

    /**
     * Who can look after what comes in: whoever sells, for possible
     * clients, or any member but Guests.
     *
     * @return Collection<int, User>
     */
    public function owners(FormTarget $target): Collection
    {
        if ($target === FormTarget::Lead) {
            return $this->erp->sellers();
        }

        return Membership::query()
            ->where('company_id', $this->current->id())
            ->where('status', MemberStatus::Active)
            ->where('role', '!=', CompanyRole::Guest)
            ->with('user')->get()
            ->map(fn (Membership $member) => $member->user)
            ->sortBy(fn (User $user) => mb_strtolower($user->name))
            ->values()->toBase();
    }

    /**
     * Whether it takes answers now: open, and with somewhere to put them.
     */
    public function takesAnswers(RequestForm $form): bool
    {
        return $form->open && match ($form->target) {
            FormTarget::Lead => $this->erp->enabled(),
            FormTarget::Task => $form->project !== null && ! $form->project->isArchived(),
        };
    }

    /**
     * Who what comes in goes to: the form's owner, or the company's Owner
     * once they can't look after it any more.
     */
    public function responsible(RequestForm $form, Company $company): ?User
    {
        return $this->owners($form->target)->firstWhere('id', $form->owner_id)
            ?? Membership::query()->where('company_id', $company->id)->where('status', MemberStatus::Active)
                ->where('role', CompanyRole::Owner)->with('user')->first()?->user;
    }
}
