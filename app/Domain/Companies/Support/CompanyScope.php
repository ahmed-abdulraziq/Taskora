<?php

namespace App\Domain\Companies\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits every query on a company-owned model to the current company.
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
class CompanyScope implements Scope
{
    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $current = app(CurrentCompany::class);

        if ($current->check()) {
            $builder->where($model->qualifyColumn('company_id'), $current->id());
        }
    }
}
