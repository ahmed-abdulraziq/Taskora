<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\PurchaseStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Products bought from a supplier: ordered, received in one go or more,
 * and paid for.
 *
 * @property int $id
 * @property int $company_id
 * @property int $supplier_id
 * @property PurchaseStatus $status
 * @property int|null $sequence
 * @property string|null $number
 * @property string|null $supplier_ref the supplier's own invoice number
 * @property string $currency
 * @property CarbonImmutable|null $ordered_on
 * @property CarbonImmutable|null $expected_on
 * @property numeric-string $extra_costs
 * @property numeric-string $subtotal
 * @property numeric-string $tax_total
 * @property numeric-string $total
 * @property numeric-string $paid_total
 * @property string|null $note
 * @property int|null $created_by
 * @property-read Supplier $supplier
 * @property-read User|null $creator
 */
class Purchase extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_purchases';

    protected $fillable = ['company_id', 'supplier_id', 'status', 'supplier_ref', 'currency', 'ordered_on', 'expected_on', 'extra_costs', 'note', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'supplier_id' => 'integer',
            'status' => PurchaseStatus::class,
            'sequence' => 'integer',
            'ordered_on' => 'immutable_date:Y-m-d',
            'expected_on' => 'immutable_date:Y-m-d',
            'extra_costs' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PurchaseLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<PurchasePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class)->orderBy('paid_on')->orderBy('id');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->orderBy('id');
    }
}
