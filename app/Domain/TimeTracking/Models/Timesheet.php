<?php

namespace App\Domain\TimeTracking\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\TimeTracking\Enums\TimesheetStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person's week, for approval. A row exists only once the week is
 * submitted, reviewed or reminded about; without one the week is a draft.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property CarbonImmutable $week_start
 * @property TimesheetStatus $status
 * @property int $total_seconds
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_note
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read User|null $reviewer
 */
class Timesheet extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'user_id', 'week_start', 'status', 'total_seconds', 'submitted_at',
        'reviewed_by', 'reviewed_at', 'review_note', 'reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'reviewed_by' => 'integer',
            'week_start' => 'date',
            'status' => TimesheetStatus::class,
            'total_seconds' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'reminded_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * The person's row for a week, or a new (unsaved) draft.
     */
    public static function forWeek(int $userId, string $weekStart): self
    {
        return self::query()->where('user_id', $userId)->whereDate('week_start', $weekStart)->first()
            ?? new self(['user_id' => $userId, 'week_start' => $weekStart, 'status' => TimesheetStatus::Draft]);
    }

    public function isLocked(): bool
    {
        return $this->status->isLocked();
    }
}
