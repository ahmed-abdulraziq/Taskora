<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageCatalog;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Support\Erp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The catalogue: services and products with their price and tax rate.
 */
class CatalogController extends Controller
{
    public function index(Company $company, ErpPresenter $present, Erp $erp): Response
    {
        Gate::authorize('erpSales', $company);

        return Inertia::render('erp/items', [
            'items' => CatalogItem::query()->orderByRaw('archived_at IS NOT NULL')->orderBy('name')->get()->map(fn (CatalogItem $item) => $present->item($item)),
            'settings' => $present->settings($erp->settings($company)),
        ]);
    }

    public function store(Request $request, Company $company, ManageCatalog $manage): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $manage->create($company, $request->validate(ErpRules::item()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.item_saved')]);

        return back();
    }

    public function update(Request $request, Company $company, CatalogItem $catalogItem, ManageCatalog $manage): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $manage->update($catalogItem, $request->validate(ErpRules::item()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.item_saved')]);

        return back();
    }

    public function archive(Request $request, Company $company, CatalogItem $catalogItem, ManageCatalog $manage): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $manage->archive($catalogItem, $request->boolean('archived', true));

        return back();
    }

    public function destroy(Company $company, CatalogItem $catalogItem, ManageCatalog $manage): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $manage->delete($catalogItem);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.item_deleted')]);

        return back();
    }
}
