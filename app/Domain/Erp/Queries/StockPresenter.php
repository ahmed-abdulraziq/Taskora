<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\PurchaseStatus;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\PurchaseLine;
use App\Domain\Erp\Models\PurchasePayment;
use App\Domain\Erp\Models\StockMovement;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Support\Money;
use App\Domain\TimeTracking\Support\CompanyCalendar;

/**
 * Stock, purchases and suppliers as the pages and the API show them.
 */
class StockPresenter
{
    public function __construct(private CompanyCalendar $calendar) {}

    /**
     * @return array<string, mixed>
     */
    public function item(CatalogItem $item): array
    {
        return [
            ...$item->only(['id', 'name', 'sku', 'unit', 'on_hand', 'stock_value', 'unit_cost', 'low_at']),
            'low' => $item->isLow(),
            'archived' => $item->archived_at !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function movement(StockMovement $movement): array
    {
        return [
            ...$movement->only(['id', 'quantity', 'value', 'on_hand', 'note']),
            'reason' => $movement->reason->value,
            'day' => $movement->day->toDateString(),
            'item' => $movement->item->only(['id', 'name', 'unit']),
            'document' => $movement->document?->only(['id', 'number']),
            'purchase' => $movement->purchase?->only(['id', 'number']),
            'project' => $movement->project?->only(['id', 'key', 'name']),
            'by' => $movement->creator?->name,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function supplier(Supplier $supplier): array
    {
        return [
            ...$supplier->only(['id', 'name', 'contact_name', 'email', 'phone', 'tax_number', 'address', 'note']),
            'archived' => $supplier->archived_at !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function purchase(Purchase $purchase): array
    {
        return [
            ...$purchase->only(['id', 'number', 'supplier_ref', 'currency', 'total', 'paid_total']),
            'status' => $purchase->status->value,
            'supplier' => $purchase->supplier->only(['id', 'name']),
            'ordered_on' => $purchase->ordered_on?->toDateString(),
            'expected_on' => $purchase->expected_on?->toDateString(),
            'late' => $purchase->status === PurchaseStatus::Ordered && $purchase->expected_on !== null
                && $purchase->expected_on->toDateString() < $this->calendar->today()->toDateString(),
            'balance' => $purchase->status->counts() ? Money::minus($purchase->total, $purchase->paid_total) : '0.00',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function purchaseDetails(Purchase $purchase): array
    {
        $purchase->loadMissing(['supplier', 'creator', 'lines.item', 'payments', 'movements.item', 'movements.document', 'movements.purchase', 'movements.project', 'movements.creator']);

        return [
            ...$this->purchase($purchase),
            ...$purchase->only(['extra_costs', 'subtotal', 'tax_total', 'note']),
            'supplier' => $this->supplier($purchase->supplier),
            'created_by' => $purchase->creator?->name,
            'lines' => $purchase->lines->map(fn (PurchaseLine $line) => [
                ...$line->only(['id', 'item_id', 'description', 'unit', 'quantity', 'received', 'unit_price', 'tax_rate', 'net', 'unit_cost']),
                'on_hand' => $line->item->on_hand,
            ])->all(),
            'payments' => $purchase->payments->map(fn (PurchasePayment $payment) => $this->payment($payment))->all(),
            'movements' => $purchase->movements->map(fn (StockMovement $movement) => $this->movement($movement))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payment(PurchasePayment $payment): array
    {
        return [
            ...$payment->only(['id', 'amount', 'reference']),
            'paid_on' => $payment->paid_on->toDateString(),
            'method' => $payment->method->value,
        ];
    }
}
