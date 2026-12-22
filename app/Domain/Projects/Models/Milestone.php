<?php

namespace App\Domain\Projects\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A dated goal inside a project (T-304). Tasks belong to at most one, and
 * its progress is the share of them that are done.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property string $name
 * @property string|null $description
 * @property CarbonImmutable $due_on
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property int|null $tasks_count
 * @property int|null $tasks_done_count
 * @property-read Project $project
 */
class Milestone extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'project_id', 'name', 'description', 'due_on', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'due_on' => 'date',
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
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Counts its tasks and the done ones, for progress.
     *
     * @param  Builder<Milestone>  $query
     */
    public function scopeWithProgress(Builder $query): void
    {
        $query->withCount([
            'tasks',
            'tasks as tasks_done_count' => fn ($q) => $q->whereNotNull('completed_at'),
        ]);
    }

    /**
     * Done tasks as a whole percentage, 0 with no tasks.
     */
    public function progress(): int
    {
        $total = (int) ($this->tasks_count ?? 0);

        return $total === 0 ? 0 : (int) round(100 * (int) ($this->tasks_done_count ?? 0) / $total);
    }
}
