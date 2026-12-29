<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Money the company paid a supplier, written down by hand.
 *
 * @property int $id
 * @property int $company_id
 * @property int $purchase_id
 * @property numeric-string $amount
 * @property CarbonImmutable $paid_on
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property int|null $created_by
 */
class PurchasePayment extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_purchase_payments';

    protected $fillable = ['company_id', 'purchase_id', 'amount', 'paid_on', 'method', 'reference', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'purchase_id' => 'integer',
            'amount' => 'decimal:2',
            'paid_on' => 'immutable_date:Y-m-d',
            'method' => PaymentMethod::class,
            'created_by' => 'integer',
        ];
    }
}
