<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageCatalog;
use App\Domain\Erp\Actions\ManageErp;
use App\Domain\Erp\Actions\ManageRates;
use App\Domain\Erp\Actions\RemindClients;
use App\Domain\Erp\Actions\UpdateClientDetails;
use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\CostRate;
use App\Domain\Erp\Queries\ClientAccount;
use App\Domain\Erp\Queries\ErpOverview;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Queries\Journal;
use App\Domain\Erp\Queries\ProfitReport;
use App\Domain\Erp\Queries\RateList;
use App\Domain\Erp\Support\Erp;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The ERP outside its documents and expenses: settings, overview,
 * catalogue, rates, clients' details and profit. Amounts are strings.
 */
class ErpController extends Controller
{
    public function __construct(private CurrentCompany $current, private ErpPresenter $present) {}

    public function settings(Erp $erp): JsonResponse
    {
        Gate::authorize('erpSettings', $this->current->get());

        return response()->json(['data' => $this->present->settings($erp->settings())]);
    }

    public function updateSettings(Request $request, ManageErp $manage): JsonResponse
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('erpSettings', $company);

        return response()->json(['data' => $this->present->settings($manage->update($company, $request->user(), $request->validate(ErpRules::settings())))]);
    }

    public function overview(ErpOverview $overview): JsonResponse
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('erpSales', $company);

        return response()->json(['data' => $overview->for($company)]);
    }

    public function items(): JsonResponse
    {
        Gate::authorize('erpSales', $this->current->get());

        return response()->json(['data' => CatalogItem::query()->orderBy('name')->get()->map(fn (CatalogItem $item) => $this->present->item($item))]);
    }

    public function storeItem(Request $request, ManageCatalog $manage): JsonResponse
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('erpSales', $company);

        return response()->json(['data' => $this->present->item($manage->create($company, $request->validate(ErpRules::item())))], 201);
    }

    public function updateItem(Request $request, CatalogItem $catalogItem, ManageCatalog $manage): JsonResponse
    {
        Gate::authorize('erpSales', $this->current->get());

        return response()->json(['data' => $this->present->item($manage->update($catalogItem, $request->validate(ErpRules::item())))]);
    }

    public function archiveItem(Request $request, CatalogItem $catalogItem, ManageCatalog $manage): JsonResponse
    {
        Gate::authorize('erpSales', $this->current->get());

        return response()->json(['data' => $this->present->item($manage->archive($catalogItem, $request->boolean('archived', true)))]);
    }

    public function destroyItem(CatalogItem $catalogItem, ManageCatalog $manage): Response
    {
        Gate::authorize('erpSales', $this->current->get());
        $manage->delete($catalogItem);

        return response()->noContent();
    }

    public function rates(RateList $rates): JsonResponse
    {
        Gate::authorize('erpSales', $this->current->get());

        return response()->json(['data' => [
            'bill_rates' => $rates->bill(),
            // Null for anyone who can't see what people cost.
            'cost_rates' => Gate::allows('erpFinance', $this->current->get()) ? $rates->cost() : null,
        ]]);
    }

    public function storeBillRate(Request $request, ManageRates $manage): JsonResponse
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('erpSales', $company);
        /** @var array{target: 'default'|'project'|'client'|'person', target_id?: int|string|null, hourly_rate: string|int|float} $data */
        $data = $request->validate(ErpRules::billRate());
        $rate = $manage->setBillRate($company, $request->user(), $data['target'], isset($data['target_id']) ? (int) $data['target_id'] : null, (string) $data['hourly_rate']);

        return response()->json(['data' => $rate->only(['id', 'project_id', 'client_id', 'user_id', 'hourly_rate'])]);
    }

    public function destroyBillRate(BillRate $billRate): Response
    {
        Gate::authorize('erpSales', $this->current->get());
        $billRate->delete();

        return response()->noContent();
    }

    public function storeCostRate(Request $request, ManageRates $manage): JsonResponse
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('erpFinance', $company);
        $data = $request->validate(ErpRules::costRate());
        $rate = $manage->setCostRate($company, $request->user(), (int) $data['user_id'], (string) $data['hourly_cost'], $data['effective_from']);

        return response()->json(['data' => [
            'id' => $rate->id, 'user_id' => $rate->user_id, 'hourly_cost' => $rate->hourly_cost, 'effective_from' => $rate->effective_from->toDateString(),
        ]]);
    }

    public function destroyCostRate(Request $request, CostRate $costRate, ManageRates $manage): Response
    {
        Gate::authorize('erpFinance', $this->current->get());
        $manage->deleteCostRate($costRate, $request->user());

        return response()->noContent();
    }

    public function clients(): JsonResponse
    {
        Gate::authorize('erpSales', $this->current->get());

        return response()->json(['data' => $this->present->clients()]);
    }

    public function updateClient(Request $request, Client $client, UpdateClientDetails $update): JsonResponse
    {
        Gate::authorize('erpSales', $this->current->get());

        return response()->json(['data' => $this->present->client($update->handle($client, $request->validate(ErpRules::client())))]);
    }

    public function clientAccount(Request $request, Client $client, ClientAccount $account, CompanyCalendar $calendar, Erp $erp): JsonResponse
    {
        Gate::authorize('erpSales', $this->current->get());
        $data = $request->validate(ErpRules::period());
        $from = $data['from'] ?? $calendar->today()->startOfYear()->toDateString();
        $to = $data['to'] ?? $calendar->today()->toDateString();

        return response()->json(['data' => ['from' => $from, 'to' => $to, 'currency' => $erp->settings()->currency, ...$account->for($client, $from, $to)]]);
    }

    public function remindClient(Request $request, Client $client, RemindClients $remind): Response
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('erpSales', $company);
        $remind->now($company, $client, $request->user());

        return response()->noContent();
    }

    /**
     * Double entries for the accountant. An amount above zero is a debit,
     * below it a credit. Salaries and advances are left out for anyone
     * without erp.payroll.
     */
    public function journal(Request $request, Journal $journal, CompanyCalendar $calendar, Erp $erp): JsonResponse
    {
        Gate::authorize('erpFinance', $this->current->get());
        $data = $request->validate(ErpRules::period());
        $from = $data['from'] ?? $calendar->today()->startOfMonth()->toDateString();
        $to = $data['to'] ?? $calendar->today()->toDateString();
        $people = $erp->can(CompanyPermission::ErpPayroll);
        $entries = $journal->entries($from, $to, $people);

        return response()->json(['data' => [
            'from' => $from, 'to' => $to, 'currency' => $erp->settings()->currency, 'with_salaries' => $people,
            'accounts' => $journal->totals($entries), 'entries' => $entries,
        ]]);
    }

    public function profit(Request $request, Erp $erp, ProfitReport $profit, CompanyCalendar $calendar): JsonResponse
    {
        $data = $request->validate(ErpRules::period());
        $projects = $erp->profitProjectIds($request->user());
        abort_if($projects === [], 403);
        $from = $data['from'] ?? $calendar->today()->startOfYear()->toDateString();
        $to = $data['to'] ?? $calendar->today()->toDateString();

        return response()->json(['data' => [
            'from' => $from,
            'to' => $to,
            'currency' => $erp->settings()->currency,
            ...$profit->run($from, $to, $projects, $erp->finance()),
        ]]);
    }
}
