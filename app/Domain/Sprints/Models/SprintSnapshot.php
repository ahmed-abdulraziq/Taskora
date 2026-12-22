<?php

namespace App\Domain\Sprints\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of a running sprint was left at the end of one day (T-502):
 * the burndown is drawn from these, not from today's state alone.
 *
 * @property int $id
 * @property int $company_id
 * @property int $sprint_id
 * @property CarbonImmutable $day
 * @property int $total_points
 * @property int $remaining_points
 * @property int $total_tasks
 * @property int $remaining_tasks
 */
class SprintSnapshot extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'sprint_id', 'day', 'total_points', 'remaining_points', 'total_tasks', 'remaining_tasks',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'sprint_id' => 'integer',
            'day' => 'date',
            'total_points' => 'integer',
            'remaining_points' => 'integer',
            'total_tasks' => 'integer',
            'remaining_tasks' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Sprint, $this>
     */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }
}
