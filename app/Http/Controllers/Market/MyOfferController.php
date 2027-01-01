<?php

namespace App\Http\Controllers\Market;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Companies\Support\CurrentCompany;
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
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The freelancer's side of an offer. They aren't in the company, so each
 * request finds the offer by its person, then works inside its company.
 */
class MyOfferController extends Controller
{
    public function __construct(private CurrentCompany $current, private ManageOffer $offers, private ManageAgreement $agreements) {}

    public function store(Request $request, int $project): RedirectResponse
    {
        $found = MarketProject::withoutGlobalScope(CompanyScope::class)->listed()->with('company')->findOrFail($project);
        $company = $found->company ?? abort(404);
        /** @var array{amount: string, days: int, message: string} $data */
        $data = $request->validate(MarketRules::offer());
        $offer = $this->current->runAs($company, fn () => $this->offers->send($company, $found, $request->user(), $data));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('market.offer_sent')]);

        return redirect()->route('freelance.offers.show', ['offer' => $offer->id]);
    }

    public function show(Request $request, int $offer, OfferPresenter $present): Response
    {
        return $this->on($request, $offer, fn (Company $company, MarketOffer $found) => Inertia::render('freelance/offer',
            $present->page($company, $found, MarketSide::Freelancer, $request->user())));
    }

    public function destroy(Request $request, int $offer): RedirectResponse
    {
        $this->on($request, $offer, fn (Company $company, MarketOffer $found) => $this->offers->withdraw($found));

        return redirect()->route('freelance.my');
    }

    public function message(Request $request, int $offer): RedirectResponse
    {
        $data = $request->validate(MarketRules::message());
        $this->on($request, $offer, fn (Company $company, MarketOffer $found) => $this->offers
            ->message($company, $found, $request->user(), MarketSide::Freelancer, $data['body'] ?? null, $request->file('file')));

        return back();
    }

    public function accept(Request $request, int $offer): RedirectResponse
    {
        $revision = (int) $request->validate(['revision' => ['required', 'integer']])['revision'];
        $this->on($request, $offer, fn (Company $company, MarketOffer $found) => $this->agreements->accept($company, $found, $revision));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('market.started')]);

        return back();
    }

    public function cancel(Request $request, int $offer): RedirectResponse
    {
        $reason = (string) $request->validate(MarketRules::reason())['reason'];
        $this->on($request, $offer, fn (Company $company, MarketOffer $found) => $this->agreements
            ->cancel($company, $found, $request->user(), MarketSide::Freelancer, $reason));

        return back();
    }

    public function deliver(Request $request, int $offer): RedirectResponse
    {
        $data = $request->validate(MarketRules::delivery());
        $this->on($request, $offer, fn (Company $company, MarketOffer $found) => $this->agreements->deliver($company, $found, $data['note'], $request->file('file')));

        return back();
    }

    public function received(Request $request, int $offer): RedirectResponse
    {
        $this->on($request, $offer, fn (Company $company, MarketOffer $found) => $this->agreements
            ->confirmPayment($company, $found, $request->user(), MarketSide::Freelancer));

        return back();
    }

    public function review(Request $request, int $offer): RedirectResponse
    {
        $data = $request->validate(MarketRules::review());
        $this->on($request, $offer, fn (Company $company, MarketOffer $found) => $this->agreements
            ->review($company, $found, $request->user(), MarketSide::Freelancer, (int) $data['rating'], $data['body'] ?? null));

        return back();
    }

    public function file(Request $request, int $offer, string $kind, int $upload, PrivateUploads $uploads): StreamedResponse
    {
        return $this->on($request, $offer, fn (Company $company, MarketOffer $found) => OfferFiles::response($found, $kind, $upload, $uploads));
    }

    /**
     * @template T
     *
     * @param  callable(Company, MarketOffer): T  $do
     * @return T
     */
    private function on(Request $request, int $id, callable $do): mixed
    {
        $offer = MarketOffer::withoutGlobalScope(CompanyScope::class)->where('user_id', $request->user()->id)->whereHas('company')
            ->with(['company', 'project', 'user', 'agreement'])->findOrFail($id);
        $company = $offer->company ?? abort(404);
        // Nothing moves in a company the platform closed.
        abort_if($company->suspended_at !== null, 410);

        return $this->current->runAs($company, fn () => $do($company, $offer));
    }
}
