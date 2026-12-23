<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Models\ErpDocument;

/**
 * Where a document opens: for the company's people, and for the client,
 * who has no account and comes with the document's token.
 */
class DocumentLinks
{
    public static function client(ErpDocument $document): ?string
    {
        return $document->token !== null && $document->status !== DocumentStatus::Void
            ? route('erp.shared.show', ['token' => $document->token])
            : null;
    }

    public static function internal(string $companySlug, ErpDocument $document): string
    {
        return route('erp.documents.show', ['company' => $companySlug, 'document' => $document->id]);
    }
}
