<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Models\ErpDocument;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Quotes or statements, newest first, with the page's filters.
 */
class DocumentList
{
    public function __construct(private ErpPresenter $present) {}

    /**
     * @param  array{status?: string|null, client_id?: int|null, search?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(DocumentType $type, array $filters): LengthAwarePaginator
    {
        $page = ErpDocument::query()
            ->where('type', $type->value)
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['client_id'] ?? null, fn ($q, $id) => $q->where('client_id', $id))
            ->when($filters['search'] ?? null, function ($q, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($q) => $q->where('number', 'like', $like)
                    ->orWhere('title', 'like', $like)
                    ->orWhereHas('client', fn ($q) => $q->where('name', 'like', $like)));
            })
            ->with(['client:id,company_id,name', 'project:id,company_id,key,name'])
            // Drafts, which have no number yet, come first.
            ->orderByRaw('sequence IS NOT NULL')->orderByDesc('sequence')->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (ErpDocument $document) => $this->present->document($document));

        return $rows;
    }
}
