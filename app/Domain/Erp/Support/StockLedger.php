<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Enums\StockReason;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\StockMovement;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The one place stock changes: each change is a movement, and the item
 * keeps what they add up to.
 *
 * Stock is worth its average cost: what came in raises or lowers the
 * average, and what leaves takes its share of it. The quantity never goes
 * below zero, which would leave nothing to work that share out from.
 *
 * Every method runs inside its caller's transaction.
 */
class StockLedger
{
    public function __construct(private Erp $erp) {}

    /**
     * Items locked until the transaction ends, always in the same order so
     * two people can't wait for each other.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, CatalogItem>
     */
    public function lock(array $ids): Collection
    {
        /** @var Collection<int, CatalogItem> $items */
        $items = CatalogItem::query()->whereKey(array_unique($ids))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return $items;
    }

    /**
     * @param  BigDecimal  $quantity  below zero for what leaves
     * @param  BigDecimal|null  $value  what it's worth, without a sign; null for the average
     * @param  array{document_id?: int|null, purchase_id?: int|null, project_id?: int|null, note?: string|null}  $about
     */
    public function move(CatalogItem $item, StockReason $reason, string $day, BigDecimal $quantity, ?User $actor, ?BigDecimal $value = null, array $about = []): StockMovement
    {
        $had = Money::of($item->on_hand);
        $worth = Money::of($item->stock_value);
        $left = $had->plus($quantity);

        if ($left->isNegative()) {
            throw ValidationException::withMessages(['quantity' => __('erp.errors.stock_short', ['item' => $item->name, 'n' => self::plain($item->on_hand)])]);
        }

        $value ??= $quantity->abs()->multipliedBy($had->isPositive() ? $worth->dividedBy($had, 10, RoundingMode::HalfUp) : Money::of($item->unit_cost));
        $value = Money::of(Money::round($value));

        if ($quantity->isNegative()) {
            // The last ones take all that's left, so nothing is worth
            // something once there's none of it.
            $value = $left->isZero() || $value->isGreaterThan($worth) ? $worth : $value;
            $value = $value->negated();
        }

        $worth = $worth->plus($value);
        $item->forceFill([
            'on_hand' => Money::round($left, 4),
            'stock_value' => Money::round($worth),
            'unit_cost' => $left->isPositive() ? Money::round($worth->dividedBy($left, 10, RoundingMode::HalfUp), 4) : $item->unit_cost,
        ])->save();

        return StockMovement::query()->create([
            'company_id' => $item->company_id,
            'item_id' => $item->id,
            'reason' => $reason,
            'day' => $day,
            'quantity' => Money::round($quantity, 4),
            'value' => Money::round($value),
            'on_hand' => $item->on_hand,
            'created_by' => $actor?->id,
            ...$about,
        ]);
    }

    /**
     * Takes out what a statement being issued sells.
     */
    public function sell(ErpDocument $document, string $day, User $actor): void
    {
        if ($document->type !== DocumentType::Statement || ! $this->erp->settings()->uses_stock) {
            return;
        }

        $lines = $document->lines()->whereNotNull('item_id')->get();
        $items = $this->lock($lines->pluck('item_id')->map(fn ($id) => (int) $id)->all());
        /** @var array<int, BigDecimal> $wanted */
        $wanted = [];

        foreach ($lines as $line) {
            if ($items->get((int) $line->item_id)?->tracks_stock) {
                $wanted[(int) $line->item_id] = ($wanted[(int) $line->item_id] ?? BigDecimal::zero())->plus($line->quantity);
            }
        }

        $short = [];

        foreach ($wanted as $id => $quantity) {
            if ($quantity->isGreaterThan((string) $items[$id]->on_hand)) {
                $short[] = (string) __('erp.errors.stock_short', ['item' => $items[$id]->name, 'n' => self::plain($items[$id]->on_hand)]);
            }
        }

        if ($short !== []) {
            throw ValidationException::withMessages(['lines' => implode(' ', $short)]);
        }

        foreach ($lines as $line) {
            $item = $items->get((int) $line->item_id);

            if ($item?->tracks_stock && Money::compare($line->quantity, 0) > 0) {
                $this->move($item, StockReason::Sold, $day, BigDecimal::of($line->quantity)->negated(), $actor, about: [
                    'document_id' => $document->id, 'project_id' => $line->project_id ?? $document->project_id,
                ]);
            }
        }
    }

    /**
     * Puts back what a statement being voided had sold, at what it was
     * worth then. It happens with stock turned off too, so the quantities
     * are right when it's turned on again.
     */
    public function unsell(ErpDocument $document, User $actor): void
    {
        $sold = StockMovement::query()->where('document_id', $document->id)->where('reason', StockReason::Sold->value)->orderBy('id')->get();
        $items = $this->lock($sold->pluck('item_id')->all());

        foreach ($sold as $movement) {
            $item = $items->get($movement->item_id);

            if (! $item) {
                continue;
            }

            $item->tracks_stock = true;
            $this->move($item, StockReason::Unsold, $movement->day->toDateString(), Money::of($movement->quantity)->negated(), $actor, Money::of($movement->value)->abs(), [
                'document_id' => $document->id, 'project_id' => $movement->project_id,
            ]);
        }
    }

    /**
     * A quantity without the zeros after it: 12.5000 is 12.5.
     */
    public static function plain(BigDecimal|string $quantity): string
    {
        return (string) Money::of($quantity)->strippedOfTrailingZeros()->toBigDecimal();
    }
}
