<?php

namespace App\Domain\Market\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Models\Expense;
use App\Domain\Market\Enums\AgreementStatus;
use App\Domain\Market\Enums\MarketSide;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a company and a freelancer agreed on: the work, its price and its
 * day. The company writes it, the freelancer agrees or doesn't, and the
 * freelancer has their place in the project for as long as it runs.
 *
 * @property int $id
 * @property int $company_id
 * @property int $market_project_id
 * @property int $market_offer_id
 * @property int $user_id
 * @property int|null $project_id
 * @property numeric-string $amount
 * @property string $currency
 * @property string $deliverables
 * @property CarbonImmutable $due_on
 * @property AgreementStatus $status
 * @property int $revision
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property MarketSide|null $cancelled_side
 * @property string|null $cancel_reason
 * @property CarbonImmutable|null $paid_at
 * @property int|null $paid_by
 * @property CarbonImmutable|null $received_at
 * @property int|null $expense_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property-read MarketOffer $offer
 * @property-read Project|null $project
 * @property-read Expense|null $expense
 * @property-read User $user
 */
class MarketAgreement extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'market_project_id' => 'integer',
            'market_offer_id' => 'integer',
            'user_id' => 'integer',
            'project_id' => 'integer',
            'amount' => 'decimal:2',
            'due_on' => 'immutable_date',
            'status' => AgreementStatus::class,
            'revision' => 'integer',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'cancelled_side' => MarketSide::class,
            'paid_at' => 'immutable_datetime',
            'paid_by' => 'integer',
            'received_at' => 'immutable_datetime',
            'expense_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MarketOffer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(MarketOffer::class, 'market_offer_id');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<MarketDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(MarketDelivery::class);
    }

    /**
     * @return HasMany<MarketReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(MarketReview::class);
    }

    /**
     * @param  Builder<MarketAgreement>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $query->whereIn('status', AgreementStatus::running());
    }
}
