<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Models\DocumentLine;
use App\Domain\Erp\Models\ErpDocument;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Starts a new draft from another document: a changed quote, or a
 * statement for a quote the client accepted. Lines come over as plain
 * lines; the hours on the original stay with it.
 */
class CopyDocument
{
    public function __construct(private SaveDocument $save) {}

    public function handle(ErpDocument $from, User $actor, ?DocumentType $type = null): ErpDocument
    {
        $type ??= $from->type;

        if ($type !== $from->type && ! ($from->isQuote() && $from->status === DocumentStatus::Accepted)) {
            throw ValidationException::withMessages(['document' => __('erp.errors.quote_not_accepted')]);
        }

        $client = $from->client()->first();
        $copy = $this->save->create($type, $actor, [
            'source_id' => $from->id,
            'lead_id' => $type === DocumentType::Quote ? $from->lead_id : null,
            'client_id' => $client && ! $client->isArchived() ? $client->id : null,
            'project_id' => $from->project_id,
            'title' => $from->title,
            'language' => $from->language,
            'discount_percent' => $from->discount_percent,
            'notes' => $from->notes,
            'terms' => $from->terms,
            'lines' => $from->lines()->get()->map(fn (DocumentLine $line) => [
                'item_id' => $line->item_id,
                'project_id' => $line->project_id,
                'description' => $line->description,
                'unit' => $line->unit,
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price,
                'tax_rate' => $line->tax_rate,
            ])->all(),
        ]);

        return $copy;
    }
}
