<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One day a waiting or approved leave takes, in half days (see LeaveDays).
 *
 * @property int $id
 * @property int $company_id
 * @property int $request_id
 * @property int $user_id
 * @property CarbonImmutable $day
 * @property int $halves
 */
class LeaveDay extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'erp_leave_days';

    protected $fillable = ['company_id', 'request_id', 'user_id', 'day', 'halves'];

    protected function casts(): array
    {
        return ['day' => 'immutable_date', 'halves' => 'integer'];
    }
}
