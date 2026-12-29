<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\PurchaseStatus;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\StockMovement;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * What's in stock, what moved, who it's bought from and what they're owed.
 */
class StockLists
{
    public function __construct(private StockPresenter $present) {}

    /**
     * Every product kept in stock, those running low first.
     *
     * @return array{items: list<array<string, mixed>>, value: numeric-string, low: int}
     */
    public function stock(): array
    {
        $items = CatalogItem::query()->where('tracks_stock', true)
            ->where(fn ($q) => $q->whereNull('archived_at')->orWhere('on_hand', '>', 0))
            ->orderBy('name')->get();

        return [
            'items' => array_values($items->sortBy(fn (CatalogItem $item) => $item->isLow() ? 0 : 1)->map(fn (CatalogItem $item) => $this->present->item($item))->all()),
            'value' => Money::sum($items->pluck('stock_value')),
            'low' => $items->filter(fn (CatalogItem $item) => $item->isLow())->count(),
        ];
    }

    /**
     * @param  array{item_id?: int|string|null, reason?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function movements(array $filters): LengthAwarePaginator
    {
        $page = StockMovement::query()
            ->when($filters['item_id'] ?? null, fn ($q, $id) => $q->where('item_id', $id))
            ->when($filters['reason'] ?? null, fn ($q, $reason) => $q->where('reason', $reason))
            ->with(['item', 'document:id,company_id,number', 'purchase:id,company_id,number', 'project:id,company_id,key,name', 'creator:id,name'])
            ->orderByDesc('id')->paginate(50)->withQueryString();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (StockMovement $movement) => $this->present->movement($movement));

        return $rows;
    }

    /**
     * @param  array{status?: string|null, supplier_id?: int|string|null, search?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function purchases(array $filters): LengthAwarePaginator
    {
        $page = Purchase::query()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['supplier_id'] ?? null, fn ($q, $id) => $q->where('supplier_id', $id))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($q) => $q->where('number', 'like', $like)->orWhere('supplier_ref', 'like', $like)
                    ->orWhereHas('supplier', fn ($q) => $q->where('name', 'like', $like)));
            })
            ->with('supplier')
            // Drafts, which have no number yet, come first.
            ->orderByRaw('sequence IS NOT NULL')->orderByDesc('sequence')->orderByDesc('id')
            ->paginate(30)->withQueryString();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (Purchase $purchase) => $this->present->purchase($purchase));

        return $rows;
    }

    /**
     * Suppliers with what was bought from each and what's left to pay.
     *
     * @return list<array<string, mixed>>
     */
    public function suppliers(): array
    {
        $sums = [];

        Purchase::query()->whereIn('status', PurchaseStatus::counted())->get(['id', 'company_id', 'supplier_id', 'total', 'paid_total'])
            ->each(function (Purchase $purchase) use (&$sums) {
                $sums[$purchase->supplier_id]['total'][] = $purchase->total;
                $sums[$purchase->supplier_id]['paid'][] = $purchase->paid_total;
            });

        return array_values(Supplier::query()->orderByRaw('archived_at IS NOT NULL')->orderBy('name')->get()->map(function (Supplier $supplier) use ($sums) {
            $total = Money::sum($sums[$supplier->id]['total'] ?? []);

            return [
                ...$this->present->supplier($supplier),
                'total' => $total,
                'balance' => Money::minus($total, Money::sum($sums[$supplier->id]['paid'] ?? [])),
            ];
        })->all());
    }

    /**
     * For the ERP's first page.
     *
     * @return array{low: int, value: numeric-string, owed: numeric-string, coming: int}
     */
    public function summary(): array
    {
        $stock = $this->stock();

        return [
            'low' => $stock['low'],
            'value' => $stock['value'],
            'owed' => Money::sum(array_column($this->suppliers(), 'balance')),
            'coming' => Purchase::query()->where('status', PurchaseStatus::Ordered->value)->count(),
        ];
    }
}
