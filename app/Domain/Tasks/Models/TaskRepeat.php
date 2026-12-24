<?php

namespace App\Domain\Tasks\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Tasks\Enums\RepeatFrequency;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A task that comes back: on next_on a new one is copied from task_id,
 * which then points at the copy.
 *
 * @property int $id
 * @property int $company_id
 * @property int $task_id
 * @property RepeatFrequency $frequency
 * @property CarbonImmutable $anchor_on
 * @property int $step
 * @property CarbonImmutable $next_on
 * @property CarbonImmutable|null $ends_on
 * @property int $created_by
 * @property-read Task $task
 * @property-read User $creator
 */
class TaskRepeat extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'task_id', 'frequency', 'anchor_on', 'step', 'next_on', 'ends_on', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'task_id' => 'integer',
            'frequency' => RepeatFrequency::class,
            'anchor_on' => 'immutable_date:Y-m-d',
            'step' => 'integer',
            'next_on' => 'immutable_date:Y-m-d',
            'ends_on' => 'immutable_date:Y-m-d',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * What a task shows of it.
     *
     * @return array{frequency: string, next_on: string, ends_on: string|null}
     */
    public function present(): array
    {
        return [
            'frequency' => $this->frequency->value,
            'next_on' => $this->next_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
        ];
    }
}
