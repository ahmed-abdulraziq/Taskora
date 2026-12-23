<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\ItemKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A service or product the company sells. Stock isn't tracked.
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
 * @property CarbonImmutable|null $archived_at
 */
class CatalogItem extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_items';

    protected $fillable = ['company_id', 'kind', 'name', 'sku', 'unit', 'price', 'tax_rate', 'description'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'kind' => ItemKind::class,
            'price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
