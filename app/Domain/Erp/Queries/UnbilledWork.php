<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Models\BilledEntry;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\RateBook;
use App\Domain\TimeTracking\Enums\TimesheetStatus;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Models\Timesheet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * A client's work that is ready to be charged: billable hours in approved
 * weeks and approved billable expenses, none of them on a statement yet.
 *
 * @phpstan-type Group array{key: string, project: array{id: int, key: string, name: string}, person: array{id: int, name: string}|null, task: array{id: int, reference: string, title: string}|null, rate: numeric-string|null, seconds: int, hours: numeric-string, amount: numeric-string, entry_ids: list<int>}
 */
class UnbilledWork
{
    public const GROUPS = ['project', 'person', 'task'];

    public function __construct(private Erp $erp) {}

    /**
     * @param  array{client_id: int, project_id?: int|null, from?: string|null, to: string, group_by?: string|null}  $filters
     * @return array{groups: list<Group>, expenses: Collection<int, Expense>, waiting_seconds: int, seconds: int, amount: numeric-string, expenses_amount: numeric-string}
     */
    public function for(array $filters): array
    {
        $groupBy = $filters['group_by'] ?? 'project';
        $rates = new RateBook;
        $entries = $this->entries($filters)
            ->with(['project:id,company_id,key,name,client_id', 'user:id,name', 'task:id,company_id,project_id,number,title'])
            ->orderBy('spent_on')->orderBy('id')->get();
        $approved = $this->approvedWeeks($entries);
        $groups = [];
        $waiting = 0;

        foreach ($entries as $entry) {
            if (! $this->isApproved($entry, $approved)) {
                $waiting += $entry->duration_seconds;

                continue;
            }

            $rate = $rates->billRate($entry->project_id, $filters['client_id'], $entry->user_id);
            // One line has one price, so different rates never share a group.
            $key = implode(':', [
                $entry->project_id,
                match ($groupBy) {
                    'person' => $entry->user_id,
                    'task' => $entry->task_id,
                    default => 0,
                },
                $rate ?? 'none',
            ]);
            $groups[$key] ??= [
                'key' => $key,
                'project' => ['id' => $entry->project_id, 'key' => $entry->project->key, 'name' => $entry->project->name],
                'person' => $groupBy === 'person' ? ['id' => $entry->user_id, 'name' => $entry->user->name] : null,
                'task' => $groupBy === 'task' ? ['id' => $entry->task_id, 'reference' => $entry->project->key.'-'.$entry->task->number, 'title' => $entry->task->title] : null,
                'rate' => $rate,
                'seconds' => 0,
                'entry_ids' => [],
            ];
            $groups[$key]['seconds'] += $entry->duration_seconds;
            $groups[$key]['entry_ids'][] = $entry->id;
        }

        $groups = array_values(array_map(function (array $group) {
            $hours = Money::hours($group['seconds']);

            return [...$group, 'hours' => $hours, 'amount' => Money::times($hours, $group['rate'] ?? 0)];
        }, $groups));
        usort($groups, fn (array $a, array $b) => [$a['project']['name'], $b['seconds']] <=> [$b['project']['name'], $a['seconds']]);
        $expenses = $this->billableExpenses($filters)->with(['project:id,company_id,key,name', 'user:id,name'])->orderBy('spent_on')->get();

        return [
            'groups' => $groups,
            'expenses' => $expenses,
            'waiting_seconds' => $waiting,
            'seconds' => array_sum(array_column($groups, 'seconds')),
            'amount' => Money::sum(array_column($groups, 'amount')),
            'expenses_amount' => Money::sum($expenses->map(fn (Expense $e) => $this->erp->expenseNet($e))),
        ];
    }

    /**
     * Billable time on the client's projects that no statement claims,
     * approved or not.
     *
     * @param  array{client_id: int, project_id?: int|null, from?: string|null, to: string}  $filters
     * @return Builder<TimeEntry>
     */
    private function entries(array $filters): Builder
    {
        return TimeEntry::query()
            ->finished()
            ->where('billable', true)
            ->where('duration_seconds', '>', 0)
            ->whereHas('project', fn ($q) => $q->where('client_id', $filters['client_id'])
                ->when($filters['project_id'] ?? null, fn ($q, $id) => $q->whereKey($id)))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('spent_on', '>=', $from))
            ->whereDate('spent_on', '<=', $filters['to'])
            ->whereNotIn('id', BilledEntry::query()->select('time_entry_id'));
    }

    /**
     * @param  array{client_id: int, project_id?: int|null, from?: string|null, to: string}  $filters
     * @return Builder<Expense>
     */
    private function billableExpenses(array $filters): Builder
    {
        return Expense::query()
            ->whereIn('status', ExpenseStatus::counted())
            ->where('billable', true)
            ->whereNull('line_id')
            ->whereHas('project', fn ($q) => $q->where('client_id', $filters['client_id'])
                ->when($filters['project_id'] ?? null, fn ($q, $id) => $q->whereKey($id)))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('spent_on', '>=', $from))
            ->whereDate('spent_on', '<=', $filters['to']);
    }

    /**
     * The approved weeks these entries can fall in, by person.
     *
     * @param  Collection<int, TimeEntry>  $entries
     * @return array<int, array<string, true>> user id => week starts
     */
    private function approvedWeeks(Collection $entries): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        $weeks = [];
        $first = CarbonImmutable::parse($entries->min('spent_on'))->subDays(6)->toDateString();

        Timesheet::query()
            ->whereIn('user_id', $entries->pluck('user_id')->unique())
            ->where('status', TimesheetStatus::Approved->value)
            ->whereDate('week_start', '>=', $first)
            ->get(['id', 'user_id', 'week_start'])
            ->each(function (Timesheet $sheet) use (&$weeks) {
                $weeks[$sheet->user_id][$sheet->week_start->toDateString()] = true;
            });

        return $weeks;
    }

    /**
     * By the week the sheet covers, not by the week start the company uses
     * today, which may have changed since.
     *
     * @param  array<int, array<string, true>>  $approved
     */
    private function isApproved(TimeEntry $entry, array $approved): bool
    {
        for ($back = 0; $back < 7; $back++) {
            if (isset($approved[$entry->user_id][$entry->spent_on->subDays($back)->toDateString()])) {
                return true;
            }
        }

        return false;
    }
}
