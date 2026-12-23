<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\CostRate;

/**
 * Every rate of the current company, read once. An hour is billed at the
 * project's rate, else the client's, else the person's, else the default.
 */
class RateBook
{
    /** @var array{project: array<int, numeric-string>, client: array<int, numeric-string>, user: array<int, numeric-string>, default: numeric-string|null} */
    private array $bill = ['project' => [], 'client' => [], 'user' => [], 'default' => null];

    /** @var array<int, list<array{from: string, cost: numeric-string}>> newest first */
    private array $cost = [];

    public function __construct()
    {
        foreach (BillRate::query()->get() as $rate) {
            match (true) {
                $rate->project_id !== null => $this->bill['project'][$rate->project_id] = $rate->hourly_rate,
                $rate->client_id !== null => $this->bill['client'][$rate->client_id] = $rate->hourly_rate,
                $rate->user_id !== null => $this->bill['user'][$rate->user_id] = $rate->hourly_rate,
                default => $this->bill['default'] = $rate->hourly_rate,
            };
        }

        foreach (CostRate::query()->orderByDesc('effective_from')->get() as $rate) {
            $this->cost[$rate->user_id][] = ['from' => $rate->effective_from->toDateString(), 'cost' => $rate->hourly_cost];
        }
    }

    /**
     * @return numeric-string|null
     */
    public function billRate(int $projectId, ?int $clientId, int $userId): ?string
    {
        return $this->bill['project'][$projectId]
            ?? ($clientId !== null ? ($this->bill['client'][$clientId] ?? null) : null)
            ?? $this->bill['user'][$userId]
            ?? $this->bill['default'];
    }

    /**
     * What an hour of the person's cost on that day: null when no cost was
     * set by then.
     *
     * @return numeric-string|null
     */
    public function costRate(int $userId, string $day): ?string
    {
        foreach ($this->cost[$userId] ?? [] as $rate) {
            if ($rate['from'] <= $day) {
                return $rate['cost'];
            }
        }

        return null;
    }
}
