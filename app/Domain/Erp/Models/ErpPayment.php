<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money a client paid towards a statement, written down by hand.
 *
 * @property int $id
 * @property int $company_id
 * @property int $document_id
 * @property numeric-string $amount
 * @property CarbonImmutable $paid_on
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property int|null $created_by
 * @property-read ErpDocument $document
 */
class ErpPayment extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_payments';

    protected $fillable = ['company_id', 'document_id', 'amount', 'paid_on', 'method', 'reference', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'document_id' => 'integer',
            'amount' => 'decimal:2',
            'paid_on' => 'immutable_date:Y-m-d',
            'method' => PaymentMethod::class,
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ErpDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ErpDocument::class, 'document_id');
    }
}
