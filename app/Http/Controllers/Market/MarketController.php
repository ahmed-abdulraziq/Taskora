<?php

namespace App\Http\Controllers\Market;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Support\Erp;
use App\Domain\Market\Actions\ManageMarketProject;
use App\Domain\Market\Models\MarketProject;
use App\Domain\Market\Queries\OfferPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Market\MarketRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The work a company posted for freelancers, and who offered to do it.
 */
class MarketController extends Controller
{
    public function index(Company $company, OfferPresenter $present, Erp $erp): Response
    {
        Gate::authorize('manageMarket', $company);

        return Inertia::render('market/index', [
            'projects' => $present->companyProjects(),
            'currency' => $erp->settings($company)->currency,
        ]);
    }

    public function store(Request $request, Company $company, ManageMarketProject $manage): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $project = $manage->create($company, $request->user(), $request->validate(MarketRules::project()));

        return redirect()->route('market.show', ['company' => $company, 'marketProject' => $project->id]);
    }

    public function show(Company $company, MarketProject $marketProject, OfferPresenter $present): Response
    {
        Gate::authorize('manageMarket', $company);

        return Inertia::render('market/show', [
            'project' => $present->companyProject($marketProject->loadCount('offers')->load('company')),
            'offers' => $present->offersOn($marketProject),
        ]);
    }

    public function update(Request $request, Company $company, MarketProject $marketProject, ManageMarketProject $manage): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $manage->update($marketProject, $request->validate(MarketRules::project()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('market.project_saved')]);

        return back();
    }

    public function status(Request $request, Company $company, MarketProject $marketProject, ManageMarketProject $manage): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $manage->open($marketProject, (bool) $request->validate(['open' => ['required', 'boolean']])['open']);

        return back();
    }

    public function destroy(Request $request, Company $company, MarketProject $marketProject, ManageMarketProject $manage): RedirectResponse
    {
        Gate::authorize('manageMarket', $company);
        $manage->delete($marketProject, $request->user());

        return redirect()->route('market.index', $company);
    }
}
