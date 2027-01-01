<?php

namespace App\Domain\Market\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Notifications\MarketNotice;

/**
 * Tells one side of an offer what the other did, by email: a freelancer
 * has no company whose bell would ring.
 */
class MarketMail
{
    public function __construct(private Market $market) {}

    /**
     * @param  string  $key  under market.mail
     */
    public function company(Company $company, MarketOffer $offer, string $key, ?string $words = null): void
    {
        $user = $this->market->responsible($offer->project, $company);
        $user?->notify((new MarketNotice($key, $offer->project->title, $offer->user->name, route('market.offers.show', [
            'company' => $company->slug, 'marketProject' => $offer->market_project_id, 'offer' => $offer->id,
        ]), $words))->locale($user->locale ?? $company->locale));
    }

    public function freelancer(Company $company, MarketOffer $offer, string $key, ?string $words = null): void
    {
        $offer->user->notify((new MarketNotice($key, $offer->project->title, $company->name, route('freelance.offers.show', ['offer' => $offer->id]), $words))
            ->locale($offer->user->locale ?? $company->locale));
    }
}
