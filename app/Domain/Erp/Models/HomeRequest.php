<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Days someone works from home: a few days, the same days every week, or
 * always. Asked for, then approved or not, like leave.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on null until further notice
 * @property list<int>|null $weekdays ISO days, null for every day
 * @property string|null $reason
 * @property LeaveStatus $status
 * @property int|null $created_by
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_note
 * @property-read User|null $user
 * @property-read User|null $reviewer
 */
class HomeRequest extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_home_requests';

    protected $fillable = ['company_id', 'user_id', 'starts_on', 'ends_on', 'weekdays', 'reason', 'status', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'starts_on' => 'immutable_date:Y-m-d',
            'ends_on' => 'immutable_date:Y-m-d',
            'weekdays' => 'array',
            'status' => LeaveStatus::class,
            'created_by' => 'integer',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    public function covers(CarbonImmutable $date): bool
    {
        $day = $date->toDateString();

        return $this->starts_on->toDateString() <= $day
            && ($this->ends_on === null || $this->ends_on->toDateString() >= $day)
            && ($this->weekdays === null || in_array($date->dayOfWeekIso, $this->weekdays, true));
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
}
