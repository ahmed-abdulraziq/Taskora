<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\CostRate;
use App\Domain\Projects\Models\Project;

/**
 * The rates pages' lists, and who and what a rate can be set for.
 */
class RateList
{
    /**
     * @return list<array{id: int, target: string, target_id: int|null, name: string|null, hourly_rate: string}>
     */
    public function bill(): array
    {
        $order = ['default' => 0, 'project' => 1, 'client' => 2, 'person' => 3];
        $rates = array_values(BillRate::query()->with(['project:id,company_id,name', 'client:id,company_id,name', 'user:id,name'])->get()
            ->map(function (BillRate $rate) {
                [$target, $id, $name] = match (true) {
                    $rate->project_id !== null => ['project', $rate->project_id, $rate->project?->name],
                    $rate->client_id !== null => ['client', $rate->client_id, $rate->client?->name],
                    $rate->user_id !== null => ['person', $rate->user_id, $rate->user?->name],
                    default => ['default', null, null],
                };

                return ['id' => $rate->id, 'target' => $target, 'target_id' => $id, 'name' => $name, 'hourly_rate' => $rate->hourly_rate];
            })->all());
        usort($rates, fn (array $a, array $b) => [$order[$a['target']], $a['name']] <=> [$order[$b['target']], $b['name']]);

        return $rates;
    }

    /**
     * @return list<array{id: int, user_id: int, name: string, hourly_cost: string, effective_from: string}>
     */
    public function cost(): array
    {
        return array_values(CostRate::query()->with('user:id,name')->orderByDesc('effective_from')->get()
            ->map(fn (CostRate $rate) => [
                'id' => $rate->id,
                'user_id' => $rate->user_id,
                'name' => $rate->user->name,
                'hourly_cost' => $rate->hourly_cost,
                'effective_from' => $rate->effective_from->toDateString(),
            ])->sortBy('name')->values()->all());
    }

    /**
     * @return array{projects: list<array{id: int, name: string}>, clients: list<array{id: int, name: string}>, people: list<array{id: int, name: string}>}
     */
    public function options(Company $company): array
    {
        $row = fn ($model) => ['id' => (int) $model->id, 'name' => (string) $model->name];

        return [
            'projects' => array_values(Project::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'company_id', 'name'])->map($row)->all()),
            'clients' => array_values(Client::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'company_id', 'name'])->map($row)->all()),
            'people' => array_values(Membership::query()
                ->where('company_id', $company->id)
                ->where('status', MemberStatus::Active->value)
                ->where('role', '!=', CompanyRole::Guest->value)
                ->with('user:id,name')->get()
                ->map(fn (Membership $m) => $row($m->user))->sortBy('name')->all()),
        ];
    }
}
