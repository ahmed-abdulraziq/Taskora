<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Clients\Models\Client;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Enums\LineKind;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\DocumentLine;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Support\DocumentTotals;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\Money;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates, changes and deletes drafts. Nothing here touches a document
 * once it's issued.
 */
class SaveDocument
{
    public const MAX_LINES = 200;

    public function __construct(private Erp $erp) {}

    /**
     * @param  array<string, mixed>  $data  client_id, project_id, title, language, dates, discount_percent, notes, terms, lines
     */
    public function create(DocumentType $type, User $actor, array $data): ErpDocument
    {
        return DB::transaction(function () use ($type, $actor, $data) {
            $settings = $this->erp->settings();
            $document = new ErpDocument([
                'type' => $type,
                'status' => DocumentStatus::Draft,
                'currency' => $settings->currency,
                'terms' => $settings->terms,
                'language' => app()->getLocale() === 'en' ? 'en' : 'ar',
                'source_id' => $data['source_id'] ?? null,
                'lead_id' => $data['lead_id'] ?? null,
                'created_by' => $actor->id,
            ]);

            return $this->write($document, $data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ErpDocument $document, array $data): ErpDocument
    {
        return DB::transaction(fn () => $this->write($this->lockDraft($document), $data));
    }

    public function delete(ErpDocument $document): void
    {
        // Its lines go with it, which frees the hours and expenses on them.
        DB::transaction(fn () => $this->lockDraft($document)->delete());
    }

    /**
     * Adds up the lines again, after they changed.
     */
    public function retotal(ErpDocument $document): ErpDocument
    {
        $lines = $document->lines()->get()->map(fn (DocumentLine $line) => [
            'quantity' => $line->quantity,
            'unit_price' => $line->unit_price,
            'tax_rate' => $line->tax_rate,
        ])->all();
        $document->forceFill(DocumentTotals::of($lines, $document->discount_percent))->save();

        return $document;
    }

    private function lockDraft(ErpDocument $document): ErpDocument
    {
        $locked = ErpDocument::query()->lockForUpdate()->findOrFail($document->id);

        if (! $locked->isDraft()) {
            throw ValidationException::withMessages(['document' => __('erp.errors.issued_is_final')]);
        }

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(ErpDocument $document, array $data): ErpDocument
    {
        $this->checkClientAndProject($document, $data);
        $document->fill(array_intersect_key($data, array_flip([
            'client_id', 'project_id', 'title', 'language', 'issued_on', 'due_on', 'period_from', 'period_to', 'discount_percent', 'notes', 'terms',
        ])));
        $document->discount_percent = Money::round($document->discount_percent ?? 0);
        $document->save();

        if (array_key_exists('lines', $data)) {
            $this->writeLines($document, array_values((array) $data['lines']));
        }

        return $this->retotal($document);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function writeLines(ErpDocument $document, array $lines): void
    {
        /** @var Collection<int, DocumentLine> $existing */
        $existing = $document->lines()->get()->keyBy('id');
        $items = CatalogItem::query()->whereKey(array_filter(array_column($lines, 'item_id')))->pluck('id')->flip();
        $projects = Project::query()->whereKey(array_filter(array_column($lines, 'project_id')))->pluck('id')->flip();
        $settings = $this->erp->settings();
        $kept = [];

        foreach ($lines as $i => $input) {
            $line = $existing->get((int) ($input['id'] ?? 0)) ?? new DocumentLine(['kind' => LineKind::Item]);

            foreach (['item_id' => $items, 'project_id' => $projects] as $column => $known) {
                if (! empty($input[$column]) && ! $known->has((int) $input[$column])) {
                    throw ValidationException::withMessages(["lines.{$i}.{$column}" => __('erp.errors.unknown_target')]);
                }
            }

            $line->fill([
                'company_id' => $document->company_id,
                'document_id' => $document->id,
                'position' => $i,
                'description' => trim((string) $input['description']),
                'unit' => $input['unit'] ?? null,
                'unit_price' => Money::round($input['unit_price']),
                // A company that isn't registered for tax can't charge it.
                'tax_rate' => $settings->tax_registered ? Money::round($input['tax_rate'] ?? $settings->tax_rate) : '0.00',
            ]);

            // Billed hours and expenses keep the quantity and project they
            // came with: those are what they are linked to.
            if ($line->kind === LineKind::Item) {
                $line->fill([
                    'item_id' => $input['item_id'] ?? null,
                    'project_id' => $input['project_id'] ?? null,
                    'quantity' => Money::round($input['quantity'], 4),
                ]);
            }

            $line->net = Money::times($line->quantity, $line->unit_price);
            $line->save();
            $kept[] = $line->id;
        }

        $gone = $existing->keys()->diff($kept)->all();

        if ($gone !== []) {
            Expense::query()->whereIn('line_id', $gone)->update(['line_id' => null]);
            DocumentLine::query()->whereKey($gone)->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function checkClientAndProject(ErpDocument $document, array $data): void
    {
        $clientId = $data['client_id'] ?? $document->client_id;
        $projectId = $data['project_id'] ?? null;

        if ($clientId !== null && $clientId !== $document->client_id) {
            if (! Client::query()->whereKey($clientId)->whereNull('archived_at')->exists()) {
                throw ValidationException::withMessages(['client_id' => __('clients.errors.unavailable')]);
            }

            if ($document->exists && $document->lines()->where('kind', '!=', LineKind::Item->value)->exists()) {
                throw ValidationException::withMessages(['client_id' => __('erp.errors.client_fixed')]);
            }
        }

        if ($projectId !== null && ! Project::query()->whereKey($projectId)->exists()) {
            throw ValidationException::withMessages(['project_id' => __('erp.errors.unknown_target')]);
        }
    }
}
