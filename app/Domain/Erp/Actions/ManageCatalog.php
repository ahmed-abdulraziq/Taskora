<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\ItemKind;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\PurchaseLine;
use App\Domain\Erp\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * The company's services and products. Documents copy an item's name and
 * price, so changing or removing one never touches them.
 */
class ManageCatalog
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): CatalogItem
    {
        return CatalogItem::query()->create([...$this->stocked($data), 'company_id' => $company->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CatalogItem $item, array $data): CatalogItem
    {
        $item->fill($this->stocked($data));

        // Its quantity would be lost from sight.
        if ($item->getOriginal('tracks_stock') && ! $item->tracks_stock && Money::compare($item->on_hand, 0) !== 0) {
            throw ValidationException::withMessages(['tracks_stock' => __('erp.errors.still_in_stock')]);
        }

        $item->save();

        return $item;
    }

    public function archive(CatalogItem $item, bool $archived = true): CatalogItem
    {
        $item->forceFill(['archived_at' => $archived ? ($item->archived_at ?? now()) : null])->save();

        return $item;
    }

    public function delete(CatalogItem $item): void
    {
        if ($item->movements()->exists() || PurchaseLine::query()->where('item_id', $item->id)->exists()) {
            throw ValidationException::withMessages(['item' => __('erp.errors.item_has_movements')]);
        }

        $item->delete();
    }

    /**
     * Only a product has a quantity.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function stocked(array $data): array
    {
        return $data['kind'] === ItemKind::Product->value ? $data : [...$data, 'tracks_stock' => false, 'low_at' => null];
    }
}
