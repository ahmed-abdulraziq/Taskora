<?php

namespace App\Domain\Market\Models;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Market\Enums\ProjectState;
use App\Domain\Market\Enums\Specialty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Work a company posted for freelancers, on the public marketplace.
 *
 * @property int $id
 * @property int $company_id
 * @property string $title
 * @property string $description
 * @property Specialty $specialty
 * @property list<string> $skills
 * @property numeric-string $budget_min
 * @property numeric-string $budget_max
 * @property string $currency
 * @property int $days
 * @property CarbonImmutable $closes_on
 * @property ProjectState $status
 * @property CarbonImmutable|null $hidden_at
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Company|null $company
 * @property-read User|null $creator
 */
class MarketProject extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'title', 'description', 'specialty', 'skills', 'budget_min', 'budget_max', 'currency', 'days', 'closes_on', 'status', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'specialty' => Specialty::class,
            'skills' => 'json:unicode',
            'budget_min' => 'decimal:2',
            'budget_max' => 'decimal:2',
            'days' => 'integer',
            'closes_on' => 'immutable_date',
            'status' => ProjectState::class,
            'hidden_at' => 'immutable_datetime',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Named for the {offer} route parameter.
     *
     * @return HasMany<MarketOffer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(MarketOffer::class);
    }

    /**
     * @return HasMany<MarketAgreement, $this>
     */
    public function agreements(): HasMany
    {
        return $this->hasMany(MarketAgreement::class);
    }

    /**
     * What anyone can open: not taken down, and its company in good
     * standing. Says nothing about offers.
     *
     * @param  Builder<MarketProject>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->whereNull('hidden_at')->whereHas('company', fn ($q) => $q->whereNull('suspended_at'));
    }

    /**
     * @param  Builder<MarketProject>  $query
     */
    public function scopeTakingOffers(Builder $query): void
    {
        $query->where('status', ProjectState::Open)->whereDate('closes_on', '>=', today()->toDateString());
    }

    /**
     * Through the whole of its last day, everywhere.
     */
    public function takesOffers(): bool
    {
        return $this->status === ProjectState::Open && $this->hidden_at === null && $this->closes_on->toDateString() >= today()->toDateString();
    }
}
