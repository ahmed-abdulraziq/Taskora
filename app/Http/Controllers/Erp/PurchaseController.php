<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManagePurchase;
use App\Domain\Erp\Enums\PurchaseStatus;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\PurchasePayment;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Queries\StockLists;
use App\Domain\Erp\Queries\StockPresenter;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\PurchasePdf;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use App\Http\Requests\Erp\StockRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Purchase orders: writing them, receiving what came and paying for it.
 */
class PurchaseController extends Controller
{
    public function __construct(private StockPresenter $present) {}

    public function index(Request $request, Company $company, StockLists $lists): Response
    {
        $filters = $request->validate(StockRules::purchaseFilters());

        return Inertia::render('erp/purchases/index', [
            'purchases' => $lists->purchases($filters),
            'filters' => $filters,
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'company_id', 'name'])->map->only(['id', 'name']),
        ]);
    }

    public function create(Request $request, Company $company, Erp $erp, ErpPresenter $erpPresent): Response
    {
        $input = $request->validate(['supplier_id' => ['nullable', 'integer'], 'low' => ['nullable', 'boolean']]);

        return Inertia::render('erp/purchases/edit', [
            'purchase' => null,
            'supplierId' => isset($input['supplier_id']) ? (int) $input['supplier_id'] : null,
            'fromLow' => (bool) ($input['low'] ?? false),
            ...$this->editorProps($company, $erp, $erpPresent),
        ]);
    }

    public function store(Request $request, Company $company, ManagePurchase $manage): RedirectResponse
    {
        $purchase = $manage->create($company, $request->user(), $request->validate(StockRules::purchase()));
        $this->done('saved');

        return to_route('erp.purchases.show', [$company, $purchase]);
    }

    public function show(Company $company, Purchase $purchase, CompanyCalendar $calendar): Response
    {
        return Inertia::render('erp/purchases/show', [
            'purchase' => $this->present->purchaseDetails($purchase),
            'today' => $calendar->today()->toDateString(),
        ]);
    }

    public function edit(Company $company, Purchase $purchase, Erp $erp, ErpPresenter $erpPresent): Response|RedirectResponse
    {
        if ($purchase->status !== PurchaseStatus::Draft) {
            return to_route('erp.purchases.show', [$company, $purchase]);
        }

        return Inertia::render('erp/purchases/edit', [
            'purchase' => $this->present->purchaseDetails($purchase),
            'supplierId' => $purchase->supplier_id,
            'fromLow' => false,
            ...$this->editorProps($company, $erp, $erpPresent),
        ]);
    }

    public function update(Request $request, Company $company, Purchase $purchase, ManagePurchase $manage): RedirectResponse
    {
        $manage->update($purchase, $request->validate(StockRules::purchase()));
        $this->done('saved');

        return to_route('erp.purchases.show', [$company, $purchase]);
    }

    public function destroy(Company $company, Purchase $purchase, ManagePurchase $manage): RedirectResponse
    {
        $manage->delete($purchase);
        $this->done('deleted');

        return to_route('erp.purchases.index', $company);
    }

    public function pdf(Company $company, Purchase $purchase, PurchasePdf $pdf): HttpResponse
    {
        return response($pdf->render($purchase, $company), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.PurchasePdf::fileName($purchase).'"',
        ]);
    }

    public function order(Request $request, Company $company, Purchase $purchase, ManagePurchase $manage): RedirectResponse
    {
        $manage->order($company, $purchase, $request->user());

        return $this->done('ordered');
    }

    public function reopen(Request $request, Company $company, Purchase $purchase, ManagePurchase $manage): RedirectResponse
    {
        $manage->reopen($purchase, $request->user());

        return $this->done('reopened');
    }

    public function cancel(Request $request, Company $company, Purchase $purchase, ManagePurchase $manage): RedirectResponse
    {
        $manage->cancel($purchase, $request->user());

        return $this->done('cancelled');
    }

    public function close(Request $request, Company $company, Purchase $purchase, ManagePurchase $manage): RedirectResponse
    {
        $manage->close($purchase, $request->user());

        return $this->done('closed');
    }

    public function receive(Request $request, Company $company, Purchase $purchase, ManagePurchase $manage): RedirectResponse
    {
        /** @var array{day: string, note?: string|null, lines: list<array{id: int, quantity: string|int|float}>} $data */
        $data = $request->validate(StockRules::goods());
        $manage->receive($purchase, $request->user(), $data);

        return $this->done('received');
    }

    public function sendBack(Request $request, Company $company, Purchase $purchase, ManagePurchase $manage): RedirectResponse
    {
        /** @var array{day: string, note?: string|null, lines: list<array{id: int, quantity: string|int|float}>} $data */
        $data = $request->validate(StockRules::goods());
        $manage->sendBack($purchase, $request->user(), $data);

        return $this->done('sent_back');
    }

    public function pay(Request $request, Company $company, Purchase $purchase, ManagePurchase $manage): RedirectResponse
    {
        /** @var array{amount: string|int|float, paid_on: string, method: string, reference?: string|null} $data */
        $data = $request->validate(ErpRules::payment());
        $manage->pay($purchase, $request->user(), $data);

        return $this->done('paid');
    }

    public function destroyPayment(Request $request, Company $company, Purchase $purchase, PurchasePayment $payment, ManagePurchase $manage): RedirectResponse
    {
        $manage->removePayment($purchase, $payment, $request->user());

        return $this->done('payment_removed');
    }

    /**
     * @return array<string, mixed>
     */
    private function editorProps(Company $company, Erp $erp, ErpPresenter $present): array
    {
        return [
            'suppliers' => Supplier::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'company_id', 'name'])->map->only(['id', 'name']),
            'items' => CatalogItem::query()->where('tracks_stock', true)->whereNull('archived_at')->orderBy('name')->get()->map(fn (CatalogItem $item) => $this->present->item($item)),
            'settings' => $present->settings($erp->settings($company)),
        ];
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.purchase.'.$message)]);

        return back();
    }
}
