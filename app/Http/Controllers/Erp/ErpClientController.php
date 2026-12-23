<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\UpdateClientDetails;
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
 * The company's clients from the money side: their registered details,
 * how long they have to pay, and what they owe.
 */
class ErpClientController extends Controller
{
    public function index(Company $company, ErpPresenter $present, Erp $erp): Response
    {
        Gate::authorize('erpSales', $company);

        return Inertia::render('erp/clients', [
            'clients' => $present->clients(),
            'currency' => $erp->settings($company)->currency,
            'paymentDays' => $erp->settings($company)->payment_days,
            'canManageClients' => Gate::allows('manageClients', $company),
        ]);
    }

    public function update(Request $request, Company $company, Client $client, UpdateClientDetails $update): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $update->handle($client, $request->validate(ErpRules::client()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('clients.saved')]);

        return back();
    }
}
