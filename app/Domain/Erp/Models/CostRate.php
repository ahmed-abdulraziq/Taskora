<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an hour of someone's work costs the company, from a day on. Only
 * people with erp.finance ever see it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property numeric-string $hourly_cost
 * @property CarbonImmutable $effective_from
 * @property-read User $user
 */
class CostRate extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_cost_rates';

    protected $fillable = ['company_id', 'user_id', 'hourly_cost', 'effective_from'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'hourly_cost' => 'decimal:2',
            'effective_from' => 'immutable_date:Y-m-d',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
