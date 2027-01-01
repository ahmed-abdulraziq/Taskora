<?php

namespace App\Domain\Market\Models;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Market\Enums\AgreementStatus;
use App\Domain\Market\Enums\OfferStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One freelancer's offer on one project: only they and the company see
 * it. What the two say to each other, and what they agree on, hangs off
 * it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $market_project_id
 * @property int $user_id
 * @property numeric-string $amount
 * @property int $days
 * @property string $message
 * @property OfferStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Company|null $company
 * @property-read MarketProject $project
 * @property-read User $user
 * @property-read FreelancerProfile|null $profile
 * @property-read MarketAgreement|null $agreement
 */
class MarketOffer extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'market_project_id', 'user_id', 'amount', 'days', 'message', 'status'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'market_project_id' => 'integer',
            'user_id' => 'integer',
            'amount' => 'decimal:2',
            'days' => 'integer',
            'status' => OfferStatus::class,
        ];
    }

    /**
     * @return BelongsTo<MarketProject, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(MarketProject::class, 'market_project_id')->withoutGlobalScope(CompanyScope::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<FreelancerProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(FreelancerProfile::class, 'user_id', 'user_id');
    }

    /**
     * @return HasMany<MarketMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(MarketMessage::class);
    }

    /**
     * The agreement that stands: the last one, unless it was turned down
     * before any work.
     *
     * @return HasOne<MarketAgreement, $this>
     */
    public function agreement(): HasOne
    {
        return $this->hasOne(MarketAgreement::class)->withoutGlobalScope(CompanyScope::class)->ofMany(['id' => 'max'], fn ($q) => $q
            ->where(fn ($q) => $q->where('status', '!=', AgreementStatus::Cancelled)->orWhereNotNull('started_at')));
    }
}
