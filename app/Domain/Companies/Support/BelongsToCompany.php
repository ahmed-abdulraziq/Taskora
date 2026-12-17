<?php

namespace App\Domain\Companies\Support;

use App\Domain\Companies\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * For every model that belongs to one company (departments, invitations,
 * and later projects, tasks, files...).
 *
 * - Queries only ever see rows of the current company.
 * - New rows get the current company's id.
 * - A row can never be saved into a company other than the current one.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model) {
            $current = app(CurrentCompany::class);

            if (! $model->getAttribute('company_id') && $current->check()) {
                $model->setAttribute('company_id', $current->id());
            }
        });

        static::saving(function (Model $model) {
            $current = app(CurrentCompany::class);

            if ($current->check() && (int) $model->getAttribute('company_id') !== $current->id()) {
                throw new LogicException('Refusing to save '.$model::class.' into another company.');
            }
        });
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
