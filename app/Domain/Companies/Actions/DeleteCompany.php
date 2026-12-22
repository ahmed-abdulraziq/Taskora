<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Jobs\PurgeCompany;
use App\Domain\Companies\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deletes a company for good (H16). It's gone for everyone at once; a
 * queued job then removes its files from disk and every row it owns.
 */
class DeleteCompany
{
    public function handle(Company $company, User $by): void
    {
        DB::transaction(function () use ($company) {
            User::query()->where('current_company_id', $company->id)->update(['current_company_id' => null]);
            $company->delete();
        });

        Log::notice('Company deleted.', ['company_id' => $company->id, 'by' => $by->id]);

        PurgeCompany::dispatch($company->id)->afterCommit();
    }
}
