<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\StockReason;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\StockMovement;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\StockLedger;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stock changed by hand: counting what's there, and taking out what was
 * damaged or used.
 */
class ManageStock
{
    public function __construct(private Erp $erp, private StockLedger $ledger, private CompanyCalendar $calendar, private ProjectAccess $projects) {}

    /**
     * Sets each product to what was counted. The first count of a product
     * is what the company started with, and needs what one cost.
     *
     * @param  array{day: string, note?: string|null, lines: list<array{item_id: int, quantity: string|int|float, unit_cost?: string|int|float|null}>}  $data
     * @return int how many products were different
     */
    public function count(Company $company, User $actor, array $data): int
    {
        $this->checkDay($data['day']);

        return DB::transaction(function () use ($actor, $data) {
            $items = $this->ledger->lock(array_map(fn (array $line) => (int) $line['item_id'], $data['lines']));
            $changed = 0;

            foreach ($data['lines'] as $i => $line) {
                $item = $items->get((int) $line['item_id']);

                if (! $item || ! $item->tracks_stock) {
                    throw ValidationException::withMessages(["lines.{$i}.item_id" => __('erp.errors.not_stocked')]);
                }

                $difference = Money::of(Money::round($line['quantity'], 4))->minus($item->on_hand);

                if ($difference->isZero()) {
                    continue;
                }

                $first = ! StockMovement::query()->where('item_id', $item->id)->exists();
                $cost = $line['unit_cost'] ?? null;

                if ($cost === null && $difference->isPositive() && $item->unit_cost === null) {
                    throw ValidationException::withMessages(["lines.{$i}.unit_cost" => __('erp.errors.cost_required', ['item' => $item->name])]);
                }

                $this->ledger->move(
                    $item,
                    $first ? StockReason::Opening : StockReason::Counted,
                    $data['day'],
                    $difference,
                    $actor,
                    $cost !== null && $difference->isPositive() ? $difference->multipliedBy(Money::of($cost)) : null,
                    ['note' => $data['note'] ?? null],
                );
                $changed++;
            }

            if ($changed > 0) {
                AuditLog::record($actor, 'erp.stock_counted', null, ['items' => $changed]);
            }

            return $changed;
        });
    }

    /**
     * @param  array{reason: string, quantity: string|int|float, day: string, project_id?: int|null, note?: string|null}  $data
     */
    public function takeOut(CatalogItem $item, User $actor, array $data): StockMovement
    {
        $this->checkDay($data['day']);
        $projectId = isset($data['project_id']) ? (int) $data['project_id'] : null;

        if ($projectId !== null) {
            $project = Project::query()->find($projectId);

            if (! $project || ! $this->projects->canView($actor, $project)) {
                throw ValidationException::withMessages(['project_id' => __('erp.errors.unknown_target')]);
            }
        }

        return DB::transaction(function () use ($item, $actor, $data, $projectId) {
            $item = $this->ledger->lock([$item->id])->firstOrFail();

            if (! $item->tracks_stock) {
                throw ValidationException::withMessages(['quantity' => __('erp.errors.not_stocked')]);
            }

            $movement = $this->ledger->move(
                $item,
                StockReason::from($data['reason']),
                $data['day'],
                Money::of(Money::round($data['quantity'], 4))->negated(),
                $actor,
                about: ['project_id' => $projectId, 'note' => $data['note'] ?? null],
            );
            AuditLog::record($actor, 'erp.stock_taken_out', $item, ['item' => $item->name, 'reason' => $data['reason'], 'quantity' => StockLedger::plain($movement->quantity)]);

            return $movement;
        });
    }

    private function checkDay(string $day): void
    {
        if ($day > $this->calendar->today()->toDateString()) {
            throw ValidationException::withMessages(['day' => __('erp.errors.future_date')]);
        }

        $this->erp->assertPeriodOpen($day, 'day');
    }
}
