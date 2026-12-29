<?php

namespace App\Domain\Meetings\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Meetings\Enums\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A repeating meeting (T-313): each occurrence is its own meeting row,
 * so one can be moved or cancelled alone.
 *
 * @property int $id
 * @property int $company_id
 * @property Recurrence $frequency
 * @property CarbonImmutable $until
 * @property list<string>|null $except_dates
 * @property int|null $created_by
 */
class MeetingSeries extends Model
{
    use BelongsToCompany;

    protected $table = 'meeting_series';

    protected $fillable = ['company_id', 'frequency', 'until', 'except_dates', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'created_by' => 'integer',
            'frequency' => Recurrence::class,
            'until' => 'date',
            'except_dates' => 'array',
        ];
    }

    /**
     * @return HasMany<Meeting, $this>
     */
    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class, 'series_id');
    }
}
