<?php

namespace App\Domain\Assets\Queries;

use App\Domain\Assets\Models\AssetCustody;
use App\Domain\Assets\Models\CompanyAsset;
use App\Domain\Companies\Support\Staff;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What the company owns and who has it, for the web app and the API.
 */
class AssetPresenter
{
    /** @var list<int>|null */
    private ?array $staffIds = null;

    public function __construct(private CompanyCalendar $calendar, private Staff $staff) {}

    /**
     * What this person has now.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(User $user): array
    {
        return array_values(CompanyAsset::query()->whereHas('current', fn ($q) => $q->where('user_id', $user->id))->with('current.user')->orderBy('name')->get()
            ->map(fn (CompanyAsset $asset) => $this->row($asset))->all());
    }

    /**
     * @param  'held'|'free'|'overdue'|'retired'|null  $state
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function list(?string $state = null, ?string $search = null): LengthAwarePaginator
    {
        $today = $this->calendar->today()->toDateString();
        $query = CompanyAsset::query()->with('current.user')
            ->when($state !== 'retired', fn ($q) => $q->whereNull('retired_at'), fn ($q) => $q->whereNotNull('retired_at'))
            ->when($state === 'held', fn ($q) => $q->whereHas('current'))
            ->when($state === 'free', fn ($q) => $q->whereDoesntHave('current'))
            ->when($state === 'overdue', fn ($q) => $q->whereHas('current', fn ($q) => $q->whereDate('due_on', '<', $today)))
            ->when($search, fn ($q) => $this->matching($q, '%'.addcslashes((string) $search, '%_\\').'%'));
        $page = $query->orderBy('name')->orderBy('id')->paginate(25)->withQueryString();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (CompanyAsset $asset) => $this->row($asset));

        return $rows;
    }

    /**
     * With everyone who has had it, newest first.
     *
     * @return array<string, mixed>
     */
    public function asset(CompanyAsset $asset): array
    {
        $asset->load('current.user');

        return [
            ...$this->row($asset),
            'history' => $asset->custodies()->with('user')->orderByDesc('given_on')->orderByDesc('id')->get()->map(fn (AssetCustody $c) => $this->custody($c))->all(),
        ];
    }

    /**
     * @return list<string>
     */
    public function categories(): array
    {
        return array_values(CompanyAsset::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->map(fn ($c) => (string) $c)->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function row(CompanyAsset $asset): array
    {
        return [
            ...$asset->only(['id', 'name', 'category', 'serial', 'note']),
            'retired' => $asset->retired_at !== null,
            'holder' => $asset->current ? $this->custody($asset->current) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function custody(AssetCustody $custody): array
    {
        $this->staffIds ??= array_values($this->staff->members()->pluck('user_id')->map(fn ($id) => (int) $id)->all());

        return [
            'id' => $custody->id,
            'person' => $custody->user?->only(['id', 'name', 'avatar_url']),
            'name' => $custody->user->name ?? $custody->person_name,
            // They no longer work here, and it's still with them.
            'left' => $custody->returned_on === null && ! in_array((int) $custody->user_id, $this->staffIds, true),
            'given_on' => $custody->given_on->toDateString(),
            'due_on' => $custody->due_on?->toDateString(),
            'overdue' => $custody->returned_on === null && $custody->due_on !== null && $custody->due_on->toDateString() < $this->calendar->today()->toDateString(),
            'given_note' => $custody->given_note,
            'confirmed_at' => $custody->confirmed_at?->toIso8601String(),
            'returned_on' => $custody->returned_on?->toDateString(),
            'returned_note' => $custody->returned_note,
        ];
    }

    /**
     * @param  Builder<CompanyAsset>  $query
     */
    private function matching(Builder $query, string $like): void
    {
        $query->where(fn ($q) => $q->whereLike('name', $like)->orWhereLike('serial', $like)->orWhereLike('category', $like)
            ->orWhereHas('current', fn ($q) => $q->whereLike('person_name', $like)));
    }
}
