<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stay at work: when someone came in and when they left. A day can
 * have a few.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property CarbonImmutable $day
 * @property CarbonImmutable $in_at
 * @property CarbonImmutable|null $out_at
 * @property int|null $open_user_id
 * @property string|null $note
 * @property int|null $edited_by
 * @property string|null $came_from office or home, null when it wasn't checked
 * @property int|null $work_place_id
 * @property int|null $device_id
 * @property bool $left_elsewhere clocked out without being seen at the company
 * @property-read User|null $user
 * @property-read User|null $editor
 * @property-read WorkPlace|null $place
 * @property-read AttendanceDevice|null $device
 */
class AttendanceEntry extends Model
{
    use BelongsToCompany;

    /** Still in after this long means they forgot to clock out. */
    public const FORGOTTEN_HOURS = 16;

    protected $table = 'erp_attendance';

    protected $fillable = ['company_id', 'user_id', 'day', 'in_at', 'out_at', 'open_user_id', 'note', 'edited_by', 'came_from', 'work_place_id', 'device_id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'day' => 'immutable_date:Y-m-d',
            'in_at' => 'immutable_datetime',
            'out_at' => 'immutable_datetime',
            'open_user_id' => 'integer',
            'edited_by' => 'integer',
            'work_place_id' => 'integer',
            'device_id' => 'integer',
            'left_elsewhere' => 'boolean',
        ];
    }

    /**
     * They're at work now.
     */
    public function isOpen(): bool
    {
        return $this->open_user_id !== null && $this->in_at->greaterThan(now()->subHours(self::FORGOTTEN_HOURS));
    }

    /**
     * They left without clocking out, so its hours aren't known.
     */
    public function isForgotten(): bool
    {
        return $this->out_at === null && ! $this->isOpen();
    }

    public function seconds(): int
    {
        return $this->out_at ? (int) $this->in_at->diffInSeconds($this->out_at, true) : 0;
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
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    /**
     * @return BelongsTo<WorkPlace, $this>
     */
    public function place(): BelongsTo
    {
        return $this->belongsTo(WorkPlace::class, 'work_place_id');
    }

    /**
     * @return BelongsTo<AttendanceDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'device_id');
    }
}
