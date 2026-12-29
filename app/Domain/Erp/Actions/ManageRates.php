<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\CostRate;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What an hour is billed at, and what it costs. Setting a rate for the
 * same project, client or person again replaces it. A new rate counts for
 * hours not billed yet; issued documents keep the price they had.
 */
class ManageRates
{
    /**
     * @param  'default'|'project'|'client'|'person'  $target
     */
    public function setBillRate(Company $company, User $actor, string $target, ?int $id, string $rate): BillRate
    {
        $columns = ['project_id' => null, 'client_id' => null, 'user_id' => null];

        if ($target !== 'default') {
            $column = ['project' => 'project_id', 'client' => 'client_id', 'person' => 'user_id'][$target];
            $columns[$column] = $id;
            $exists = match ($target) {
                'project' => Project::query()->whereKey($id)->exists(),
                'client' => Client::query()->whereKey($id)->exists(),
                'person' => $this->isMember($company, (int) $id),
            };

            if (! $exists) {
                throw ValidationException::withMessages(['target_id' => __('erp.errors.unknown_target')]);
            }
        }

        return DB::transaction(function () use ($company, $columns, $rate) {
            // The unique index lets two empty targets through, so take turns.
            Company::query()->lockForUpdate()->findOrFail($company->id);

            return BillRate::query()->updateOrCreate(['company_id' => $company->id, ...$columns], ['hourly_rate' => $rate]);
        });
    }

    public function setCostRate(Company $company, User $actor, int $userId, string $cost, string $from): CostRate
    {
        if (! $this->isMember($company, $userId)) {
            throw ValidationException::withMessages(['user_id' => __('erp.errors.unknown_target')]);
        }

        $rate = CostRate::query()->where('user_id', $userId)->whereDate('effective_from', $from)->first()
            ?? new CostRate(['company_id' => $company->id, 'user_id' => $userId, 'effective_from' => $from]);
        $rate->fill(['hourly_cost' => $cost])->save();

        // Who and when, never the amount: the audit log has more readers.
        AuditLog::record($actor, 'erp.cost_rate_set', $rate, ['user_id' => $userId, 'from' => $from]);

        return $rate;
    }

    public function deleteCostRate(CostRate $rate, User $actor): void
    {
        AuditLog::record($actor, 'erp.cost_rate_removed', $rate, ['user_id' => $rate->user_id, 'from' => $rate->effective_from->toDateString()]);
        $rate->delete();
    }

    private function isMember(Company $company, int $userId): bool
    {
        return $company->memberships()->where('user_id', $userId)->exists();
    }
}
