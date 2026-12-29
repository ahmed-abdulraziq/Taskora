<?php

namespace App\Domain\Sprints\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Projects\Models\Project;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A time box of a project's work (T-501). Its tasks are the top-level
 * tasks put in it, with their subtasks; the rest of the open tasks are
 * the backlog.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property string $name
 * @property string|null $goal
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property SprintStatus $status
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property int|null $committed_points
 * @property int|null $committed_tasks
 * @property int|null $completed_points
 * @property int|null $completed_tasks
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Project $project
 */
class Sprint extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'project_id', 'name', 'goal', 'starts_on', 'ends_on', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => SprintStatus::class,
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'committed_points' => 'integer',
            'committed_tasks' => 'integer',
            'completed_points' => 'integer',
            'completed_tasks' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Every task in the sprint, subtasks included.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @return HasMany<SprintSnapshot, $this>
     */
    public function snapshots(): HasMany
    {
        return $this->hasMany(SprintSnapshot::class)->orderBy('day');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Planned and running sprints: the ones tasks can still go in.
     *
     * @param  Builder<Sprint>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', '!=', SprintStatus::Completed->value);
    }

    public function isActive(): bool
    {
        return $this->status === SprintStatus::Active;
    }

    public function isPlanned(): bool
    {
        return $this->status === SprintStatus::Planned;
    }

    public function isCompleted(): bool
    {
        return $this->status === SprintStatus::Completed;
    }
}
