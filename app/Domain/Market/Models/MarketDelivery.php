<?php

namespace App\Domain\Market\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Work a freelancer handed over, and what the company said about it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $market_agreement_id
 * @property string $note
 * @property string|null $file_disk
 * @property string|null $file_path
 * @property string|null $file_name
 * @property string|null $file_mime
 * @property int|null $file_size
 * @property string|null $response accepted or changes
 * @property string|null $response_note
 * @property CarbonImmutable|null $responded_at
 * @property CarbonImmutable|null $created_at
 * @property-read MarketAgreement $agreement
 */
class MarketDelivery extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'market_agreement_id', 'note', 'file_disk', 'file_path', 'file_name', 'file_mime', 'file_size', 'response', 'response_note', 'responded_at'];

    protected $hidden = ['file_disk', 'file_path'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'market_agreement_id' => 'integer',
            'file_size' => 'integer',
            'responded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<MarketAgreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(MarketAgreement::class, 'market_agreement_id');
    }
}
