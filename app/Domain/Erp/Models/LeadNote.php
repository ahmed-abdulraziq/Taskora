<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\LeadStage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a lead's history: a stage it moved to, or what someone
 * wrote about a call or a meeting.
 *
 * @property int $id
 * @property int $company_id
 * @property int $lead_id
 * @property int|null $user_id null when a client's answer did it
 * @property LeadStage|null $stage
 * @property string|null $body
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class LeadNote extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_lead_notes';

    protected $fillable = ['company_id', 'lead_id', 'user_id', 'stage', 'body'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'lead_id' => 'integer',
            'user_id' => 'integer',
            'stage' => LeadStage::class,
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
