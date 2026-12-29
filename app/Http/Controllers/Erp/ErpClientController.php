<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\RemindClients;
use App\Domain\Erp\Actions\UpdateClientDetails;
use App\Domain\Erp\Queries\ClientAccount;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Support\ClientAccountPdf;
use App\Domain\Erp\Support\Erp;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company's clients from the money side: their registered details,
 * how long they have to pay, and what they owe.
 */
class ErpClientController extends Controller
{
    public function __construct(private CompanyCalendar $calendar) {}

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

    public function show(Request $request, Company $company, Client $client, ClientAccount $account, ErpPresenter $present, Erp $erp): Response
    {
        Gate::authorize('erpSales', $company);
        [$from, $to] = $this->period($request);

        return Inertia::render('erp/clients/show', [
            'client' => $present->client($client),
            'filters' => ['from' => $from, 'to' => $to],
            'currency' => $erp->settings($company)->currency,
            'account' => $account->for($client, $from, $to),
        ]);
    }

    public function pdf(Request $request, Company $company, Client $client, ClientAccountPdf $pdf): HttpResponse
    {
        Gate::authorize('erpSales', $company);
        [$from, $to] = $this->period($request);

        return response($pdf->render($company, $client, $from, $to), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"account-{$client->id}-{$from}-{$to}.pdf\"",
        ]);
    }

    public function remind(Request $request, Company $company, Client $client, RemindClients $remind): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $remind->now($company, $client, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.account.reminded')]);

        return back();
    }

    /**
     * This year so far, unless asked otherwise.
     *
     * @return array{0: string, 1: string}
     */
    private function period(Request $request): array
    {
        $data = $request->validate(ErpRules::period());
        $today = $this->calendar->today();

        return [$data['from'] ?? $today->startOfYear()->toDateString(), $data['to'] ?? $today->toDateString()];
    }

    public function update(Request $request, Company $company, Client $client, UpdateClientDetails $update): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $update->handle($client, $request->validate(ErpRules::client()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('clients.saved')]);

        return back();
    }
}
