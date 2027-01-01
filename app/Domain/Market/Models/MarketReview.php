<?php

namespace App\Domain\Market\Models;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Market\Enums\MarketSide;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one side thought of the other after the work. The two appear
 * together, so neither is an answer to the other.
 *
 * @property int $id
 * @property int $company_id
 * @property int $market_agreement_id
 * @property int $freelancer_id
 * @property int|null $author_id
 * @property MarketSide $side who wrote it
 * @property int $rating
 * @property string|null $body
 * @property CarbonImmutable $shown_at
 * @property CarbonImmutable|null $created_at
 * @property-read Company|null $company
 * @property-read User $freelancer
 * @property-read MarketAgreement $agreement
 */
class MarketReview extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'market_agreement_id', 'freelancer_id', 'author_id', 'side', 'rating', 'body', 'shown_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'market_agreement_id' => 'integer',
            'freelancer_id' => 'integer',
            'author_id' => 'integer',
            'side' => MarketSide::class,
            'rating' => 'integer',
            'shown_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function freelancer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'freelancer_id');
    }

    /**
     * @return BelongsTo<MarketAgreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(MarketAgreement::class, 'market_agreement_id');
    }

    /**
     * @param  Builder<MarketReview>  $query
     */
    public function scopeShown(Builder $query): void
    {
        $query->where('shown_at', '<=', now());
    }
}
