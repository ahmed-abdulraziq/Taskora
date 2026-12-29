<?php

namespace App\Domain\Meetings\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Meetings\Enums\AttendanceSource;
use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person invited to a meeting: a member, or a guest by email. Holds
 * their answer, whether they attended, and the time it suggested.
 *
 * @property int $id
 * @property int $company_id
 * @property int $meeting_id
 * @property int|null $user_id
 * @property string|null $email
 * @property AttendeeResponse $response
 * @property CarbonImmutable|null $responded_at
 * @property bool|null $attended
 * @property AttendanceSource|null $attendance_source
 * @property int|null $time_entry_id
 * @property CarbonImmutable|null $time_dismissed_at
 * @property-read Meeting $meeting
 * @property-read User|null $user
 */
class MeetingAttendee extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'meeting_id', 'user_id', 'email', 'response', 'responded_at',
        'attended', 'attendance_source', 'time_entry_id', 'time_dismissed_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'meeting_id' => 'integer',
            'user_id' => 'integer',
            'time_entry_id' => 'integer',
            'response' => AttendeeResponse::class,
            'attendance_source' => AttendanceSource::class,
            'attended' => 'boolean',
            'responded_at' => 'datetime',
            'time_dismissed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Where invites and reminders go.
     */
    public function address(): string
    {
        return (string) ($this->user->email ?? $this->email);
    }

    public function displayName(): string
    {
        return (string) ($this->user->name ?? $this->email);
    }
}
