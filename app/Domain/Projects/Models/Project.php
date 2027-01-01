<?php

namespace App\Domain\Projects\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Team;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\GitHub\Models\ProjectRepository;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\ProjectFactory;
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
 * @property int $id
 * @property int $company_id
 * @property int|null $client_id
 * @property bool $billable
 * @property int|null $github_merge_status_id The status a task moves to when its pull request is merged (T-505)
 * @property string $name
 * @property string $key
 * @property string|null $description
 * @property string $icon
 * @property string $color
 * @property ProjectStatus $status
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $due_on
 * @property int $progress
 * @property int $task_counter
 * @property int $position
 * @property int|null $created_by
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Client|null $client
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, Team> $teams
 * @property-read Collection<int, TaskStatus> $statuses
 * @property-read Collection<int, Label> $labels
 * @property-read Collection<int, TaskField> $taskFields
 * @property-read Collection<int, Milestone> $milestones
 * @property-read Collection<int, Sprint> $sprints
 * @property-read Collection<int, Task> $tasks
 */
#[UseFactory(ProjectFactory::class)]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'company_id', 'client_id', 'name', 'key', 'description', 'icon', 'color', 'status', 'billable', 'github_merge_status_id',
        'starts_on', 'due_on', 'position', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'client_id' => 'integer',
            'billable' => 'boolean',
            'github_merge_status_id' => 'integer',
            'status' => ProjectStatus::class,
            'starts_on' => 'date',
            'due_on' => 'date',
            'progress' => 'integer',
            'task_counter' => 'integer',
            'position' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * URLs use the key: /acme/projects/VTX/board.
     */
    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * The Teams channel its news goes to (T-506).
     *
     * @return HasOne<ProjectChannel, $this>
     */
    public function channel(): HasOne
    {
        return $this->hasOne(ProjectChannel::class);
    }

    /**
     * The GitHub repositories linked to it.
     *
     * @return HasMany<ProjectRepository, $this>
     */
    public function repositories(): HasMany
    {
        return $this->hasMany(ProjectRepository::class)->orderBy('repository_key');
    }

    /**
     * Project members and their project role (lead / member / viewer).
     *
     * @return BelongsToMany<User, $this, ProjectMember, 'membership'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(ProjectMember::class)
            ->as('membership')
            ->withPivot('role', 'agreement_id')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Team, $this>
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)->withTimestamps();
    }

    /**
     * @return HasMany<TaskStatus, $this>
     */
    public function statuses(): HasMany
    {
        return $this->hasMany(TaskStatus::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Label, $this>
     */
    public function labels(): HasMany
    {
        return $this->hasMany(Label::class)->orderBy('name');
    }

    /**
     * Its own task fields. Named for the {taskField} route parameter.
     *
     * @return HasMany<TaskField, $this>
     */
    public function taskFields(): HasMany
    {
        return $this->hasMany(TaskField::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Milestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('due_on')->orderBy('id');
    }

    /**
     * Its sprints (T-501), in the order they run.
     *
     * @return HasMany<Sprint, $this>
     */
    public function sprints(): HasMany
    {
        return $this->hasMany(Sprint::class)->orderBy('starts_on')->orderBy('id');
    }

    /**
     * The sprint running now, if any.
     */
    public function activeSprint(): ?Sprint
    {
        return $this->sprints()->where('status', SprintStatus::Active->value)->first();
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

    public function roleOf(User $user): ?ProjectRole
    {
        return $this->placeOf($user)?->role;
    }

    /**
     * The user's place in the project: their role, and the agreement that
     * gave it to them, when there was one.
     */
    public function placeOf(User $user): ?ProjectMember
    {
        return ProjectMember::query()->where('project_id', $this->id)->where('user_id', $user->id)->first();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<Project>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * Projects the user belongs to.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeWithMember(Builder $query, User $user): void
    {
        $query->whereHas('members', fn ($q) => $q->where('users.id', $user->id));
    }
}
