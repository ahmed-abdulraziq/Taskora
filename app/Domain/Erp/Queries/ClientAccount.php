<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Clients\Models\Client;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpPayment;
use App\Domain\Erp\Support\Money;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Illuminate\Database\Eloquent\Builder;

/**
 * One client's account: what they owed when the period began, each
 * statement and payment in it, and what they owe at its end; and how late
 * what they owe today is. Cancelled statements never count.
 */
class ClientAccount
{
    /** Days late, up to and including each. */
    private const AGES = ['1_30' => 30, '31_60' => 60, '61_90' => 90];

    public function __construct(private CompanyCalendar $calendar) {}

    /**
     * @return array{opening: string, billed: string, paid: string, closing: string, rows: list<array<string, mixed>>, ages: array<string, string>, owed: string, late: string, reminded_at: string|null}
     */
    public function for(Client $client, string $from, string $to): array
    {
        $opening = Money::minus(
            Money::sum($this->statements($client)->whereDate('issued_on', '<', $from)->pluck('total')),
            Money::sum($this->payments($client)->whereDate('paid_on', '<', $from)->pluck('amount')),
        );
        $statements = $this->statements($client)->whereDate('issued_on', '>=', $from)->whereDate('issued_on', '<=', $to)->get();
        $payments = $this->payments($client)->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->with('document:id,company_id,number')->get();

        $rows = [
            ...$statements->map(fn (ErpDocument $d) => [
                'day' => (string) $d->issued_on?->toDateString(), 'kind' => 'statement', 'id' => $d->id, 'document_id' => $d->id,
                'number' => $d->number, 'title' => $d->title, 'method' => null, 'due_on' => $d->due_on?->toDateString(),
                'billed' => $d->total, 'paid' => null,
            ])->all(),
            ...$payments->map(fn (ErpPayment $p) => [
                'day' => $p->paid_on->toDateString(), 'kind' => 'payment', 'id' => $p->id, 'document_id' => $p->document_id,
                'number' => $p->document->number, 'title' => $p->reference, 'method' => $p->method->value, 'due_on' => null,
                'billed' => null, 'paid' => $p->amount,
            ])->all(),
        ];
        // The same day's statement comes before what was paid on it.
        usort($rows, fn (array $a, array $b) => [$a['day'], $a['kind'] === 'payment', $a['id']] <=> [$b['day'], $b['kind'] === 'payment', $b['id']]);
        $balance = $opening;

        foreach ($rows as $i => $row) {
            $balance = Money::minus(Money::sum([$balance, $row['billed']]), $row['paid']);
            $rows[$i]['balance'] = $balance;
        }

        $ages = $this->ages($client);

        return [
            'opening' => $opening,
            'billed' => Money::sum($statements->pluck('total')),
            'paid' => Money::sum($payments->pluck('amount')),
            'closing' => $balance,
            'rows' => $rows,
            'ages' => $ages,
            'owed' => Money::sum($ages),
            'late' => Money::sum(array_diff_key($ages, ['not_due' => true])),
            'reminded_at' => $this->late($client)->get(['id', 'company_id', 'reminded_at'])->max('reminded_at')?->toIso8601String(),
        ];
    }

    /**
     * Statements past their day with something left on them.
     *
     * @return Builder<ErpDocument>
     */
    public function late(?Client $client = null): Builder
    {
        return $this->open($client)->whereDate('due_on', '<', $this->calendar->today()->toDateString())->orderBy('due_on')->orderBy('id');
    }

    /**
     * What is owed today by how late it is.
     *
     * @return array<string, string>
     */
    private function ages(Client $client): array
    {
        $today = $this->calendar->date($this->calendar->today()->toDateString());
        $sums = ['not_due' => [], '1_30' => [], '31_60' => [], '61_90' => [], 'over_90' => []];

        foreach ($this->open($client)->get() as $document) {
            $days = $document->due_on ? (int) $this->calendar->date($document->due_on->toDateString())->diffInDays($today, false) : 0;
            $age = $days <= 0 ? 'not_due' : 'over_90';

            foreach ($days > 0 ? self::AGES : [] as $key => $upTo) {
                if ($days <= $upTo) {
                    $age = $key;
                    break;
                }
            }

            $sums[$age][] = Money::minus($document->total, $document->paid_total);
        }

        return array_map(fn (array $amounts) => Money::sum($amounts), $sums);
    }

    /**
     * @return Builder<ErpDocument>
     */
    private function open(?Client $client): Builder
    {
        return ErpDocument::query()
            ->where('type', DocumentType::Statement->value)
            ->where('status', DocumentStatus::Issued->value)
            ->when($client, fn (Builder $q) => $q->where('client_id', $client?->id))
            ->whereColumn('paid_total', '<', 'total');
    }

    /**
     * @return Builder<ErpDocument>
     */
    private function statements(Client $client): Builder
    {
        return ErpDocument::query()
            ->where('client_id', $client->id)
            ->where('type', DocumentType::Statement->value)
            ->where('status', DocumentStatus::Issued->value);
    }

    /**
     * @return Builder<ErpPayment>
     */
    private function payments(Client $client): Builder
    {
        return ErpPayment::query()->whereIn('document_id', $this->statements($client)->select('id'));
    }
}
