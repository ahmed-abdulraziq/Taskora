<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Clients\Models\Client;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Enums\StockReason;
use App\Domain\Erp\Models\BilledEntry;
use App\Domain\Erp\Models\DocumentLine;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Models\StockMovement;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\ProfitSum;
use App\Domain\Erp\Support\RateBook;
use App\Domain\Projects\Models\Project;
use App\Domain\TimeTracking\Models\TimeEntry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What each project and client made in a period: statements issued, before
 * tax and after discounts, less the hours worked at what they cost, the
 * approved expenses, and the products sold or used at what they cost.
 *
 * Hours count on the day they were worked and money on the day it was
 * billed, so a month can carry the cost of work billed in the next one.
 *
 * @phpstan-type Row array{project: array{id: int, key: string, name: string, color: string}|null, client: array{id: int, name: string}|null, revenue: numeric-string, seconds: int, labor: numeric-string|null, expenses: numeric-string|null, goods: numeric-string|null, cost: numeric-string, profit: numeric-string, margin: float|null, unbilled: numeric-string, uncosted_seconds: int|null}
 */
class ProfitReport
{
    public function __construct(private Erp $erp) {}

    /**
     * @param  list<int>|null  $projectIds  only these projects; null for all
     * @param  bool  $detailed  split the cost into hours, expenses and products, which only erp.finance sees
     * @return array{rows: list<Row>, clients: list<array{client: array{id: int, name: string}|null, revenue: numeric-string, cost: numeric-string, profit: numeric-string, margin: float|null, unbilled: numeric-string}>, totals: array{revenue: numeric-string, cost: numeric-string, labor: numeric-string|null, expenses: numeric-string|null, goods: numeric-string|null, profit: numeric-string, margin: float|null, unbilled: numeric-string, seconds: int, uncosted_seconds: int|null}}
     */
    public function run(string $from, string $to, ?array $projectIds = null, bool $detailed = true): array
    {
        /** @var array<string, ProfitSum> $sums */
        $sums = [];
        $projects = Project::query()
            ->when($projectIds !== null, fn ($q) => $q->whereKey($projectIds))
            ->get(['id', 'company_id', 'client_id', 'key', 'name', 'color'])->keyBy('id');
        $at = function (?int $projectId, ?int $clientId) use (&$sums, $projects): ProfitSum {
            $project = $projectId !== null ? $projects->get($projectId) : null;
            $clientId = $project->client_id ?? $clientId;

            return $sums[$projectId !== null ? 'p'.$projectId : 'c'.($clientId ?? 0)] ??= new ProfitSum($projectId, $clientId);
        };

        DocumentLine::query()
            ->whereHas('document', fn ($q) => $q
                ->where('type', DocumentType::Statement->value)
                ->where('status', DocumentStatus::Issued->value)
                ->whereDate('issued_on', '>=', $from)
                ->whereDate('issued_on', '<=', $to))
            ->with('document:id,company_id,client_id,project_id,discount_percent')
            ->each(function (DocumentLine $line) use ($at, $projectIds, $projects) {
                $projectId = $line->project_id ?? $line->document->project_id;

                if ($projectIds !== null && ($projectId === null || ! $projects->has($projectId))) {
                    return;
                }

                $sum = $at($projectId, $line->document->client_id);
                $sum->revenue = $sum->revenue
                    ->plus(Money::minus($line->net, Money::percent($line->net, $line->document->discount_percent)));
            });

        $rates = new RateBook;
        $worked = fn () => TimeEntry::query()->finished()
            ->when($projectIds !== null, fn ($q) => $q->whereIn('project_id', $projectIds))
            ->whereDate('spent_on', '>=', $from)
            ->whereDate('spent_on', '<=', $to);

        foreach ($worked()->selectRaw('project_id, user_id, spent_on, SUM(duration_seconds) as seconds')->groupBy('project_id', 'user_id', 'spent_on')->toBase()->get() as $row) {
            $sum = $at((int) $row->project_id, null);
            $seconds = (int) $row->seconds;
            $cost = $rates->costRate((int) $row->user_id, substr((string) $row->spent_on, 0, 10));
            $sum->seconds += $seconds;

            if ($cost === null) {
                $sum->uncosted += $seconds;
            } else {
                $sum->labor = $sum->labor->plus($this->value($seconds, $cost));
            }
        }

        $unbilled = $worked()->where('billable', true)->whereNotIn('id', BilledEntry::query()->select('time_entry_id'))
            ->selectRaw('project_id, user_id, SUM(duration_seconds) as seconds')->groupBy('project_id', 'user_id')->toBase()->get();

        foreach ($unbilled as $row) {
            $projectId = (int) $row->project_id;
            $rate = $rates->billRate($projectId, $projects->get($projectId)?->client_id, (int) $row->user_id);

            if ($rate !== null) {
                $sum = $at($projectId, null);
                $sum->unbilled = $sum->unbilled->plus($this->value((int) $row->seconds, $rate));
            }
        }

        Expense::query()
            ->whereIn('status', ExpenseStatus::counted())
            ->when($projectIds !== null, fn ($q) => $q->whereIn('project_id', $projectIds))
            ->whereDate('spent_on', '>=', $from)
            ->whereDate('spent_on', '<=', $to)
            ->each(function (Expense $expense) use ($at) {
                $sum = $at($expense->project_id, null);
                $sum->expenses = $sum->expenses->plus($this->erp->expenseNet($expense));
            });

        // What left stock is below zero; what a voided statement put back
        // takes its cost off again.
        StockMovement::query()
            ->whereIn('reason', StockReason::costs())
            ->when($projectIds !== null, fn ($q) => $q->whereIn('project_id', $projectIds))
            ->whereDate('day', '>=', $from)
            ->whereDate('day', '<=', $to)
            ->with('document:id,company_id,client_id')
            ->each(function (StockMovement $movement) use ($at) {
                $sum = $at($movement->project_id, $movement->document?->client_id);
                $sum->goods = $sum->goods->minus($movement->value);
            });

        $clients = Client::query()->whereKey(array_unique(array_filter(array_map(fn (ProfitSum $sum) => $sum->clientId, $sums))))->pluck('name', 'id');
        $rows = array_values(array_map(function (ProfitSum $sum) use ($projects, $clients, $detailed) {
            $project = $sum->projectId !== null ? $projects->get($sum->projectId) : null;
            $labor = Money::round($sum->labor);
            $expenses = Money::round($sum->expenses);
            $goods = Money::round($sum->goods);

            return [
                'project' => $project ? $project->only(['id', 'key', 'name', 'color']) : null,
                'client' => $sum->clientId !== null && $clients->has($sum->clientId) ? ['id' => $sum->clientId, 'name' => (string) $clients[$sum->clientId]] : null,
                'seconds' => $sum->seconds,
                'labor' => $detailed ? $labor : null,
                'expenses' => $detailed ? $expenses : null,
                'goods' => $detailed ? $goods : null,
                'unbilled' => Money::round($sum->unbilled),
                'uncosted_seconds' => $detailed ? $sum->uncosted : null,
                ...$this->result(Money::round($sum->revenue), Money::sum([$labor, $expenses, $goods])),
            ];
        }, $sums));
        usort($rows, fn (array $a, array $b) => Money::compare($b['profit'], $a['profit']));

        return [
            'rows' => $rows,
            'clients' => $this->byClient($rows),
            'totals' => [
                'seconds' => array_sum(array_column($rows, 'seconds')),
                'labor' => $detailed ? Money::sum(array_column($rows, 'labor')) : null,
                'expenses' => $detailed ? Money::sum(array_column($rows, 'expenses')) : null,
                'goods' => $detailed ? Money::sum(array_column($rows, 'goods')) : null,
                'unbilled' => Money::sum(array_column($rows, 'unbilled')),
                'uncosted_seconds' => $detailed ? array_sum(array_column($rows, 'uncosted_seconds')) : null,
                ...$this->result(Money::sum(array_column($rows, 'revenue')), Money::sum(array_column($rows, 'cost'))),
            ],
        ];
    }

    /**
     * @param  list<Row>  $rows
     * @return list<array{client: array{id: int, name: string}|null, revenue: numeric-string, cost: numeric-string, profit: numeric-string, margin: float|null, unbilled: numeric-string}>
     */
    private function byClient(array $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $groups[$row['client']['id'] ?? 0][] = $row;
        }

        $clients = array_values(array_map(fn (array $group) => [
            'client' => $group[0]['client'],
            'unbilled' => Money::sum(array_column($group, 'unbilled')),
            ...$this->result(Money::sum(array_column($group, 'revenue')), Money::sum(array_column($group, 'cost'))),
        ], $groups));
        usort($clients, fn (array $a, array $b) => Money::compare($b['profit'], $a['profit']));

        return $clients;
    }

    /**
     * @param  numeric-string  $revenue
     * @param  numeric-string  $cost
     * @return array{revenue: numeric-string, cost: numeric-string, profit: numeric-string, margin: float|null}
     */
    private function result(string $revenue, string $cost): array
    {
        $profit = Money::minus($revenue, $cost);

        return [
            'revenue' => $revenue,
            'cost' => $cost,
            'profit' => $profit,
            // A share of nothing says nothing.
            'margin' => Money::compare($revenue, 0) > 0 ? round((float) $profit / (float) $revenue * 100, 1) : null,
        ];
    }

    private function value(int $seconds, string $hourly): BigDecimal
    {
        return BigDecimal::of($seconds)->multipliedBy(BigDecimal::of($hourly))->dividedBy(3600, 6, RoundingMode::HalfUp);
    }
}
