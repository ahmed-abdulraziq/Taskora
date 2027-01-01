<?php

namespace App\Domain\Market\Support;

use App\Domain\Companies\Actions\RemoveMember;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Market\Models\MarketAgreement;
use App\Domain\Projects\Actions\SetProjectMember;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectMember;
use Illuminate\Validation\ValidationException;

/**
 * A freelancer's place in the one project of their agreement: given when
 * the work starts, and gone by itself when it ends. Runs inside the
 * company, once the agreement's status is saved.
 */
class ProjectSeat
{
    public function __construct(private SetProjectMember $members, private RemoveMember $remove) {}

    public function give(Company $company, MarketAgreement $agreement, Project $project): void
    {
        $member = Membership::query()->where('company_id', $company->id)->where('user_id', $agreement->user_id)->first();

        if ($member && ! $member->isActive()) {
            throw ValidationException::withMessages(['agreement' => __('market.errors.locked_out')]);
        }

        $member ?? Membership::query()->create([
            'company_id' => $company->id, 'user_id' => $agreement->user_id, 'role' => CompanyRole::Guest,
            'status' => MemberStatus::Active, 'via_market' => true, 'joined_at' => now(),
        ]);

        // Already there with a place of their own: it stays as it was.
        if ($project->placeOf($agreement->user) === null || $member?->role === CompanyRole::Guest) {
            $this->members->handle($project, $agreement->user_id, ProjectRole::Member);
        }
    }

    public function take(MarketAgreement $agreement): void
    {
        $place = ProjectMember::query()->where('agreement_id', $agreement->id)->first();
        $member = Membership::query()->where('company_id', $agreement->company_id)->where('user_id', $agreement->user_id)->with(['user', 'company'])->first();
        $project = $place ? Project::query()->find($place->project_id) : null;

        if ($place && $project) {
            $other = MarketAgreement::query()->running()->where('project_id', $project->id)->where('user_id', $agreement->user_id)->value('id');

            if ($other) {
                $place->forceFill(['agreement_id' => $other])->save();

                return;
            }

            $this->members->remove($project, $agreement->user_id);
        }

        // Came only for this: leaves the company too, unless someone gave
        // them another project since.
        if ($member && $member->via_market && $member->role === CompanyRole::Guest
            && ! Project::query()->withMember($member->user)->exists()) {
            $this->remove->handle($member, $member);
        }
    }
}
