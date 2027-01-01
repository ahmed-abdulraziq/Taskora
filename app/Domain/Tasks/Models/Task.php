<?php

namespace App\Domain\Tasks\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Projects\Models\Label;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\Tasks\Enums\StatusCategory;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskType;
use App\Domain\Tasks\Events\TaskChanged;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A task or, with a parent, a subtask. Numbered per project: VTX-123.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property int|null $parent_id
 * @property int|null $milestone_id
 * @property int|null $sprint_id
 * @property int $status_id
 * @property int $number
 * @property string $title
 * @property string|null $description
 * @property TaskType $type
 * @property TaskPriority $priority
 * @property int|null $story_points
 * @property int|null $estimate_minutes
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $completed_at
 * @property int $position
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read string $ref
 * @property-read Project $project
 * @property-read TaskStatus $status
 * @property-read Task|null $parent
 * @property-read Milestone|null $milestone
 * @property-read Sprint|null $sprint
 * @property-read Collection<int, Task> $subtasks
 * @property-read TaskRepeat|null $repeat
 * @property array<int|string, string|int|float|bool>|null $field_values what the project's own fields hold, by field id
 * @property-read Collection<int, User> $assignees
 * @property-read Collection<int, Label> $labels
 * @property-read Collection<int, Task> $blockers
 * @property-read Collection<int, Task> $blocking
 */
#[UseFactory(TaskFactory::class)]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'company_id', 'project_id', 'parent_id', 'milestone_id', 'sprint_id', 'status_id', 'number', 'title', 'description',
        'type', 'priority', 'story_points', 'estimate_minutes', 'starts_on', 'due_on',
        'position', 'created_by', 'field_values',
    ];

    /** @var array<string, class-string> */
    protected $dispatchesEvents = [
        'saved' => TaskChanged::class,
        'deleted' => TaskChanged::class,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'parent_id' => 'integer',
            'milestone_id' => 'integer',
            'sprint_id' => 'integer',
            'status_id' => 'integer',
            'number' => 'integer',
            'type' => TaskType::class,
            'priority' => TaskPriority::class,
            'story_points' => 'integer',
            'estimate_minutes' => 'integer',
            'starts_on' => 'date',
            'due_on' => 'date',
            'completed_at' => 'datetime',
            'position' => 'integer',
            'field_values' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // completed_at follows the status: set when a task enters a "done"
        // status, cleared when it leaves one.
        static::saving(function (Task $task) {
            if (! $task->isDirty('status_id') && $task->exists) {
                return;
            }

            $done = TaskStatus::withoutGlobalScopes()->whereKey($task->status_id)->toBase()->value('category') === StatusCategory::Done->value;

            if ($done && ! $task->completed_at) {
                $task->completed_at = now();
            } elseif (! $done) {
                $task->completed_at = null;
            }
        });
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Milestone, $this>
     */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /**
     * @return BelongsTo<Sprint, $this>
     */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    /**
     * @return BelongsTo<TaskStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(TaskStatus::class, 'status_id');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function subtasks(): HasMany
    {
        return $this->hasMany(Task::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    /**
     * How it comes back, on the latest task of a series.
     *
     * @return HasOne<TaskRepeat, $this>
     */
    public function repeat(): HasOne
    {
        return $this->hasOne(TaskRepeat::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * @return BelongsToMany<Label, $this>
     */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class);
    }

    /**
     * The tasks this one waits for ("blocked by").
     *
     * @return BelongsToMany<Task, $this>
     */
    public function blockers(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'task_id', 'depends_on_id')->withTimestamps();
    }

    /**
     * The tasks waiting for this one.
     *
     * @return BelongsToMany<Task, $this>
     */
    public function blocking(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_dependencies', 'depends_on_id', 'task_id')->withTimestamps();
    }

    public function getRefAttribute(): string
    {
        return $this->project->key.'-'.$this->number;
    }

    public function isDone(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * Blocked while any task it waits for isn't done.
     */
    public function isBlocked(): bool
    {
        // withListData() asks the database instead of loading each blocker.
        if (array_key_exists('has_open_blockers', $this->attributes)) {
            return (bool) $this->attributes['has_open_blockers'];
        }

        if ($this->relationLoaded('blockers')) {
            return $this->blockers->contains(fn (Task $t) => $t->completed_at === null);
        }

        return $this->blockers()->whereNull('tasks.completed_at')->exists();
    }

    /**
     * Everything a task row or card shows.
     *
     * @param  Builder<Task>  $query
     */
    public function scopeWithListData(Builder $query): void
    {
        $query->with(['project', 'status', 'assignees', 'labels', 'repeat'])
            ->withExists(['blockers as has_open_blockers' => fn ($q) => $q->whereNull('completed_at')])
            ->withCount([
                'subtasks',
                'subtasks as subtasks_done_count' => fn ($q) => $q->whereNotNull('completed_at'),
            ]);
    }

    /**
     * @param  Builder<Task>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('completed_at');
    }

    /**
     * @param  Builder<Task>  $query
     */
    public function scopeTopLevel(Builder $query): void
    {
        $query->whereNull('parent_id');
    }

    /**
     * @param  Builder<Task>  $query
     */
    public function scopeAssignedTo(Builder $query, User $user): void
    {
        $query->whereHas('assignees', fn ($q) => $q->where('users.id', $user->id));
    }

    /**
     * Finds a task by its reference, such as "VTX-123".
     *
     * @param  Builder<Task>  $query
     */
    public function scopeWhereRef(Builder $query, string $ref): void
    {
        if (! preg_match('/^([A-Za-z][A-Za-z0-9]{0,9})-(\d{1,9})$/', $ref, $m)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('number', (int) $m[2])
            ->whereHas('project', fn ($q) => $q->where('key', strtoupper($m[1])));
    }
}
