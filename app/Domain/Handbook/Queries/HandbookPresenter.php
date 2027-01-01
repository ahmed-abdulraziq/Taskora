<?php

namespace App\Domain\Handbook\Queries;

use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Handbook\Enums\PageKind;
use App\Domain\Handbook\Models\CompanyPage;
use App\Domain\Handbook\Support\Readers;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * The handbook and announcements, for the web app and the API.
 */
class HandbookPresenter
{
    public function __construct(private Readers $readers) {}

    /**
     * Announcements newest first under the pinned ones; the handbook by
     * section and title.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function list(User $user, PageKind $kind, ?string $search = null): LengthAwarePaginator
    {
        $query = $this->readers->visibleTo($user)->where('kind', $kind)
            ->when($search, fn ($q) => $q->where(fn ($q) => $q->whereLike('title', '%'.addcslashes((string) $search, '%_\\').'%')->orWhereLike('body', '%'.addcslashes((string) $search, '%_\\').'%')))
            ->with(['author', 'department', 'reads' => fn ($q) => $q->where('user_id', $user->id)]);
        $page = ($kind === PageKind::Announcement
            ? $query->orderByDesc('pinned')->orderByRaw('published_at is null desc')->orderByDesc('published_at')->orderByDesc('id')
            : $query->orderByRaw('section is null')->orderBy('section')->orderBy('title')
        )->paginate($kind === PageKind::Announcement ? 20 : 100)->withQueryString();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (CompanyPage $one) => $this->summary($user, $one));

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function page(User $user, CompanyPage $page): array
    {
        $page->load(['author', 'department', 'reads' => fn ($q) => $q->where('user_id', $user->id)]);

        return [...$this->summary($user, $page), 'body' => $page->body];
    }

    /**
     * Who it's for, and when each of them read it.
     *
     * @return list<array<string, mixed>>
     */
    public function readers(CompanyPage $page): array
    {
        $reads = $page->reads()->get()->keyBy('user_id');

        return array_values($this->readers->audience($page)->map(fn (Membership $m) => [
            'person' => $m->user->only(['id', 'name', 'avatar_url']),
            'read_at' => $reads->get($m->user_id)?->read_at->toIso8601String(),
            'confirmed_at' => $reads->get($m->user_id)?->confirmed_at?->toIso8601String(),
        ])->all());
    }

    /**
     * What a page can be set to.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return [
            'departments' => Department::query()->orderBy('name')->get(['id', 'name'])->toArray(),
            'sections' => CompanyPage::query()->whereNotNull('section')->distinct()->orderBy('section')->pluck('section')->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(User $user, CompanyPage $page): array
    {
        $mine = $page->reads->first();

        return [
            'id' => $page->id,
            'kind' => $page->kind->value,
            'title' => $page->title,
            'excerpt' => Str::limit(trim((string) preg_replace('/\s+/', ' ', str_replace(['**', '# ', '#'], '', $page->body))), 180),
            'section' => $page->section,
            'pinned' => $page->pinned,
            'confirm' => $page->confirm,
            'one_department' => $page->one_department,
            'department' => $page->department?->only(['id', 'name']),
            'author' => $page->author?->only(['id', 'name', 'avatar_url']),
            'published_at' => $page->published_at?->toIso8601String(),
            'updated_at' => $page->updated_at?->toIso8601String(),
            // For this person: read, or confirmed when it asks for that.
            'read' => $page->created_by === $user->id || ($mine !== null && (! $page->confirm || $mine->confirmed_at !== null)),
        ];
    }
}
