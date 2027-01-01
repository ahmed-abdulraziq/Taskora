<?php

namespace App\Domain\Market\Support;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Models\MarketProject;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The marketplace's own rules: whether it's open, who runs a company's
 * side of it, and who may offer on what.
 */
class Market
{
    /** A file in a message or a delivery, in MB. */
    public const MAX_FILE_MB = 10;

    public const FILES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip'];

    /** Days to write a review, and until one left alone appears. */
    public const REVIEW_DAYS = 14;

    public static function openTo(?User $user): bool
    {
        return (bool) config('taskora.market.open') || ($user !== null && $user->isSuperAdmin());
    }

    /**
     * Whoever has market.manage in the company.
     *
     * @return Collection<int, User>
     */
    public function people(Company $company): Collection
    {
        return Membership::query()
            ->where('company_id', $company->id)
            ->where('status', MemberStatus::Active)
            ->with(['user', 'customRole' => fn ($q) => $q->withoutGlobalScope(CompanyScope::class)])
            ->get()
            ->filter(fn (Membership $member) => $member->can(CompanyPermission::ManageMarket))
            ->sortByDesc(fn (Membership $member) => $member->role->rank())
            ->map(fn (Membership $member) => $member->user)
            ->values()
            ->toBase();
    }

    /**
     * Who hears about a project: whoever posted it, or the Owner once
     * they don't run this any more.
     */
    public function responsible(MarketProject $project, Company $company): ?User
    {
        $people = $this->people($company);

        return $people->firstWhere('id', $project->created_by) ?? $people->first();
    }

    /**
     * Why the person can't send an offer on the project, as a key under
     * market.blocked; null when they can.
     */
    public function whyNot(?User $user, MarketProject $project, ?FreelancerProfile $profile, ?MarketOffer $offer): ?string
    {
        if (! $user) {
            return 'sign_in';
        }

        if (! $project->takesOffers()) {
            return 'closed';
        }

        $member = Membership::query()->where('company_id', $project->company_id)->where('user_id', $user->id)->first();

        // Nobody offers their own company work, and someone it locked out
        // doesn't come back this way.
        if ($member && (! $member->isActive() || $member->role !== CompanyRole::Guest)) {
            return 'member';
        }

        if (! $profile || ! $profile->published || $profile->hidden_at !== null) {
            return 'profile';
        }

        return $offer && ! in_array($offer->status->value, ['sent', 'withdrawn'], true) ? 'answered' : null;
    }
}
