<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\PurchaseStatus;
use App\Domain\Erp\Enums\StockReason;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\PurchaseLine;
use App\Domain\Erp\Models\PurchasePayment;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Erp\Support\StockLedger;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A purchase's life: a draft, ordered with a number of its own, received
 * into stock in one go or more, and paid for.
 *
 * What the supplier is owed follows what was kept: goods sent back, and
 * goods that will never come, are taken off it.
 */
class ManagePurchase
{
    public const MAX_LINES = 200;

    public function __construct(private Erp $erp, private StockLedger $ledger, private CompanyCalendar $calendar) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, User $actor, array $data): Purchase
    {
        return DB::transaction(function () use ($company, $actor, $data) {
            $purchase = new Purchase([
                'company_id' => $company->id,
                'status' => PurchaseStatus::Draft,
                'currency' => $this->erp->settings($company)->currency,
                'created_by' => $actor->id,
            ]);

            return $this->write($purchase, $data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Purchase $purchase, array $data): Purchase
    {
        return $this->locked($purchase, [PurchaseStatus::Draft], fn (Purchase $it) => $this->write($it, $data));
    }

    public function delete(Purchase $purchase): void
    {
        $this->locked($purchase, [PurchaseStatus::Draft], function (Purchase $it) {
            // Ordered before and taken back: its number stays used.
            if ($it->sequence !== null) {
                throw ValidationException::withMessages(['purchase' => __('erp.errors.purchase_numbered')]);
            }

            $it->delete();

            return $it;
        });
    }

    /**
     * Gives it its number and fixes what each product costs.
     */
    public function order(Company $company, Purchase $purchase, User $actor): Purchase
    {
        return DB::transaction(function () use ($company, $purchase, $actor) {
            // Numbers are handed out one at a time.
            $settings = ErpSettings::query()->where('company_id', $company->id)->lockForUpdate()->firstOrFail();

            return $this->locked($purchase, [PurchaseStatus::Draft], function (Purchase $it) use ($company, $settings, $actor) {
                $lines = $it->lines()->with('item')->get();

                if ($lines->isEmpty()) {
                    throw ValidationException::withMessages(['lines' => __('erp.errors.lines_required')]);
                }

                if ($lines->contains(fn (PurchaseLine $line) => ! $line->item->tracks_stock)) {
                    throw ValidationException::withMessages(['lines' => __('erp.errors.not_stocked')]);
                }

                $day = $it->ordered_on?->toDateString() ?? $this->calendar->today()->toDateString();
                $this->checkDay($day, 'ordered_on');
                $this->retotal($it);
                $this->setCosts($it, $settings);

                if ($it->sequence === null) {
                    $it->sequence = (int) Purchase::query()->where('company_id', $company->id)->max('sequence') + 1;
                    $it->number = 'PO-'.str_pad((string) $it->sequence, 5, '0', STR_PAD_LEFT);
                }

                $it->forceFill(['status' => PurchaseStatus::Ordered, 'ordered_on' => $day])->save();
                AuditLog::record($actor, 'erp.purchase_ordered', $it, $this->details($it));

                return $it;
            });
        });
    }

    /**
     * Back to a draft to correct it, while nothing came and nothing was
     * paid.
     */
    public function reopen(Purchase $purchase, User $actor): Purchase
    {
        return $this->locked($purchase, [PurchaseStatus::Ordered], function (Purchase $it) use ($actor) {
            $this->assertUntouched($it);
            $it->forceFill(['status' => PurchaseStatus::Draft])->save();
            AuditLog::record($actor, 'erp.purchase_reopened', $it, $this->details($it));

            return $it;
        });
    }

    public function cancel(Purchase $purchase, User $actor): Purchase
    {
        return $this->locked($purchase, [PurchaseStatus::Ordered], function (Purchase $it) use ($actor) {
            $this->assertUntouched($it);
            $it->forceFill(['status' => PurchaseStatus::Cancelled])->save();
            AuditLog::record($actor, 'erp.purchase_cancelled', $it, $this->details($it));

            return $it;
        });
    }

    /**
     * Puts what came into stock.
     *
     * @param  array{day: string, note?: string|null, lines: list<array{id: int, quantity: string|int|float}>}  $data
     */
    public function receive(Purchase $purchase, User $actor, array $data): Purchase
    {
        return $this->goods($purchase, $actor, $data, [PurchaseStatus::Ordered], function (Purchase $it, PurchaseLine $line, CatalogItem $item, BigDecimal $quantity, string $field) use ($actor, $data) {
            if ($quantity->isGreaterThan(Money::of($line->quantity)->minus($line->received))) {
                throw ValidationException::withMessages([$field => __('erp.errors.received_too_many')]);
            }

            $this->ledger->move($item, StockReason::Received, $data['day'], $quantity, $actor, $quantity->multipliedBy(Money::of($line->unit_cost)), [
                'purchase_id' => $it->id, 'note' => $data['note'] ?? null,
            ]);
            $line->forceFill(['received' => Money::round(Money::of($line->received)->plus($quantity), 4)])->save();
        }, 'erp.purchase_received');
    }

    /**
     * Sends some of what came back to the supplier, who is no longer owed
     * for it.
     *
     * @param  array{day: string, note?: string|null, lines: list<array{id: int, quantity: string|int|float}>}  $data
     */
    public function sendBack(Purchase $purchase, User $actor, array $data): Purchase
    {
        return $this->goods($purchase, $actor, $data, [PurchaseStatus::Ordered, PurchaseStatus::Received], function (Purchase $it, PurchaseLine $line, CatalogItem $item, BigDecimal $quantity, string $field) use ($actor, $data) {
            if ($quantity->isGreaterThan($line->received)) {
                throw ValidationException::withMessages([$field => __('erp.errors.returned_too_many')]);
            }

            $this->ledger->move($item, StockReason::Returned, $data['day'], $quantity->negated(), $actor, $quantity->multipliedBy(Money::of($line->unit_cost)), [
                'purchase_id' => $it->id, 'note' => $data['note'] ?? null,
            ]);
            $line->forceFill([
                'received' => Money::round(Money::of($line->received)->minus($quantity), 4),
                'quantity' => Money::round(Money::of($line->quantity)->minus($quantity), 4),
            ])->save();
        }, 'erp.purchase_returned');
    }

    /**
     * No more of it will come: what didn't is taken off.
     */
    public function close(Purchase $purchase, User $actor): Purchase
    {
        return $this->locked($purchase, [PurchaseStatus::Ordered], function (Purchase $it) use ($actor) {
            $lines = $it->lines()->get();

            if ($lines->every(fn (PurchaseLine $line) => Money::compare($line->received, 0) === 0)) {
                throw ValidationException::withMessages(['purchase' => __('erp.errors.nothing_received')]);
            }

            foreach ($lines as $line) {
                $line->forceFill(['quantity' => $line->received])->save();
            }

            $this->retotal($it);
            $it->forceFill(['status' => PurchaseStatus::Received])->save();
            AuditLog::record($actor, 'erp.purchase_closed', $it, $this->details($it));

            return $it;
        });
    }

    /**
     * @param  array{amount: string|int|float, paid_on: string, method: string, reference?: string|null}  $data
     */
    public function pay(Purchase $purchase, User $actor, array $data): PurchasePayment
    {
        return DB::transaction(function () use ($purchase, $actor, $data) {
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if (! $purchase->status->counts()) {
                throw ValidationException::withMessages(['amount' => __('erp.errors.purchase_not_payable')]);
            }

            $this->checkDay($data['paid_on'], 'paid_on');
            $amount = Money::round($data['amount']);

            if (Money::compare($amount, Money::minus($purchase->total, $purchase->paid_total)) > 0) {
                throw ValidationException::withMessages(['amount' => __('erp.errors.overpaid')]);
            }

            $payment = $purchase->payments()->create([
                'company_id' => $purchase->company_id,
                'amount' => $amount,
                'paid_on' => $data['paid_on'],
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'created_by' => $actor->id,
            ]);
            $this->addPayments($purchase);
            AuditLog::record($actor, 'erp.purchase_paid', $purchase, [...$this->details($purchase), 'amount' => $amount]);

            return $payment;
        });
    }

    public function removePayment(Purchase $purchase, PurchasePayment $payment, User $actor): void
    {
        DB::transaction(function () use ($purchase, $payment, $actor) {
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $this->erp->assertPeriodOpen($payment->paid_on, 'paid_on');
            $payment->delete();
            $this->addPayments($purchase);
            AuditLog::record($actor, 'erp.purchase_payment_removed', $purchase, [...$this->details($purchase), 'amount' => $payment->amount]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(Purchase $purchase, array $data): Purchase
    {
        $supplier = Supplier::query()->whereKey((int) $data['supplier_id'])->first();

        if (! $supplier || ($supplier->archived_at !== null && $purchase->supplier_id !== $supplier->id)) {
            throw ValidationException::withMessages(['supplier_id' => __('erp.errors.unknown_target')]);
        }

        $purchase->fill([
            'supplier_id' => $supplier->id,
            'supplier_ref' => $data['supplier_ref'] ?? null,
            'ordered_on' => $data['ordered_on'] ?? null,
            'expected_on' => $data['expected_on'] ?? null,
            'extra_costs' => Money::round($data['extra_costs'] ?? 0),
            'note' => $data['note'] ?? null,
        ])->save();

        $lines = array_values((array) ($data['lines'] ?? []));
        $items = CatalogItem::query()->whereKey(array_column($lines, 'item_id'))->where('tracks_stock', true)->get()->keyBy('id');
        $purchase->lines()->delete();

        foreach ($lines as $i => $line) {
            $item = $items->get((int) $line['item_id']);

            if (! $item) {
                throw ValidationException::withMessages(["lines.{$i}.item_id" => __('erp.errors.not_stocked')]);
            }

            $purchase->lines()->create([
                'company_id' => $purchase->company_id,
                'position' => $i,
                'item_id' => $item->id,
                'description' => $item->name,
                'unit' => $item->unit,
                'quantity' => Money::round($line['quantity'], 4),
                'unit_price' => Money::round($line['unit_price']),
                'tax_rate' => Money::round($line['tax_rate'] ?? 0),
            ]);
        }

        return $this->retotal($purchase);
    }

    private function retotal(Purchase $purchase): Purchase
    {
        $nets = [];
        $taxes = [];

        foreach ($purchase->lines()->get() as $line) {
            $line->net = Money::times($line->quantity, $line->unit_price);
            $line->save();
            $nets[] = $line->net;
            $taxes[] = Money::percent($line->net, $line->tax_rate);
        }

        $subtotal = Money::sum($nets);
        $tax = Money::sum($taxes);
        $purchase->forceFill([
            'subtotal' => $subtotal,
            'tax_total' => $tax,
            'total' => Money::sum([$subtotal, $tax, $purchase->extra_costs]),
        ])->save();

        return $purchase;
    }

    /**
     * What one of each adds to the stock's value: its price, its share of
     * the extra costs by value, and the tax if the company doesn't get it
     * back.
     */
    private function setCosts(Purchase $purchase, ErpSettings $settings): void
    {
        $lines = $purchase->lines()->get();
        $byValue = Money::compare($purchase->subtotal, 0) > 0;
        $whole = $byValue ? Money::of($purchase->subtotal) : $lines->reduce(fn (BigDecimal $sum, PurchaseLine $line) => $sum->plus($line->quantity), BigDecimal::zero());

        foreach ($lines as $line) {
            $share = Money::of($purchase->extra_costs)
                ->multipliedBy($byValue ? $line->net : $line->quantity)
                ->dividedBy($whole, 10, RoundingMode::HalfUp);
            $tax = $settings->tax_registered ? '0' : Money::percent($line->net, $line->tax_rate);
            $cost = Money::of($line->net)->plus($tax)->plus($share)->dividedBy($line->quantity, 6, RoundingMode::HalfUp);
            $line->forceFill(['unit_cost' => (string) $cost])->save();
        }
    }

    /**
     * Goods in or out, line by line.
     *
     * @param  array{day: string, note?: string|null, lines: list<array{id: int, quantity: string|int|float}>}  $data
     * @param  list<PurchaseStatus>  $in
     * @param  Closure(Purchase, PurchaseLine, CatalogItem, BigDecimal, string): void  $move
     */
    private function goods(Purchase $purchase, User $actor, array $data, array $in, Closure $move, string $action): Purchase
    {
        $this->checkDay($data['day'], 'day');

        return $this->locked($purchase, $in, function (Purchase $it) use ($actor, $data, $move, $action) {
            $lines = $it->lines()->get()->keyBy('id');
            $items = $this->ledger->lock($lines->pluck('item_id')->all());
            $moved = false;

            foreach ($data['lines'] as $i => $input) {
                $line = $lines->get((int) $input['id']);
                $item = $line ? $items->get($line->item_id) : null;
                $quantity = Money::of(Money::round($input['quantity'], 4));

                if (! $line || ! $item) {
                    throw ValidationException::withMessages(["lines.{$i}.id" => __('erp.errors.unknown_target')]);
                }

                if ($quantity->isPositive()) {
                    // Stock could have been turned off for it since.
                    $item->tracks_stock = true;
                    $move($it, $line, $item, $quantity, "lines.{$i}.quantity");
                    $moved = true;
                }
            }

            if (! $moved) {
                throw ValidationException::withMessages(['lines' => __('erp.errors.nothing_entered')]);
            }

            $this->retotal($it);
            $all = $it->lines()->get()->every(fn (PurchaseLine $line) => Money::compare($line->received, $line->quantity) >= 0);
            $it->forceFill(['status' => $all ? PurchaseStatus::Received : PurchaseStatus::Ordered])->save();
            AuditLog::record($actor, $action, $it, $this->details($it));

            return $it;
        });
    }

    /**
     * @param  list<PurchaseStatus>  $in
     * @param  Closure(Purchase): Purchase  $then
     */
    private function locked(Purchase $purchase, array $in, Closure $then): Purchase
    {
        return DB::transaction(function () use ($purchase, $in, $then) {
            $it = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if (! in_array($it->status, $in, true)) {
                throw ValidationException::withMessages(['purchase' => __('erp.errors.purchase_moved_on')]);
            }

            return $then($it);
        });
    }

    private function assertUntouched(Purchase $purchase): void
    {
        if ($purchase->movements()->exists() || $purchase->payments()->exists()) {
            throw ValidationException::withMessages(['purchase' => __('erp.errors.purchase_started')]);
        }
    }

    private function checkDay(string $day, string $field): void
    {
        if ($day > $this->calendar->today()->toDateString()) {
            throw ValidationException::withMessages([$field => __('erp.errors.future_date')]);
        }

        $this->erp->assertPeriodOpen($day, $field);
    }

    private function addPayments(Purchase $purchase): void
    {
        $purchase->forceFill(['paid_total' => Money::sum(PurchasePayment::query()->where('purchase_id', $purchase->id)->pluck('amount'))])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Purchase $purchase): array
    {
        return ['number' => $purchase->number, 'currency' => $purchase->currency];
    }
}
