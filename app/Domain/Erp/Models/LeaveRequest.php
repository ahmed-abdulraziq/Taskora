<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\LeavePart;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone's leave: asked for, then approved or not.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property int $leave_type_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property LeavePart $part
 * @property int $halves how many half days it takes
 * @property string|null $reason
 * @property LeaveStatus $status
 * @property int|null $created_by
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_note
 * @property-read User|null $user
 * @property-read User|null $reviewer
 * @property-read LeaveType $type
 */
class LeaveRequest extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_leave_requests';

    protected $fillable = [
        'company_id', 'user_id', 'leave_type_id', 'starts_on', 'ends_on', 'part', 'halves', 'reason', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'leave_type_id' => 'integer',
            'starts_on' => 'immutable_date:Y-m-d',
            'ends_on' => 'immutable_date:Y-m-d',
            'part' => LeavePart::class,
            'halves' => 'integer',
            'status' => LeaveStatus::class,
            'created_by' => 'integer',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'immutable_datetime',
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
     * @return BelongsTo<LeaveType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
