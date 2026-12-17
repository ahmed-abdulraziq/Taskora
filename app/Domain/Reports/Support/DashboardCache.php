<?php

namespace App\Domain\Reports\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * The dashboard's numbers, cached per company. Any change to a task, a
 * project or a time entry bumps the company's version, which makes every
 * cached number of that company stale at once.
 */
class DashboardCache
{
    public const TTL_SECONDS = 600;

    public function version(int $companyId): int
    {
        return (int) Cache::get($this->versionKey($companyId), 1);
    }

    public function flush(?int $companyId): void
    {
        if (! $companyId) {
            return;
        }

        $key = $this->versionKey($companyId);

        if (! Cache::add($key, 2, now()->addDays(30))) {
            Cache::increment($key);
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(int $companyId, string $key, Closure $callback): mixed
    {
        return Cache::remember(
            "dashboard:{$companyId}:v{$this->version($companyId)}:{$key}",
            self::TTL_SECONDS,
            $callback,
        );
    }

    private function versionKey(int $companyId): string
    {
        return "dashboard-version:{$companyId}";
    }
}
