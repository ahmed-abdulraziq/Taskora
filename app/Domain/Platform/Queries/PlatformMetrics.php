<?php

namespace App\Domain\Platform\Queries;

use App\Domain\Companies\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The few numbers the platform admin panel opens with (T-605).
 */
class PlatformMetrics
{
    /**
     * @return array<string, int>
     */
    public function summary(): array
    {
        $people = fn () => $this->people();

        return [
            'people' => $people()->count(),
            'people_new_7' => $people()->where('created_at', '>=', now()->subDays(7))->count(),
            'people_new_30' => $people()->where('created_at', '>=', now()->subDays(30))->count(),
            'active_7' => $people()->where('last_active_at', '>=', now()->subDays(7))->count(),
            'active_30' => $people()->where('last_active_at', '>=', now()->subDays(30))->count(),
            'people_suspended' => $people()->whereNotNull('suspended_at')->count(),
            'companies' => Company::query()->count(),
            'companies_new_30' => Company::query()->where('created_at', '>=', now()->subDays(30))->count(),
            'companies_suspended' => Company::query()->whereNotNull('suspended_at')->count(),
            'companies_deleting' => Company::onlyTrashed()->count(),
        ];
    }

    /**
     * Everyone whose account wasn't deleted.
     *
     * @return Builder<User>
     */
    private function people(): Builder
    {
        return User::query()->whereNull('anonymized_at');
    }
}
