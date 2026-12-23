<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManagePurchase;
use App\Domain\Erp\Actions\ManageStock;
use App\Domain\Erp\Actions\ManageSupplier;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\PurchasePayment;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Queries\StockLists;
use App\Domain\Erp\Queries\StockPresenter;
use App\Domain\Erp\Support\PurchasePdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use App\Http\Requests\Erp\StockRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Stock, suppliers and purchases, for whoever runs stock (see
 * EnsureStockEnabled). Amounts and quantities are strings.
 */
class ErpStockController extends Controller
{
    public function __construct(private CurrentCompany $current, private StockPresenter $present, private StockLists $lists) {}

    public function stock(): JsonResponse
    {
        return response()->json(['data' => $this->lists->stock()]);
    }

    public function movements(Request $request): JsonResponse
    {
        return response()->json($this->lists->movements($request->validate(StockRules::movementFilters())));
    }

    public function count(Request $request, ManageStock $manage): JsonResponse
    {
        /** @var array{day: string, note?: string|null, lines: list<array{item_id: int, quantity: string|int|float, unit_cost?: string|int|float|null}>} $data */
        $data = $request->validate(StockRules::count());
        $manage->count($this->company(), $request->user(), $data);

        return $this->stock();
    }

    public function takeOut(Request $request, CatalogItem $catalogItem, ManageStock $manage): JsonResponse
    {
        /** @var array{reason: string, quantity: string|int|float, day: string, project_id?: int|null, note?: string|null} $data */
        $data = $request->validate(StockRules::takeOut());
        $manage->takeOut($catalogItem, $request->user(), $data);

        return response()->json(['data' => $this->present->item($catalogItem->refresh())]);
    }

    public function suppliers(): JsonResponse
    {
        return response()->json(['data' => $this->lists->suppliers()]);
    }

    public function storeSupplier(Request $request, ManageSupplier $manage): JsonResponse
    {
        return response()->json(['data' => $this->present->supplier($manage->create($this->company(), $request->validate(StockRules::supplier())))], 201);
    }

    public function updateSupplier(Request $request, Supplier $supplier, ManageSupplier $manage): JsonResponse
    {
        return response()->json(['data' => $this->present->supplier($manage->update($supplier, $request->validate(StockRules::supplier())))]);
    }

    public function archiveSupplier(Request $request, Supplier $supplier, ManageSupplier $manage): JsonResponse
    {
        return response()->json(['data' => $this->present->supplier($manage->archive($supplier, $request->boolean('archived', true)))]);
    }

    public function destroySupplier(Supplier $supplier, ManageSupplier $manage): Response
    {
        $manage->delete($supplier);

        return response()->noContent();
    }

    public function purchases(Request $request): JsonResponse
    {
        return response()->json($this->lists->purchases($request->validate(StockRules::purchaseFilters())));
    }

    public function store(Request $request, ManagePurchase $manage): JsonResponse
    {
        $purchase = $manage->create($this->company(), $request->user(), $request->validate(StockRules::purchase()));

        return response()->json(['data' => $this->present->purchaseDetails($purchase)], 201);
    }

    public function show(Purchase $purchase): JsonResponse
    {
        return response()->json(['data' => $this->present->purchaseDetails($purchase)]);
    }

    public function update(Request $request, Purchase $purchase, ManagePurchase $manage): JsonResponse
    {
        return $this->show($manage->update($purchase, $request->validate(StockRules::purchase())));
    }

    public function destroy(Purchase $purchase, ManagePurchase $manage): Response
    {
        $manage->delete($purchase);

        return response()->noContent();
    }

    public function pdf(Purchase $purchase, PurchasePdf $pdf): Response
    {
        return response($pdf->render($purchase, $this->company()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.PurchasePdf::fileName($purchase).'"',
        ]);
    }

    public function order(Request $request, Purchase $purchase, ManagePurchase $manage): JsonResponse
    {
        $manage->order($this->company(), $purchase, $request->user());

        return $this->show($purchase->refresh());
    }

    public function reopen(Request $request, Purchase $purchase, ManagePurchase $manage): JsonResponse
    {
        $manage->reopen($purchase, $request->user());

        return $this->show($purchase->refresh());
    }

    public function cancel(Request $request, Purchase $purchase, ManagePurchase $manage): JsonResponse
    {
        $manage->cancel($purchase, $request->user());

        return $this->show($purchase->refresh());
    }

    public function close(Request $request, Purchase $purchase, ManagePurchase $manage): JsonResponse
    {
        $manage->close($purchase, $request->user());

        return $this->show($purchase->refresh());
    }

    public function receive(Request $request, Purchase $purchase, ManagePurchase $manage): JsonResponse
    {
        /** @var array{day: string, note?: string|null, lines: list<array{id: int, quantity: string|int|float}>} $data */
        $data = $request->validate(StockRules::goods());
        $manage->receive($purchase, $request->user(), $data);

        return $this->show($purchase->refresh());
    }

    public function sendBack(Request $request, Purchase $purchase, ManagePurchase $manage): JsonResponse
    {
        /** @var array{day: string, note?: string|null, lines: list<array{id: int, quantity: string|int|float}>} $data */
        $data = $request->validate(StockRules::goods());
        $manage->sendBack($purchase, $request->user(), $data);

        return $this->show($purchase->refresh());
    }

    public function pay(Request $request, Purchase $purchase, ManagePurchase $manage): JsonResponse
    {
        /** @var array{amount: string|int|float, paid_on: string, method: string, reference?: string|null} $data */
        $data = $request->validate(ErpRules::payment());
        $manage->pay($purchase, $request->user(), $data);

        return $this->show($purchase->refresh());
    }

    public function destroyPayment(Request $request, Purchase $purchase, PurchasePayment $payment, ManagePurchase $manage): JsonResponse
    {
        $manage->removePayment($purchase, $payment, $request->user());

        return $this->show($purchase->refresh());
    }

    private function company(): Company
    {
        $company = $this->current->get();
        abort_if($company === null, 404);

        return $company;
    }
}
