<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $purchase_id
 * @property int $position
 * @property int $item_id
 * @property string $description
 * @property string|null $unit
 * @property numeric-string $quantity
 * @property numeric-string $received
 * @property numeric-string $unit_price
 * @property numeric-string $tax_rate
 * @property numeric-string $net before tax
 * @property numeric-string|null $unit_cost what one adds to the stock's value
 * @property-read CatalogItem $item
 */
class PurchaseLine extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_purchase_lines';

    protected $fillable = ['company_id', 'purchase_id', 'position', 'item_id', 'description', 'unit', 'quantity', 'received', 'unit_price', 'tax_rate', 'net', 'unit_cost'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'purchase_id' => 'integer',
            'position' => 'integer',
            'item_id' => 'integer',
            'quantity' => 'decimal:4',
            'received' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'net' => 'decimal:2',
            'unit_cost' => 'decimal:6',
        ];
    }

    /**
     * @return BelongsTo<CatalogItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'item_id');
    }
}
