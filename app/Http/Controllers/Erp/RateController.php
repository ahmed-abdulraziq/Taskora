<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageRates;
use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\CostRate;
use App\Domain\Erp\Queries\RateList;
use App\Domain\Erp\Support\Erp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What hours are billed at, and what they cost, which only erp.finance
 * sees.
 */
class RateController extends Controller
{
    public function index(Company $company, RateList $rates, Erp $erp): Response
    {
        Gate::authorize('erpSales', $company);
        $finance = Gate::allows('erpFinance', $company);

        return Inertia::render('erp/rates', [
            'currency' => $erp->settings($company)->currency,
            'billRates' => $rates->bill(),
            'costRates' => $finance ? $rates->cost() : null,
            'options' => $rates->options($company),
        ]);
    }

    public function store(Request $request, Company $company, ManageRates $manage): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        /** @var array{target: 'default'|'project'|'client'|'person', target_id?: int|string|null, hourly_rate: string|int|float} $data */
        $data = $request->validate(ErpRules::billRate());

        $manage->setBillRate($company, $request->user(), $data['target'], isset($data['target_id']) ? (int) $data['target_id'] : null, (string) $data['hourly_rate']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.rate_saved')]);

        return back();
    }

    public function destroy(Company $company, BillRate $billRate): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $billRate->delete();

        return back();
    }

    public function storeCost(Request $request, Company $company, ManageRates $manage): RedirectResponse
    {
        Gate::authorize('erpFinance', $company);
        $data = $request->validate(ErpRules::costRate());

        $manage->setCostRate($company, $request->user(), (int) $data['user_id'], (string) $data['hourly_cost'], $data['effective_from']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.rate_saved')]);

        return back();
    }

    public function destroyCost(Request $request, Company $company, CostRate $costRate, ManageRates $manage): RedirectResponse
    {
        Gate::authorize('erpFinance', $company);

        $manage->deleteCostRate($costRate, $request->user());

        return back();
    }
}
