<?php

namespace App\Domain\Meetings\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stretch of someone's time in an online meeting, from the service's
 * attendance report (T-503): when they joined and left. Matched to a
 * member by email; anyone else is kept with their name and email.
 *
 * @property int $id
 * @property int $company_id
 * @property int $meeting_id
 * @property int|null $user_id
 * @property string|null $email
 * @property string $name
 * @property string|null $role
 * @property CarbonImmutable $joined_at
 * @property CarbonImmutable $left_at
 * @property int $duration_seconds
 * @property-read User|null $user
 */
class MeetingAttendanceRecord extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'meeting_id', 'user_id', 'email', 'name', 'role', 'joined_at', 'left_at', 'duration_seconds',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'meeting_id' => 'integer',
            'user_id' => 'integer',
            'joined_at' => 'immutable_datetime',
            'left_at' => 'immutable_datetime',
            'duration_seconds' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
