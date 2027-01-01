<?php

namespace App\Domain\Market\Queries;

use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Models\MarketProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What anyone sees of the marketplace: open projects and the people who
 * offer their work. Looks across companies on purpose, and gives nothing
 * of a company but its name, logo and rating.
 */
class MarketListings
{
    public function __construct(private Reputation $reputation) {}

    /**
     * @param  array{q?: string|null, specialty?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function projects(array $filters): LengthAwarePaginator
    {
        $page = $this->matching(MarketProject::withoutGlobalScope(CompanyScope::class)->listed()->takingOffers(), $filters, ['title', 'description', 'skills'])
            ->with('company')->withCount(['offers' => fn ($q) => $q->withoutGlobalScope(CompanyScope::class)])
            ->latest('id')->paginate(15)->withQueryString();
        $companies = $this->reputation->companies(collect($page->items())->pluck('company_id')->all());

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (MarketProject $project) => $this->project($project, $companies[$project->company_id]));

        return $rows;
    }

    /**
     * @param  array{rating: float|null, reviews: int, done: int}|null  $reputation  the company's
     * @return array<string, mixed>
     */
    public function project(MarketProject $project, ?array $reputation = null): array
    {
        return [
            ...$project->only(['id', 'title', 'description', 'skills', 'budget_min', 'budget_max', 'currency', 'days']),
            'specialty' => $project->specialty->value,
            'closes_on' => $project->closes_on->toDateString(),
            'takes_offers' => $project->takesOffers(),
            'offers' => (int) $project->getAttribute('offers_count'),
            'posted_on' => $project->created_at?->toDateString(),
            'company' => [
                'name' => $project->company?->name, 'logo_url' => $project->company?->logo_url,
                ...($reputation ?? $this->reputation->companies([$project->company_id])[$project->company_id]),
            ],
        ];
    }

    /**
     * Those free for work first.
     *
     * @param  array{q?: string|null, specialty?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function people(array $filters): LengthAwarePaginator
    {
        $page = $this->matching(FreelancerProfile::query()->listed(), $filters, ['headline', 'bio', 'skills'])
            ->with('user')->orderByDesc('available')->orderByRaw('verified_at IS NULL')->latest('id')->paginate(18)->withQueryString();
        $ratings = $this->reputation->freelancers(collect($page->items())->pluck('user_id')->all());

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (FreelancerProfile $profile) => $this->person($profile, $ratings[$profile->user_id]));

        return $rows;
    }

    /**
     * @param  array{rating: float|null, reviews: int, done: int}|null  $reputation
     * @return array<string, mixed>
     */
    public function person(FreelancerProfile $profile, ?array $reputation = null): array
    {
        return [
            ...$profile->only(['id', 'slug', 'headline', 'skills', 'bio', 'city', 'available']),
            'name' => $profile->user->name,
            'avatar_url' => $profile->user->avatar_url,
            'specialty' => $profile->specialty->value,
            'verified' => $profile->verify_status === 'approved',
            'since' => $profile->created_at?->toDateString(),
            ...($reputation ?? $this->reputation->freelancers([$profile->user_id])[$profile->user_id]),
        ];
    }

    /**
     * @template TModel of MarketProject|FreelancerProfile
     *
     * @param  Builder<TModel>  $query
     * @param  array{q?: string|null, specialty?: string|null}  $filters
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    private function matching(Builder $query, array $filters, array $columns): Builder
    {
        foreach (array_slice(preg_split('/\s+/u', trim($filters['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $word) {
            $query->whereAny($columns, 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        return $query->when($filters['specialty'] ?? null, fn ($q, $specialty) => $q->where('specialty', $specialty));
    }
}
