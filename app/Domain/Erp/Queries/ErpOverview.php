<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpPayment;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Illuminate\Database\Eloquent\Builder;

/**
 * The ERP's first page: what clients owe, what waits for an answer or an
 * approval, the last six months, and what is left to set up.
 */
class ErpOverview
{
    private const MONTHS = 6;

    public function __construct(
        private Erp $erp,
        private ProfitReport $profit,
        private ErpPresenter $present,
        private CompanyCalendar $calendar,
        private StockLists $stock,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Company $company): array
    {
        $settings = $this->erp->settings($company);
        $today = $this->calendar->today()->toDateString();
        $monthStart = $this->calendar->today()->startOfMonth()->toDateString();
        $owed = fn (): Builder => ErpDocument::query()
            ->where('type', DocumentType::Statement->value)
            ->where('status', DocumentStatus::Issued->value)
            ->whereColumn('paid_total', '<', 'total');
        $open = ErpDocument::query()
            ->where('type', DocumentType::Quote->value)
            ->where('status', DocumentStatus::Issued->value)
            ->whereDate('due_on', '>=', $today);
        $waiting = Expense::query()->where('status', ExpenseStatus::Submitted->value);
        $month = $this->erp->finance() ? $this->profit->run($monthStart, $today)['totals'] : null;

        return [
            'currency' => $settings->currency,
            'outstanding' => $this->left($owed()),
            'outstanding_count' => $owed()->count(),
            'overdue' => $this->left($owed()->whereDate('due_on', '<', $today)),
            'overdue_count' => $owed()->whereDate('due_on', '<', $today)->count(),
            'quotes_open' => Money::sum((clone $open)->pluck('total')),
            'quotes_open_count' => $open->count(),
            'expenses_waiting' => Money::sum((clone $waiting)->pluck('amount')),
            'expenses_waiting_count' => $waiting->count(),
            'month' => $month,
            'stock' => $this->erp->stock() ? $this->stock->summary() : null,
            'months' => $this->months(),
            'recent' => ErpDocument::query()->with(['client:id,company_id,name', 'project:id,company_id,key,name'])->latest('updated_at')->latest('id')->limit(8)->get()
                ->map(fn (ErpDocument $d) => $this->present->document($d))->all(),
            'setup' => [
                'legal' => filled($settings->legal['legal_name'] ?? null) && (! $settings->tax_registered || filled($settings->legal['tax_number'] ?? null)),
                'items' => CatalogItem::query()->exists(),
                'rates' => BillRate::query()->exists(),
                'document' => ErpDocument::query()->exists(),
            ],
        ];
    }

    /**
     * Billed and collected, month by month, this month last.
     *
     * @return list<array{month: string, billed: string, collected: string}>
     */
    private function months(): array
    {
        $first = $this->calendar->today()->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1);
        $months = [];

        for ($i = 0; $i < self::MONTHS; $i++) {
            $months[$first->addMonthsNoOverflow($i)->format('Y-m')] = ['billed' => [], 'collected' => []];
        }

        ErpDocument::query()
            ->where('type', DocumentType::Statement->value)
            ->where('status', DocumentStatus::Issued->value)
            ->whereDate('issued_on', '>=', $first->toDateString())
            ->get(['id', 'company_id', 'issued_on', 'total'])
            ->each(function (ErpDocument $d) use (&$months) {
                $months[(string) $d->issued_on?->format('Y-m')]['billed'][] = $d->total;
            });
        ErpPayment::query()
            ->whereDate('paid_on', '>=', $first->toDateString())
            ->get(['id', 'company_id', 'paid_on', 'amount'])
            ->each(function (ErpPayment $p) use (&$months) {
                $months[$p->paid_on->format('Y-m')]['collected'][] = $p->amount;
            });

        return array_map(
            fn (string $month, array $sums) => ['month' => $month, 'billed' => Money::sum($sums['billed'] ?? []), 'collected' => Money::sum($sums['collected'] ?? [])],
            array_keys($months),
            $months,
        );
    }

    /**
     * @param  Builder<ErpDocument>  $query
     */
    private function left(Builder $query): string
    {
        return Money::sum($query->get(['id', 'company_id', 'total', 'paid_total'])->map(fn (ErpDocument $d) => Money::minus($d->total, $d->paid_total)));
    }
}
