<?php

namespace App\Domain\Erp\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\LeadSource;
use App\Domain\Erp\Enums\LeadStage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone who may become a client: who follows them up, what's next, and
 * how far they have come.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $contact_name
 * @property string|null $email
 * @property string|null $phone
 * @property LeadSource|null $source
 * @property LeadStage $stage
 * @property numeric-string|null $value
 * @property int|null $owner_id
 * @property string|null $next_step
 * @property CarbonImmutable|null $next_on
 * @property CarbonImmutable|null $reminded_at
 * @property string|null $note
 * @property string|null $lost_reason
 * @property CarbonImmutable|null $closed_at
 * @property int|null $client_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $owner
 * @property-read Client|null $client
 */
class Lead extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_leads';

    protected $fillable = [
        'company_id', 'name', 'contact_name', 'email', 'phone', 'source', 'stage', 'value', 'owner_id', 'next_step', 'next_on', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'source' => LeadSource::class,
            'stage' => LeadStage::class,
            'value' => 'decimal:2',
            'owner_id' => 'integer',
            'next_on' => 'immutable_date',
            'reminded_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'client_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return HasMany<LeadNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(LeadNote::class);
    }

    /**
     * @return HasMany<ErpDocument, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(ErpDocument::class);
    }
}
