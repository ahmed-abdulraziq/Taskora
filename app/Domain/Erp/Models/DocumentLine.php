<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\LineKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property int $document_id
 * @property int $position
 * @property LineKind $kind
 * @property int|null $item_id
 * @property int|null $project_id
 * @property string $description
 * @property string|null $unit
 * @property numeric-string $quantity
 * @property numeric-string $unit_price
 * @property numeric-string $tax_rate
 * @property numeric-string $net before the document's discount and tax
 * @property-read ErpDocument $document
 */
class DocumentLine extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_document_lines';

    protected $fillable = [
        'company_id', 'document_id', 'position', 'kind', 'item_id', 'project_id', 'description', 'unit',
        'quantity', 'unit_price', 'tax_rate', 'net',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'document_id' => 'integer',
            'position' => 'integer',
            'kind' => LineKind::class,
            'item_id' => 'integer',
            'project_id' => 'integer',
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'net' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<ErpDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ErpDocument::class, 'document_id');
    }

    /**
     * @return HasMany<BilledEntry, $this>
     */
    public function billedEntries(): HasMany
    {
        return $this->hasMany(BilledEntry::class, 'line_id');
    }
}
