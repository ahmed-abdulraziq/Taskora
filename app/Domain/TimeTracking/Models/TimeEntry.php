<?php

namespace App\Domain\TimeTracking\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Enums\TimeEntrySource;
use App\Domain\TimeTracking\Events\TimeEntryChanged;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Time one person spent on one task. A running timer is an entry with
 * started_at and no ended_at, so it keeps running when the browser
 * closes and can be stopped from the web or the phone.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property int $project_id
 * @property int $task_id
 * @property int|null $meeting_id
 * @property CarbonImmutable $spent_on
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $ended_at
 * @property int $duration_seconds
 * @property int|null $running_user_id
 * @property TimeEntrySource $source
 * @property string|null $note
 * @property bool $billable
 * @property CarbonImmutable|null $long_running_notified_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read Project $project
 * @property-read Task $task
 */
class TimeEntry extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'user_id', 'project_id', 'task_id', 'meeting_id', 'spent_on', 'started_at', 'ended_at',
        'duration_seconds', 'running_user_id', 'source', 'note', 'billable',
    ];

    /** @var array<string, class-string> */
    protected $dispatchesEvents = [
        'saved' => TimeEntryChanged::class,
        'deleted' => TimeEntryChanged::class,
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'project_id' => 'integer',
            'task_id' => 'integer',
            'meeting_id' => 'integer',
            'running_user_id' => 'integer',
            'spent_on' => 'date',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'duration_seconds' => 'integer',
            'source' => TimeEntrySource::class,
            'billable' => 'boolean',
            'long_running_notified_at' => 'datetime',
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

    public function isRunning(): bool
    {
        return $this->started_at !== null && $this->ended_at === null;
    }

    /**
     * Seconds so far: the stored duration, or for a running timer the time
     * since it started, by the server's clock.
     */
    public function elapsedSeconds(): int
    {
        if ($this->isRunning()) {
            return max(0, (int) $this->started_at?->diffInSeconds(now(), true));
        }

        return $this->duration_seconds;
    }

    /**
     * @param  Builder<TimeEntry>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $query->whereNotNull('running_user_id');
    }

    /**
     * @param  Builder<TimeEntry>  $query
     */
    public function scopeFinished(Builder $query): void
    {
        $query->whereNull('running_user_id');
    }
}
