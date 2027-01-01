<?php

namespace App\Http\Controllers\Assets;

use App\Domain\Assets\Actions\ManageAsset;
use App\Domain\Assets\Models\CompanyAsset;
use App\Domain\Assets\Queries\AssetPresenter;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\Staff;
use App\Http\Controllers\Controller;
use App\Http\Requests\Assets\AssetRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the company lends its people: each sees theirs, and whoever
 * manages it sees it all.
 */
class AssetController extends Controller
{
    public function __construct(private ManageAsset $manage, private AssetPresenter $present, private Staff $staff) {}

    public function index(Request $request, Company $company): Response
    {
        abort_unless($this->staff->includesMe(), 403);
        $manages = Gate::allows('manageAssets', $company);
        $filter = $request->validate(AssetRules::filter());
        $view = $filter['view'] ?? ($manages ? 'all' : 'mine');
        abort_if($view === 'all' && ! $manages, 403);

        return Inertia::render('assets/index', [
            'view' => $view,
            'state' => $filter['state'] ?? null,
            'q' => $filter['q'] ?? '',
            'mine' => $view === 'mine' ? $this->present->mine($request->user()) : null,
            'assets' => $view === 'all' ? $this->present->list($filter['state'] ?? null, $filter['q'] ?? null) : null,
            'manages' => $manages,
            'categories' => $manages ? $this->present->categories() : [],
        ]);
    }

    public function show(Company $company, CompanyAsset $companyAsset): Response
    {
        Gate::authorize('manageAssets', $company);

        return Inertia::render('assets/show', [
            'asset' => $this->present->asset($companyAsset),
            'people' => $this->staff->options(),
            'categories' => $this->present->categories(),
        ]);
    }

    public function store(Request $request, Company $company): RedirectResponse
    {
        Gate::authorize('manageAssets', $company);
        $asset = $this->manage->create($company, $request->validate(AssetRules::asset()));

        return redirect()->route('assets.show', ['company' => $company, 'companyAsset' => $asset->id]);
    }

    public function update(Request $request, Company $company, CompanyAsset $companyAsset): RedirectResponse
    {
        Gate::authorize('manageAssets', $company);
        $this->manage->update($companyAsset, $request->validate(AssetRules::asset()));

        return back();
    }

    public function destroy(Company $company, CompanyAsset $companyAsset): RedirectResponse
    {
        Gate::authorize('manageAssets', $company);
        $this->manage->delete($companyAsset);

        return redirect()->route('assets.index', $company);
    }

    public function retire(Request $request, Company $company, CompanyAsset $companyAsset): RedirectResponse
    {
        Gate::authorize('manageAssets', $company);
        $this->manage->retire($companyAsset, (bool) $request->validate(AssetRules::retire())['retired']);

        return back();
    }

    public function give(Request $request, Company $company, CompanyAsset $companyAsset): RedirectResponse
    {
        Gate::authorize('manageAssets', $company);
        $this->manage->give($company, $companyAsset, $request->user(), $request->validate(AssetRules::give()));

        return back();
    }

    public function due(Request $request, Company $company, CompanyAsset $companyAsset): RedirectResponse
    {
        Gate::authorize('manageAssets', $company);
        $this->manage->setDue($companyAsset, $request->validate(AssetRules::due())['due_on']);

        return back();
    }

    public function takeBack(Request $request, Company $company, CompanyAsset $companyAsset): RedirectResponse
    {
        Gate::authorize('manageAssets', $company);
        $this->manage->takeBack($companyAsset, $request->user(), $request->validate(AssetRules::takeBack()));

        return back();
    }

    public function confirm(Request $request, Company $company, CompanyAsset $companyAsset): RedirectResponse
    {
        abort_unless($companyAsset->current?->user_id === $request->user()->id, 403);
        $this->manage->confirm($companyAsset);

        return back();
    }
}
