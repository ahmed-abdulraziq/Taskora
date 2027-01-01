<?php

namespace App\Http\Controllers\Market;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Support\PrivateUploads;
use App\Domain\Market\Actions\ManageAgreement;
use App\Domain\Market\Actions\ManageOffer;
use App\Domain\Market\Enums\MarketSide;
use App\Domain\Market\Models\MarketOffer;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Queries\OfferPresenter;
use App\Domain\Market\Support\OfferFiles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Market\MarketRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The company's side of an offer, from the first message to the review.
 */
class MarketOfferController extends Controller
{
    public function __construct(private ManageOffer $offers, private ManageAgreement $agreements) {}

    public function show(Request $request, Company $company, MarketProject $marketProject, MarketOffer $offer, OfferPresenter $present): Response
    {
        Gate::authorize('manageMarket', $company);

        return Inertia::render('market/offer', $present->page($company, $offer, MarketSide::Company, $request->user()));
    }

    public function message(Request $request, Company $company, MarketProject $marketProject, MarketOffer $offer): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $data = $request->validate(MarketRules::message());
        $this->offers->message($company, $this->loaded($offer), $request->user(), MarketSide::Company, $data['body'] ?? null, $request->file('file'));

        return back();
    }

    public function decline(Company $company, MarketProject $marketProject, MarketOffer $offer): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $this->offers->decline($company, $this->loaded($offer));

        return redirect()->route('market.show', ['company' => $company, 'marketProject' => $marketProject->id]);
    }

    public function propose(Request $request, Company $company, MarketProject $marketProject, MarketOffer $offer): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        /** @var array{amount: string, deliverables: string, due_on: string, project_id?: int|null} $data */
        $data = $request->validate(MarketRules::agreement());
        $this->agreements->propose($company, $this->loaded($offer), $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('market.proposed')]);

        return back();
    }

    public function cancel(Request $request, Company $company, MarketProject $marketProject, MarketOffer $offer): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $this->agreements->cancel($company, $this->loaded($offer), $request->user(), MarketSide::Company, (string) $request->validate(MarketRules::reason())['reason']);

        return back();
    }

    public function respond(Request $request, Company $company, MarketProject $marketProject, MarketOffer $offer): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $data = $request->validate(MarketRules::response());
        $this->agreements->respond($company, $this->loaded($offer), $request->user(), (bool) $data['accepted'], $data['note'] ?? null);

        return back();
    }

    public function paid(Request $request, Company $company, MarketProject $marketProject, MarketOffer $offer): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $this->agreements->confirmPayment($company, $this->loaded($offer), $request->user(), MarketSide::Company);

        return back();
    }

    public function review(Request $request, Company $company, MarketProject $marketProject, MarketOffer $offer): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $data = $request->validate(MarketRules::review());
        $this->agreements->review($company, $this->loaded($offer), $request->user(), MarketSide::Company, (int) $data['rating'], $data['body'] ?? null);

        return back();
    }

    public function file(Company $company, MarketProject $marketProject, MarketOffer $offer, string $kind, int $upload, PrivateUploads $uploads): StreamedResponse
    {
        Gate::authorize('manageMarket', $company);

        return OfferFiles::response($offer, $kind, $upload, $uploads);
    }

    private function loaded(MarketOffer $offer): MarketOffer
    {
        return $offer->load(['project', 'user', 'agreement']);
    }
}
