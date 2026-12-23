<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\CatalogItem;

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
        return CatalogItem::query()->create([...$data, 'company_id' => $company->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CatalogItem $item, array $data): CatalogItem
    {
        $item->fill($data)->save();

        return $item;
    }

    public function archive(CatalogItem $item, bool $archived = true): CatalogItem
    {
        $item->forceFill(['archived_at' => $archived ? ($item->archived_at ?? now()) : null])->save();

        return $item;
    }

    public function delete(CatalogItem $item): void
    {
        $item->delete();
    }
}
