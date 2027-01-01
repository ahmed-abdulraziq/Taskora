<?php

namespace App\Domain\Performance\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Performance\Enums\ReviewLevel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A manager's review of someone: a draft only its writer sees until it's
 * shared, then as it was written.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property int|null $reviewer_id
 * @property string $reviewer_name
 * @property CarbonImmutable $from_month
 * @property CarbonImmutable $to_month
 * @property ReviewLevel|null $level
 * @property string|null $strengths
 * @property string|null $improve
 * @property string|null $goals
 * @property array<string, mixed>|null $numbers
 * @property CarbonImmutable|null $shared_at
 * @property string|null $reply
 * @property CarbonImmutable|null $acknowledged_at
 * @property-read User $user
 * @property-read User|null $reviewer
 */
class PerformanceReview extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'user_id', 'reviewer_id', 'reviewer_name', 'from_month', 'to_month', 'level', 'strengths', 'improve', 'goals', 'numbers', 'shared_at', 'reply', 'acknowledged_at'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'reviewer_id' => 'integer',
            'from_month' => 'immutable_date',
            'to_month' => 'immutable_date',
            'level' => ReviewLevel::class,
            'numbers' => 'array',
            'shared_at' => 'immutable_datetime',
            'acknowledged_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
