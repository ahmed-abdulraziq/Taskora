<?php

namespace App\Domain\Meetings\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $company_id
 * @property int $meeting_id
 * @property string $title
 * @property int|null $duration_minutes
 * @property int $position
 */
class MeetingAgendaItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'meeting_id', 'title', 'duration_minutes', 'position'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'meeting_id' => 'integer',
            'duration_minutes' => 'integer',
            'position' => 'integer',
        ];
    }
}
