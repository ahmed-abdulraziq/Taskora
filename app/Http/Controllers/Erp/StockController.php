<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageStock;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Queries\StockLists;
use App\Domain\Erp\Support\Erp;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\StockRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What's in stock and how it moved. EnsureStockEnabled lets in only
 * whoever runs stock.
 */
class StockController extends Controller
{
    public function index(Request $request, Company $company, StockLists $lists, Erp $erp, CompanyCalendar $calendar, ProjectAccess $projects): Response
    {
        return Inertia::render('erp/stock/index', [
            'stock' => $lists->stock(),
            // Products whose quantity isn't kept yet.
            'untracked' => CatalogItem::query()->where('kind', 'product')->where('tracks_stock', false)->whereNull('archived_at')->count(),
            'projects' => $projects->visibleProjects($request->user())->whereNull('archived_at')->orderBy('name')->get(['id', 'company_id', 'name'])
                ->map(fn (Project $project) => $project->only(['id', 'name'])),
            'currency' => $erp->settings($company)->currency,
            'today' => $calendar->today()->toDateString(),
        ]);
    }

    public function movements(Request $request, Company $company, StockLists $lists, Erp $erp): Response
    {
        $filters = $request->validate(StockRules::movementFilters());

        return Inertia::render('erp/stock/movements', [
            'movements' => $lists->movements($filters),
            'filters' => $filters,
            'items' => CatalogItem::query()->whereHas('movements')->orderBy('name')->get(['id', 'company_id', 'name'])->map->only(['id', 'name']),
            'currency' => $erp->settings($company)->currency,
        ]);
    }

    public function count(Request $request, Company $company, ManageStock $manage): RedirectResponse
    {
        /** @var array{day: string, note?: string|null, lines: list<array{item_id: int, quantity: string|int|float, unit_cost?: string|int|float|null}>} $data */
        $data = $request->validate(StockRules::count());
        $changed = $manage->count($company, $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('erp.stock.counted', $changed, ['n' => $changed])]);

        return back();
    }

    public function takeOut(Request $request, Company $company, CatalogItem $catalogItem, ManageStock $manage): RedirectResponse
    {
        /** @var array{reason: string, quantity: string|int|float, day: string, project_id?: int|null, note?: string|null} $data */
        $data = $request->validate(StockRules::takeOut());
        $manage->takeOut($catalogItem, $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.stock.taken_out')]);

        return back();
    }
}
