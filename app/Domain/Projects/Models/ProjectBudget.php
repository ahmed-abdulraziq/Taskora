<?php

namespace App\Domain\Projects\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Projects\Enums\BudgetKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much a project may take, in hours or in money. People are told at
 * each of the MARKS, once.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property BudgetKind $kind
 * @property numeric-string $total
 * @property int $alerted
 * @property int|null $set_by
 * @property-read Project $project
 */
class ProjectBudget extends Model
{
    use BelongsToCompany;

    /** Percent spent. */
    public const MARKS = [80, 100];

    protected $fillable = ['company_id', 'project_id', 'kind', 'total', 'alerted', 'set_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'kind' => BudgetKind::class,
            'total' => 'decimal:2',
            'alerted' => 'integer',
            'set_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
