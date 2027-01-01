<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\StatementCovers;
use App\Domain\Tasks\Enums\RepeatFrequency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A statement that comes back: a draft is made on next_on from the latest
 * one issued.
 *
 * @property int $id
 * @property int $company_id
 * @property RepeatFrequency $frequency
 * @property StatementCovers|null $covers
 * @property CarbonImmutable $anchor_on
 * @property int $step
 * @property CarbonImmutable $next_on
 * @property CarbonImmutable|null $ends_on
 * @property int|null $created_by
 */
class StatementRepeat extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_statement_repeats';

    protected $fillable = ['company_id', 'frequency', 'covers', 'anchor_on', 'step', 'next_on', 'ends_on', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'frequency' => RepeatFrequency::class,
            'covers' => StatementCovers::class,
            'anchor_on' => 'immutable_date:Y-m-d',
            'step' => 'integer',
            'next_on' => 'immutable_date:Y-m-d',
            'ends_on' => 'immutable_date:Y-m-d',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return HasMany<ErpDocument, $this>
     */
    public function statements(): HasMany
    {
        return $this->hasMany(ErpDocument::class, 'repeat_id');
    }

    /**
     * @return array{frequency: string, covers: string|null, next_on: string, ends_on: string|null}
     */
    public function present(): array
    {
        return [
            'frequency' => $this->frequency->value,
            'covers' => $this->covers?->value,
            'next_on' => $this->next_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
        ];
    }
}
