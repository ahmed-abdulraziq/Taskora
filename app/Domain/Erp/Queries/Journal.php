<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Enums\PayslipLineKind as Kind;
use App\Domain\Erp\Enums\RepaymentMethod;
use App\Domain\Erp\Enums\StockReason;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AdvanceRepayment;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpPayment;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\PayslipLine;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\PurchaseLine;
use App\Domain\Erp\Models\PurchasePayment;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Models\StockMovement;
use App\Domain\Erp\Support\Accounts;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What the ERP wrote down in a period, as double entries for the
 * company's accountant. Nothing is stored: it's worked out from the
 * records each time, so it only stops changing once the period is closed.
 *
 * Each line's amount is a debit above zero and a credit below it, and an
 * entry's lines add up to nothing.
 *
 * @phpstan-type Entry array{day: string, kind: string, reference: string, about: string, lines: list<array{account: string, amount: string}>}
 */
class Journal
{
    public function __construct(private Erp $erp, private CompanyCalendar $calendar) {}

    /**
     * @param  bool  $people  with salaries and advances, for someone who sees them
     * @return list<Entry>
     */
    public function entries(string $from, string $to, bool $people): array
    {
        $entries = array_filter([
            ...$this->sales($from, $to),
            ...$this->expenses($from, $to),
            ...$this->purchases($from, $to),
            ...$this->stock($from, $to),
            ...($people ? [...$this->salaries($from, $to), ...$this->settlements($from, $to), ...$this->advances($from, $to)] : []),
        ], fn (array $entry) => $entry['lines'] !== []);
        // Keeps the order above within a day.
        usort($entries, fn (array $a, array $b) => $a['day'] <=> $b['day']);

        return $entries;
    }

    /**
     * What each account moved by, in the order of its number.
     *
     * @param  list<Entry>  $entries
     * @return list<array{account: string, code: string, name: string, debit: string, credit: string, balance: string}>
     */
    public function totals(array $entries): array
    {
        $sides = [];

        foreach ($entries as $entry) {
            foreach ($entry['lines'] as $line) {
                $sides[$line['account']][Money::compare($line['amount'], 0) > 0 ? 'debit' : 'credit'][] = $line['amount'];
            }
        }

        $codes = Accounts::codes($this->erp->settings());
        $rows = [];

        foreach ($sides as $account => $side) {
            $debit = Money::sum($side['debit'] ?? []);
            $credit = Money::minus(0, Money::sum($side['credit'] ?? []));
            $rows[] = ['account' => $account, 'code' => $codes[$account], 'name' => Accounts::name($account), 'debit' => $debit, 'credit' => $credit, 'balance' => Money::minus($debit, $credit)];
        }

        usort($rows, fn (array $a, array $b) => strcmp($a['code'], $b['code']));

        return $rows;
    }

    /**
     * Statements and what was paid on them. A cancelled one was only ever
     * cancelled while its period was open, so it leaves no trace.
     *
     * @return list<Entry>
     */
    private function sales(string $from, string $to): array
    {
        $statements = ErpDocument::query()->where('type', DocumentType::Statement->value)->where('status', DocumentStatus::Issued->value)
            ->tap($this->between('issued_on', $from, $to))->orderBy('issued_on')->orderBy('id')->get();
        $payments = ErpPayment::query()->tap($this->between('paid_on', $from, $to))->with('document:id,company_id,number,buyer')->orderBy('paid_on')->orderBy('id')->get();

        return [
            ...$statements->map(fn (ErpDocument $d) => $this->entry((string) $d->issued_on?->toDateString(), 'statement', (string) $d->number, (string) ($d->buyer['name'] ?? ''), [
                'receivables' => $d->total,
                'sales' => Money::minus(0, $d->net_total),
                'output_tax' => Money::minus(0, $d->tax_total),
            ]))->all(),
            ...$payments->map(fn (ErpPayment $p) => $this->entry($p->paid_on->toDateString(), 'payment', (string) $p->document->number, $this->words($p->document->buyer['name'] ?? null, $p->reference), [
                Accounts::money($p->method) => $p->amount,
                'receivables' => Money::minus(0, $p->amount),
            ]))->all(),
        ];
    }

    /**
     * @return list<Entry>
     */
    private function expenses(string $from, string $to): array
    {
        $spent = Expense::query()->whereIn('status', ExpenseStatus::counted())->tap($this->between('spent_on', $from, $to))->orderBy('spent_on')->orderBy('id')->get();
        // Kept in UTC, so a day more on each side until it's the company's.
        $repaid = Expense::query()->where('status', ExpenseStatus::Reimbursed->value)
            ->tap($this->between('reimbursed_at', $this->shift($from, -1), $this->shift($to, 1)))->orderBy('reimbursed_at')->get()
            ->filter(fn (Expense $e) => $this->local($e->reimbursed_at) >= $from && $this->local($e->reimbursed_at) <= $to);

        return [
            ...$spent->map(function (Expense $e) {
                $net = $this->erp->expenseNet($e);

                return $this->entry($e->spent_on->toDateString(), 'expense', 'EX-'.$e->id, $this->words($e->vendor, $e->description), [
                    Accounts::expense($e->category) => $net,
                    'input_tax' => Money::minus($e->amount, $net),
                    ($e->reimbursable ? 'staff_expenses' : 'bank') => Money::minus(0, $e->amount),
                ]);
            })->all(),
            ...array_values($repaid->map(fn (Expense $e) => $this->entry($this->local($e->reimbursed_at), 'reimbursement', 'EX-'.$e->id, (string) $e->vendor, [
                'staff_expenses' => $e->amount,
                'bank' => Money::minus(0, $e->amount),
            ]))->all()),
        ];
    }

    /**
     * The supplier is owed for goods as they come. Shipping is owed whole
     * with the first of them, and waits on its own account until each
     * product takes its share of it into stock.
     *
     * @return list<Entry>
     */
    private function purchases(string $from, string $to): array
    {
        $goods = StockMovement::query()->whereNotNull('purchase_id')->tap($this->between('day', $from, $to))->orderBy('day')->orderBy('id')->get();
        $payments = PurchasePayment::query()->tap($this->between('paid_on', $from, $to))->orderBy('paid_on')->orderBy('id')->get();
        $purchases = Purchase::query()->whereKey([...$goods->pluck('purchase_id'), ...$payments->pluck('purchase_id')])->with(['supplier:id,company_id,name', 'lines'])->get()->keyBy('id');
        $first = StockMovement::query()->whereIn('purchase_id', $goods->pluck('purchase_id')->unique())->where('reason', StockReason::Received->value)
            ->orderBy('day')->orderBy('id')->get(['id', 'company_id', 'purchase_id'])->unique('purchase_id')->pluck('id')->flip();
        $registered = $this->erp->settings()->tax_registered;
        $entries = [];

        foreach ($goods as $movement) {
            $purchase = $purchases[$movement->purchase_id];
            $line = $this->lineOf($purchase, $movement);
            $net = Money::times($movement->quantity, $line->unit_price);
            $tax = Money::percent($net, $line->tax_rate);
            $owed = Money::sum([$net, $tax]);
            $back = $registered ? $tax : '0.00';
            $shipping = $first->has($movement->id) ? $purchase->extra_costs : '0.00';

            $entries[] = $this->entry($movement->day->toDateString(), $movement->reason === StockReason::Returned ? 'goods_returned' : 'goods_received', (string) $purchase->number, $this->words($purchase->supplier->name, $purchase->supplier_ref), [
                'inventory' => $movement->value,
                'input_tax' => $back,
                'suppliers' => Money::minus(0, Money::sum([$owed, $shipping])),
                'shipping' => Money::minus(Money::sum([$owed, $shipping]), Money::sum([$movement->value, $back])),
            ]);
        }

        foreach ($payments as $payment) {
            $purchase = $purchases[$payment->purchase_id];
            $entries[] = $this->entry($payment->paid_on->toDateString(), 'supplier_payment', (string) $purchase->number, $this->words($purchase->supplier->name, $payment->reference), [
                'suppliers' => $payment->amount,
                Accounts::money($payment->method) => Money::minus(0, $payment->amount),
            ]);
        }

        return $entries;
    }

    /**
     * What left stock, or came in without being bought.
     *
     * @return list<Entry>
     */
    private function stock(string $from, string $to): array
    {
        return array_values(StockMovement::query()->whereNull('purchase_id')->tap($this->between('day', $from, $to))
            ->with(['item:id,company_id,name', 'document:id,company_id,number,status'])->orderBy('day')->orderBy('id')->get()
            // Sold and put back: the same as never sold.
            ->reject(fn (StockMovement $m) => $m->document?->status === DocumentStatus::Void)
            ->groupBy(fn (StockMovement $m) => $m->document_id ? 'document-'.$m->document_id : 'movement-'.$m->id)
            ->map(function (Collection $moves) {
                /** @var StockMovement $one */
                $one = $moves->first();
                $value = Money::sum($moves->pluck('value'));

                return $this->entry($one->day->toDateString(), 'stock_'.$one->reason->value, $one->document->number ?? 'SM-'.$one->id, $this->words($one->document_id ? null : $one->item->name, $one->note), [
                    match ($one->reason) {
                        StockReason::Opening => 'opening',
                        StockReason::Used => 'materials_used',
                        StockReason::Counted, StockReason::Damaged => 'stock_losses',
                        default => 'cost_of_goods',
                    } => Money::minus(0, $value),
                    'inventory' => $value,
                ]);
            })->all());
    }

    /**
     * One entry a month, with no one's name or pay on it.
     *
     * @return list<Entry>
     */
    private function salaries(string $from, string $to): array
    {
        $entries = [];
        // A month's salaries count on its last day.
        $months = Payroll::query()->where('status', '!=', PayrollStatus::Draft->value)
            ->where('month', '>=', substr($from, 0, 7).'-01')->whereDate('month', '<=', $to)->orderBy('month')->get()
            ->filter(fn (Payroll $p) => $p->lastDay()->toDateString() >= $from && $p->lastDay()->toDateString() <= $to);

        foreach ($months as $payroll) {
            $lines = PayslipLine::query()->whereIn('payslip_id', $payroll->payslips()->reorder()->select('id'))->get();
            $sum = fn (Kind ...$kinds) => Money::sum($lines->filter(fn (PayslipLine $line) => in_array($line->kind, $kinds, true))->pluck('amount'));
            $insurance = $sum(Kind::Insurance);
            $employer = $sum(Kind::EmployerInsurance);
            $tax = $sum(Kind::Tax, Kind::Levy);
            $advances = $sum(Kind::Advance);

            $entries[] = $this->entry($payroll->lastDay()->toDateString(), 'payroll', 'PAY-'.$payroll->month->format('Y-m'), '', [
                // Earned: absence and other deductions were never owed.
                'salaries' => Money::sum([$payroll->net, $insurance, $tax, $advances]),
                'employer_insurance' => $employer,
                'insurance_payable' => Money::minus(0, Money::sum([$insurance, $employer])),
                'income_tax' => Money::minus(0, $tax),
                'advances' => Money::minus(0, $advances),
                'salaries_payable' => Money::minus(0, $payroll->net),
            ]);
        }

        foreach (Payroll::query()->where('status', PayrollStatus::Paid->value)->tap($this->between('paid_on', $from, $to))->orderBy('paid_on')->get() as $payroll) {
            $entries[] = $this->entry((string) $payroll->paid_on?->toDateString(), 'payroll_paid', 'PAY-'.$payroll->month->format('Y-m'), (string) $payroll->reference, [
                'salaries_payable' => $payroll->net,
                Accounts::money($payroll->method) => Money::minus(0, $payroll->net),
            ]);
        }

        return $entries;
    }

    /**
     * @return list<Entry>
     */
    private function settlements(string $from, string $to): array
    {
        $approved = Settlement::query()->where('status', '!=', PayrollStatus::Draft->value)
            ->tap($this->between('approved_at', $this->shift($from, -1), $this->shift($to, 1)))->orderBy('approved_at')->get()
            ->filter(fn (Settlement $s) => $this->local($s->approved_at) >= $from && $this->local($s->approved_at) <= $to);
        $paid = Settlement::query()->where('status', PayrollStatus::Paid->value)->tap($this->between('paid_on', $from, $to))->orderBy('paid_on')->get();

        return [
            ...array_values($approved->map(fn (Settlement $s) => $this->entry($this->local($s->approved_at), 'settlement', 'EOS-'.$s->id, '', [
                'end_of_service' => Money::sum([$s->total, $s->advances]),
                'advances' => Money::minus(0, $s->advances),
                'salaries_payable' => Money::minus(0, $s->total),
            ]))->all()),
            ...$paid->map(fn (Settlement $s) => $this->entry((string) $s->paid_on?->toDateString(), 'settlement_paid', 'EOS-'.$s->id, (string) $s->reference, [
                'salaries_payable' => $s->total,
                Accounts::money($s->method) => Money::minus(0, $s->total),
            ]))->all(),
        ];
    }

    /**
     * Advances paid out, and what came back by hand: what came off a
     * payslip or a settlement is in its entry.
     *
     * @return list<Entry>
     */
    private function advances(string $from, string $to): array
    {
        $out = Advance::query()->whereNotNull('paid_on')->tap($this->between('paid_on', $from, $to))->orderBy('paid_on')->orderBy('id')->get();
        $back = AdvanceRepayment::query()->whereNull('payslip_id')->whereNull('settlement_id')->tap($this->between('repaid_on', $from, $to))->orderBy('repaid_on')->orderBy('id')->get();

        return [
            ...$out->map(fn (Advance $a) => $this->entry((string) $a->paid_on?->toDateString(), 'advance', 'ADV-'.$a->id, (string) $a->reference, [
                'advances' => $a->amount,
                Accounts::money($a->method) => Money::minus(0, $a->amount),
            ]))->all(),
            ...$back->map(fn (AdvanceRepayment $r) => $this->entry($r->repaid_on->toDateString(), 'advance_repaid', 'ADV-'.$r->advance_id, '', [
                // Off a salary that isn't in a payroll here.
                ($r->method === RepaymentMethod::Salary ? 'salaries_payable' : Accounts::money($r->method)) => $r->amount,
                'advances' => Money::minus(0, $r->amount),
            ]))->all(),
        ];
    }

    /**
     * The purchase's line a movement was of: the same product can be on it
     * twice at two prices, which its value tells apart.
     */
    private function lineOf(Purchase $purchase, StockMovement $movement): PurchaseLine
    {
        $lines = $purchase->lines->where('item_id', $movement->item_id);

        return $lines->first(fn (PurchaseLine $line) => Money::compare(Money::times($movement->quantity, $line->unit_cost), $movement->value) === 0)
            ?? $lines->firstOrFail();
    }

    /**
     * @param  array<string, string>  $amounts  by account
     * @return Entry
     */
    private function entry(string $day, string $kind, string $reference, string $about, array $amounts): array
    {
        $lines = [];

        foreach ($amounts as $account => $amount) {
            if (Money::compare($amount, 0) !== 0) {
                $lines[] = ['account' => $account, 'amount' => $amount];
            }
        }

        // Debits first, the way an entry is read.
        usort($lines, fn (array $a, array $b) => (Money::compare($a['amount'], 0) < 0) <=> (Money::compare($b['amount'], 0) < 0));

        return ['day' => $day, 'kind' => $kind, 'reference' => $reference, 'about' => $about, 'lines' => $lines];
    }

    private function words(?string ...$parts): string
    {
        return implode(' - ', array_filter($parts, filled(...)));
    }

    /**
     * @return callable(Builder<covariant \Illuminate\Database\Eloquent\Model>): void
     */
    private function between(string $column, string $from, string $to): callable
    {
        return function (Builder $query) use ($column, $from, $to): void {
            $query->whereDate($column, '>=', $from)->whereDate($column, '<=', $to);
        };
    }

    private function shift(string $day, int $days): string
    {
        return CarbonImmutable::parse($day)->addDays($days)->toDateString();
    }

    private function local(?CarbonImmutable $moment): string
    {
        return (string) $moment?->setTimezone($this->calendar->timezone())->toDateString();
    }
}
