<?php

namespace App\Domain\Market\Models;

use App\Domain\Market\Enums\ReportReason;
use App\Domain\Market\Enums\ReportSubject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something on the marketplace someone told the platform about. For its
 * admins, not for any company.
 *
 * @property int $id
 * @property int|null $reporter_id
 * @property ReportSubject $subject_type
 * @property int $subject_id
 * @property ReportReason $reason
 * @property string|null $body
 * @property CarbonImmutable|null $handled_at
 * @property int|null $handled_by
 * @property string|null $note
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $reporter
 */
class MarketReport extends Model
{
    protected $fillable = ['reporter_id', 'subject_type', 'subject_id', 'reason', 'body', 'handled_at', 'handled_by', 'note'];

    protected function casts(): array
    {
        return [
            'reporter_id' => 'integer',
            'subject_type' => ReportSubject::class,
            'subject_id' => 'integer',
            'reason' => ReportReason::class,
            'handled_at' => 'immutable_datetime',
            'handled_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
