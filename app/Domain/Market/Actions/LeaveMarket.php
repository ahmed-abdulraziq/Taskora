<?php

namespace App\Domain\Market\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Market\Enums\AgreementStatus;
use App\Domain\Market\Enums\MarketSide;
use App\Domain\Market\Enums\OfferStatus;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Models\MarketAgreement;
use App\Domain\Market\Models\MarketOffer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes an erased account off the marketplace: the page goes, what it
 * offered is taken back and what it was working on ends. What was said
 * and agreed stays with the companies, under "Deleted user".
 */
class LeaveMarket
{
    public function __construct(private ManageAgreement $agreements, private CurrentCompany $current) {}

    public function handle(User $user): void
    {
        $open = MarketAgreement::withoutGlobalScope(CompanyScope::class)->where('user_id', $user->id)
            ->whereIn('status', [AgreementStatus::Proposed, ...AgreementStatus::running()])->pluck('company_id', 'market_offer_id');

        foreach ($open as $offerId => $companyId) {
            $company = Company::query()->whereKey($companyId)->first();

            if ($company) {
                $this->current->runAs($company, fn () => $this->agreements->cancel(
                    $company, MarketOffer::query()->with(['project', 'user'])->findOrFail($offerId), $user, MarketSide::Freelancer, (string) __('market.account_deleted', [], $company->locale),
                ));
            }
        }

        DB::transaction(function () use ($user) {
            MarketOffer::withoutGlobalScope(CompanyScope::class)->where('user_id', $user->id)->where('status', OfferStatus::Sent)->update(['status' => OfferStatus::Withdrawn]);
            FreelancerProfile::query()->where('user_id', $user->id)->delete();
        });
    }
}
