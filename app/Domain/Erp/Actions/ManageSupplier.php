<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\Supplier;
use Illuminate\Validation\ValidationException;

class ManageSupplier
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): Supplier
    {
        return Supplier::query()->create([...$data, 'company_id' => $company->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data): Supplier
    {
        $supplier->fill($data)->save();

        return $supplier;
    }

    public function archive(Supplier $supplier, bool $archived = true): Supplier
    {
        $supplier->forceFill(['archived_at' => $archived ? ($supplier->archived_at ?? now()) : null])->save();

        return $supplier;
    }

    /**
     * Only one nothing was ever bought from; the rest are archived.
     */
    public function delete(Supplier $supplier): void
    {
        if ($supplier->purchases()->exists()) {
            throw ValidationException::withMessages(['supplier' => __('erp.errors.supplier_has_purchases')]);
        }

        $supplier->delete();
    }
}
