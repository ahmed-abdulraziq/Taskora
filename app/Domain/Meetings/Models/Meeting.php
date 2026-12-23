<?php

namespace App\Domain\Meetings\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Files\Models\Folder;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Enums\OnlineOrigin;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A meeting (T-310). It works without any provider: in a room, on a
 * pasted link, or on Teams once the company connects it (T-314).
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $series_id
 * @property int|null $project_id
 * @property int $organizer_id
 * @property string $title
 * @property string|null $description
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property MeetingProvider $provider
 * @property string|null $location
 * @property string|null $join_url
 * @property string|null $external_id
 * @property OnlineOrigin|null $created_via
 * @property string|null $online_error
 * @property int $attendance_checks
 * @property CarbonImmutable|null $attendance_check_at
 * @property CarbonImmutable|null $attendance_synced_at
 * @property MeetingStatus $status
 * @property string $uid
 * @property int $sequence
 * @property string|null $minutes
 * @property string|null $decisions
 * @property CarbonImmutable|null $minutes_closed_at
 * @property CarbonImmutable|null $reminded_at
 * @property int|null $folder_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $organizer
 * @property-read Project|null $project
 * @property-read MeetingSeries|null $series
 * @property-read Folder|null $folder
 * @property-read Collection<int, MeetingAttendee> $attendees
 * @property-read Collection<int, MeetingAgendaItem> $agendaItems
 * @property-read Collection<int, MeetingActionItem> $actionItems
 * @property-read Collection<int, MeetingAttendanceRecord> $attendanceRecords
 */
class Meeting extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'series_id', 'project_id', 'organizer_id', 'title', 'description', 'starts_at', 'ends_at',
        'provider', 'location', 'join_url', 'external_id', 'created_via', 'online_error', 'status', 'uid', 'sequence',
        'minutes', 'decisions', 'minutes_closed_at', 'reminded_at', 'folder_id',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'series_id' => 'integer',
            'project_id' => 'integer',
            'organizer_id' => 'integer',
            'folder_id' => 'integer',
            'sequence' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'minutes_closed_at' => 'datetime',
            'reminded_at' => 'datetime',
            'attendance_checks' => 'integer',
            'attendance_check_at' => 'datetime',
            'attendance_synced_at' => 'datetime',
            'provider' => MeetingProvider::class,
            'created_via' => OnlineOrigin::class,
            'status' => MeetingStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<MeetingSeries, $this>
     */
    public function series(): BelongsTo
    {
        return $this->belongsTo(MeetingSeries::class, 'series_id');
    }

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * @return HasMany<MeetingAttendee, $this>
     */
    public function attendees(): HasMany
    {
        return $this->hasMany(MeetingAttendee::class);
    }

    /**
     * @return HasMany<MeetingAgendaItem, $this>
     */
    public function agendaItems(): HasMany
    {
        return $this->hasMany(MeetingAgendaItem::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<MeetingActionItem, $this>
     */
    public function actionItems(): HasMany
    {
        return $this->hasMany(MeetingActionItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<MeetingAttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(MeetingAttendanceRecord::class)->orderBy('joined_at')->orderBy('id');
    }

    /**
     * Whether the meeting is on an online meeting service the company
     * connected (Teams), as opposed to a room or a pasted link.
     */
    public function isOnline(): bool
    {
        return $this->provider->isOnline();
    }

    public function isCancelled(): bool
    {
        return $this->status === MeetingStatus::Cancelled;
    }

    public function hasEnded(): bool
    {
        return $this->ends_at->isPast();
    }

    public function durationMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at);
    }

    public function attendeeFor(User $user): ?MeetingAttendee
    {
        return $this->attendees->firstWhere('user_id', $user->id);
    }

    /**
     * Meetings a user organizes or is invited to.
     *
     * @param  Builder<Meeting>  $query
     */
    public function scopeFor(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->where('organizer_id', $user->id)
            ->orWhereHas('attendees', fn ($a) => $a->where('user_id', $user->id)));
    }
}
