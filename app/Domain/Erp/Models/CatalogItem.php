<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\ItemKind;
use App\Domain\Erp\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A service or product the company sells. A product's quantity can be kept
 * too; only StockLedger changes it.
 *
 * @property int $id
 * @property int $company_id
 * @property ItemKind $kind
 * @property string $name
 * @property string|null $sku
 * @property string|null $unit
 * @property numeric-string $price
 * @property numeric-string|null $tax_rate null follows the company's rate
 * @property string|null $description
 * @property bool $tracks_stock
 * @property numeric-string $on_hand
 * @property numeric-string $stock_value
 * @property numeric-string|null $unit_cost the average cost of one, null before any came
 * @property numeric-string|null $low_at
 * @property CarbonImmutable|null $archived_at
 */
class CatalogItem extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_items';

    protected $fillable = ['company_id', 'kind', 'name', 'sku', 'unit', 'price', 'tax_rate', 'description', 'tracks_stock', 'low_at'];

    protected $attributes = ['tracks_stock' => false, 'on_hand' => 0, 'stock_value' => 0];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'kind' => ItemKind::class,
            'price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tracks_stock' => 'boolean',
            'on_hand' => 'decimal:4',
            'stock_value' => 'decimal:2',
            'unit_cost' => 'decimal:4',
            'low_at' => 'decimal:4',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'item_id');
    }

    public function isLow(): bool
    {
        return $this->tracks_stock && $this->archived_at === null && $this->low_at !== null && Money::compare($this->on_hand, $this->low_at) <= 0;
    }
}
