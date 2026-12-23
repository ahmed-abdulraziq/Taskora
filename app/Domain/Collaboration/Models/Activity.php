<?php

namespace App\Domain\Collaboration\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change on a project or a task: who, what and when (T-402). The
 * values are kept as they were then, so the history doesn't change when a
 * status is renamed or a task deleted.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property int|null $task_id
 * @property int|null $user_id
 * @property string $event
 * @property array<string, mixed>|null $properties
 * @property CarbonImmutable|null $created_at
 * @property-read Project $project
 * @property-read Task|null $task
 * @property-read User|null $user
 */
class Activity extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $fillable = ['company_id', 'project_id', 'task_id', 'user_id', 'event', 'properties', 'internal'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'task_id' => 'integer',
            'user_id' => 'integer',
            'properties' => 'array',
            'internal' => 'boolean',
            'created_at' => 'datetime',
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
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
