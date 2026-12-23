<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\TimeTracking\Models\TimeEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A time entry on a statement's line. It exists as long as the statement
 * claims the hours: cancelling it, or deleting the draft, frees them.
 *
 * @property int $id
 * @property int $company_id
 * @property int $document_id
 * @property int $line_id
 * @property int $time_entry_id
 * @property-read TimeEntry $timeEntry
 */
class BilledEntry extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'erp_billed_entries';

    protected $fillable = ['company_id', 'document_id', 'line_id', 'time_entry_id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'document_id' => 'integer',
            'line_id' => 'integer',
            'time_entry_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<TimeEntry, $this>
     */
    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class);
    }
}
