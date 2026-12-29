<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\StockReason;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quantity of a product that came in or left. Never changed or deleted:
 * a mistake is put right with another one.
 *
 * @property int $id
 * @property int $company_id
 * @property int $item_id
 * @property StockReason $reason
 * @property CarbonImmutable $day
 * @property numeric-string $quantity below zero for what left
 * @property numeric-string $value what that quantity was worth
 * @property numeric-string $on_hand after it
 * @property int|null $document_id
 * @property int|null $purchase_id
 * @property int|null $project_id
 * @property string|null $note
 * @property int|null $created_by
 * @property-read CatalogItem $item
 * @property-read ErpDocument|null $document
 * @property-read Purchase|null $purchase
 * @property-read Project|null $project
 * @property-read User|null $creator
 */
class StockMovement extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_stock_movements';

    protected $fillable = ['company_id', 'item_id', 'reason', 'day', 'quantity', 'value', 'on_hand', 'document_id', 'purchase_id', 'project_id', 'note', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'item_id' => 'integer',
            'reason' => StockReason::class,
            'day' => 'immutable_date:Y-m-d',
            'quantity' => 'decimal:4',
            'value' => 'decimal:2',
            'on_hand' => 'decimal:4',
            'document_id' => 'integer',
            'purchase_id' => 'integer',
            'project_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CatalogItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'item_id');
    }

    /**
     * @return BelongsTo<ErpDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(ErpDocument::class, 'document_id');
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
