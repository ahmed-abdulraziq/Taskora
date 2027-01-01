<?php

namespace App\Domain\Erp\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quote or a statement of dues ("كشف مستحقات"). Free to change while a
 * draft; once issued it has a number and is never edited or deleted.
 *
 * @property int $id
 * @property int $company_id
 * @property DocumentType $type
 * @property DocumentStatus $status
 * @property int|null $sequence
 * @property string|null $number
 * @property int|null $client_id
 * @property int|null $project_id
 * @property int|null $source_id
 * @property int|null $lead_id the possible client a quote is for
 * @property int|null $repeat_id the repeating statement it belongs to
 * @property string|null $title
 * @property string $language
 * @property string $currency
 * @property CarbonImmutable|null $issued_on
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $period_from
 * @property CarbonImmutable|null $period_to
 * @property numeric-string $discount_percent
 * @property numeric-string $subtotal
 * @property numeric-string $discount_total
 * @property numeric-string $net_total
 * @property numeric-string $tax_total
 * @property numeric-string $total
 * @property numeric-string $paid_total
 * @property list<array{rate: string, taxable: string, tax: string}>|null $tax_breakdown
 * @property array<string, mixed>|null $seller
 * @property array<string, mixed>|null $buyer
 * @property string|null $notes
 * @property string|null $terms
 * @property string|null $token_hash
 * @property string|null $token
 * @property CarbonImmutable|null $issued_at
 * @property int|null $issued_by
 * @property CarbonImmutable|null $viewed_at
 * @property int $reminders emails sent about it being late
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $responded_at
 * @property string|null $response_name
 * @property string|null $response_note
 * @property string|null $response_ip
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Client|null $client
 * @property-read Project|null $project
 * @property-read ErpDocument|null $source
 * @property-read User|null $creator
 * @property-read StatementRepeat|null $repeat
 */
class ErpDocument extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_documents';

    protected $fillable = [
        'company_id', 'type', 'status', 'client_id', 'project_id', 'source_id', 'lead_id', 'title', 'language', 'currency',
        'issued_on', 'due_on', 'period_from', 'period_to', 'discount_percent', 'notes', 'terms', 'created_by',
    ];

    protected $attributes = ['reminders' => 0];

    protected $hidden = ['token', 'token_hash', 'response_ip'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'type' => DocumentType::class,
            'status' => DocumentStatus::class,
            'sequence' => 'integer',
            'client_id' => 'integer',
            'project_id' => 'integer',
            'source_id' => 'integer',
            'repeat_id' => 'integer',
            'issued_on' => 'immutable_date:Y-m-d',
            'due_on' => 'immutable_date:Y-m-d',
            'period_from' => 'immutable_date:Y-m-d',
            'period_to' => 'immutable_date:Y-m-d',
            'discount_percent' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'net_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'tax_breakdown' => 'array',
            'seller' => 'array',
            'buyer' => 'array',
            'token' => 'encrypted',
            'issued_at' => 'immutable_datetime',
            'issued_by' => 'integer',
            'viewed_at' => 'immutable_datetime',
            'reminders' => 'integer',
            'reminded_at' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'created_by' => 'integer',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::Draft;
    }

    public function isQuote(): bool
    {
        return $this->type === DocumentType::Quote;
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<ErpDocument, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<StatementRepeat, $this>
     */
    public function repeat(): BelongsTo
    {
        return $this->belongsTo(StatementRepeat::class, 'repeat_id');
    }

    /**
     * @return HasMany<DocumentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(DocumentLine::class, 'document_id')->orderBy('position');
    }

    /**
     * @return HasMany<ErpPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(ErpPayment::class, 'document_id')->orderBy('paid_on')->orderBy('id');
    }

    /**
     * @return HasMany<BilledEntry, $this>
     */
    public function billedEntries(): HasMany
    {
        return $this->hasMany(BilledEntry::class, 'document_id');
    }
}
