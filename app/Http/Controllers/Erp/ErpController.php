<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageErp;
use App\Domain\Erp\Queries\ErpOverview;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Queries\MyErp;
use App\Domain\Erp\Support\DeviceToken;
use App\Domain\Erp\Support\Erp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The ERP's first page and its settings, which is also where a company
 * turns the section on.
 */
class ErpController extends Controller
{
    public function show(Company $company, ErpOverview $overview): Response|RedirectResponse
    {
        // Someone who only has their own things here starts with them.
        if (! Gate::allows('erpSales', $company)) {
            return to_route('erp.me', $company);
        }

        return Inertia::render('erp/index', ['overview' => $overview->for($company)]);
    }

    public function me(Request $request, Company $company, MyErp $mine): Response
    {
        return Inertia::render('erp/me', ['mine' => $mine->for($company, $request->user(), DeviceToken::of($request))]);
    }

    public function settings(Company $company, Erp $erp, ErpPresenter $present, ManageErp $manage): Response
    {
        Gate::authorize('erpSettings', $company);

        return Inertia::render('erp/settings', [
            'settings' => $present->settings($erp->settings($company)),
            'currencies' => Erp::CURRENCIES,
            'currencyLocked' => $manage->hasAmounts($company),
            'can' => [
                'switch' => Gate::allows('update', $company),
                'finance' => Gate::allows('erpFinance', $company),
            ],
        ]);
    }

    public function update(Request $request, Company $company, ManageErp $manage): RedirectResponse
    {
        Gate::authorize('erpSettings', $company);

        $manage->update($company, $request->user(), $request->validate(ErpRules::settings()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.settings_saved')]);

        return back();
    }

    public function enable(Request $request, Company $company, ManageErp $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $manage->enable($company, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.enabled')]);

        return back();
    }

    public function disable(Request $request, Company $company, ManageErp $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $manage->disable($company, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.disabled')]);

        return to_route('erp.settings', $company);
    }
}
