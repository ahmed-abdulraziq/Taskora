<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Clients\Models\Client;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\DocumentLine;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpPayment;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Support\DocumentLinks;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The ERP's rows the way the web pages and the API both send them. Amounts
 * stay strings, so no client rounds them by reading them as floats.
 */
class ErpPresenter
{
    public function __construct(private Erp $erp, private CompanyCalendar $calendar) {}

    /**
     * @return array<string, mixed>
     */
    public function document(ErpDocument $document): array
    {
        return [
            'id' => $document->id,
            'type' => $document->type->value,
            'status' => $document->status->value,
            'state' => $this->state($document),
            'number' => $document->number,
            'title' => $document->title,
            // As issued, or as the client is called now while a draft.
            'client' => $document->client_id || $document->buyer
                ? ['id' => $document->client_id, 'name' => $document->buyer['name'] ?? $document->client?->name]
                : null,
            'project' => $document->project?->only(['id', 'key', 'name']),
            'language' => $document->language,
            'currency' => $document->currency,
            'issued_on' => $document->issued_on?->toDateString(),
            'due_on' => $document->due_on?->toDateString(),
            'total' => $document->total,
            'paid_total' => $document->paid_total,
            'balance' => Money::minus($document->total, $document->paid_total),
            'updated_at' => $document->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The document with its lines, payments and history.
     *
     * @return array<string, mixed>
     */
    public function documentDetails(ErpDocument $document): array
    {
        $document->load(['client', 'project:id,company_id,key,name', 'lines', 'payments', 'source:id,company_id,type,number', 'creator:id,name', 'repeat']);

        return [
            ...$this->document($document),
            ...$this->documentBody($document),
            'source' => $document->source ? ['id' => $document->source->id, 'type' => $document->source->type->value, 'number' => $document->source->number] : null,
            'repeat' => $document->repeat?->present(),
            'created_by' => $document->creator?->only(['id', 'name']),
            'issued_at' => $document->issued_at?->toIso8601String(),
            'viewed_at' => $document->viewed_at?->toIso8601String(),
            'voided_at' => $document->voided_at?->toIso8601String(),
            'void_reason' => $document->void_reason,
            'client_link' => DocumentLinks::client($document),
            'payments' => $document->payments->map(fn (ErpPayment $p) => [
                'id' => $p->id,
                'amount' => $p->amount,
                'paid_on' => $p->paid_on->toDateString(),
                'method' => $p->method->value,
                'reference' => $p->reference,
            ])->all(),
        ];
    }

    /**
     * What the document says: the part its client sees too.
     *
     * @return array<string, mixed>
     */
    public function documentBody(ErpDocument $document): array
    {
        [$seller, $buyer] = $this->sides($document);

        return [
            'period_from' => $document->period_from?->toDateString(),
            'period_to' => $document->period_to?->toDateString(),
            'discount_percent' => $document->discount_percent,
            'subtotal' => $document->subtotal,
            'discount_total' => $document->discount_total,
            'net_total' => $document->net_total,
            'tax_total' => $document->tax_total,
            'tax_breakdown' => $document->tax_breakdown ?? [],
            'seller' => $seller,
            'buyer' => $buyer,
            'notes' => $document->notes,
            'terms' => $document->terms,
            'responded_at' => $document->responded_at?->toIso8601String(),
            'response_name' => $document->response_name,
            'response_note' => $document->response_note,
            'lines' => $document->lines->map(fn (DocumentLine $line) => [
                'id' => $line->id,
                'kind' => $line->kind->value,
                'item_id' => $line->item_id,
                'project_id' => $line->project_id,
                'description' => $line->description,
                'unit' => $line->unit,
                'quantity' => $this->trim($line->quantity),
                'unit_price' => $line->unit_price,
                'tax_rate' => $line->tax_rate,
                'net' => $line->net,
            ])->all(),
        ];
    }

    /**
     * Where a document stands today: "expired", "overdue", "partial" and
     * "paid" follow from its dates and payments.
     */
    public function state(ErpDocument $document): string
    {
        if ($document->status !== DocumentStatus::Issued) {
            return $document->status->value;
        }

        $late = $document->due_on !== null && $document->due_on->toDateString() < $this->calendar->today()->toDateString();

        if ($document->isQuote()) {
            return $late ? 'expired' : 'issued';
        }

        return match (true) {
            Money::compare($document->paid_total, $document->total) >= 0 => 'paid',
            $late => 'overdue',
            Money::compare($document->paid_total, 0) > 0 => 'partial',
            default => 'issued',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function expense(Expense $expense, User $viewer): array
    {
        $reviews = $this->erp->canReviewExpense($viewer, $expense);
        $counts = $expense->status->counts();

        return [
            'id' => $expense->id,
            'user' => $expense->user?->only(['id', 'name', 'avatar_url']),
            'project' => $expense->project?->only(['id', 'key', 'name']),
            'category' => $expense->category->value,
            'vendor' => $expense->vendor,
            'description' => $expense->description,
            'currency' => $expense->currency,
            'amount' => $expense->amount,
            'tax_amount' => $expense->tax_amount,
            'spent_on' => $expense->spent_on->toDateString(),
            'billable' => $expense->billable,
            'billed' => $expense->line_id !== null,
            'reimbursable' => $expense->reimbursable,
            'status' => $expense->status->value,
            'reviewer' => $expense->reviewer?->only(['id', 'name']),
            'review_note' => $expense->review_note,
            'receipt' => $expense->receipt_path ? ['name' => $expense->receipt_name, 'mime_type' => $expense->receipt_mime, 'size' => $expense->receipt_size] : null,
            'can' => [
                'edit' => $expense->user_id === $viewer->id && ! $counts,
                'review' => $reviews && $expense->status->value === 'submitted',
                'reopen' => $this->erp->expenses() && $reviews && $counts && $expense->line_id === null,
                'reimburse' => $this->erp->expenses() && $expense->status->value === 'approved' && $expense->reimbursable,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function item(CatalogItem $item): array
    {
        return [
            ...$item->only(['id', 'name', 'sku', 'unit', 'price', 'tax_rate', 'description']),
            'kind' => $item->kind->value,
            'archived' => $item->archived_at !== null,
            'tracks_stock' => $item->tracks_stock,
            'on_hand' => $item->on_hand,
            'low_at' => $item->low_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(ErpSettings $settings): array
    {
        return [
            'enabled' => $settings->isEnabled(),
            'currency' => $settings->currency,
            'tax_registered' => $settings->tax_registered,
            'tax_rate' => $settings->tax_rate,
            'payment_days' => $settings->payment_days,
            'quote_valid_days' => $settings->quote_valid_days,
            'terms' => $settings->terms,
            'legal' => (object) ($settings->legal ?? []),
            'leads_see_profit' => $settings->leads_see_profit,
            'uses_stock' => $settings->uses_stock,
            'remind_clients' => $settings->remind_clients,
            'locked_until' => $settings->locked_until?->toDateString(),
        ];
    }

    /**
     * Each client with its registered details and what it owes.
     *
     * @return list<array<string, mixed>>
     */
    public function clients(): array
    {
        /** @var Collection<int, ErpDocument> $owed */
        $owed = ErpDocument::query()
            ->where('type', 'statement')
            ->where('status', DocumentStatus::Issued->value)
            ->whereColumn('paid_total', '<', 'total')
            ->get(['id', 'company_id', 'client_id', 'total', 'paid_total', 'due_on']);
        $today = $this->calendar->today()->toDateString();
        $left = fn ($documents) => Money::sum($documents->map(fn (ErpDocument $d) => Money::minus($d->total, $d->paid_total)));

        return array_values(Client::query()->orderByRaw('archived_at IS NOT NULL')->orderBy('name')->get()->map(function (Client $client) use ($owed, $today, $left) {
            $mine = $owed->where('client_id', $client->id);

            return [
                ...$this->client($client),
                'outstanding' => $left($mine),
                'overdue' => $left($mine->filter(fn (ErpDocument $d) => $d->due_on !== null && $d->due_on->toDateString() < $today)),
            ];
        })->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function client(Client $client): array
    {
        return [
            'id' => $client->id,
            'name' => $client->name,
            'contact_name' => $client->contact_name,
            'contact_email' => $client->contact_email,
            'legal' => (object) ($client->legal ?? []),
            'payment_days' => $client->payment_days,
            'archived' => $client->isArchived(),
        ];
    }

    /**
     * Both sides as kept when it was issued, or as they are now.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>|null}
     */
    private function sides(ErpDocument $document): array
    {
        if ($document->seller) {
            return [$document->seller, $document->buyer];
        }

        $settings = $this->erp->settings();
        $company = $document->company()->first();

        return [
            ['name' => $company?->name, 'tax_registered' => $settings->tax_registered, 'legal' => $settings->legal],
            $document->client ? ['name' => $document->client->name, 'contact_name' => $document->client->contact_name, 'contact_email' => $document->client->contact_email, 'legal' => $document->client->legal] : null,
        ];
    }

    /**
     * "12.5000" as "12.5".
     */
    private function trim(string $quantity): string
    {
        return str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity;
    }
}
