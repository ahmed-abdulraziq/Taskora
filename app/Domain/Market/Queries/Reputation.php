<?php

namespace App\Domain\Market\Queries;

use App\Domain\Companies\Support\CompanyScope;
use App\Domain\Market\Enums\AgreementStatus;
use App\Domain\Market\Enums\MarketSide;
use App\Domain\Market\Models\MarketAgreement;
use App\Domain\Market\Models\MarketReview;

/**
 * How companies and freelancers were rated by those who worked with
 * them: public, and counted over every company.
 */
class Reputation
{
    /**
     * Each freelancer's rating, count of reviews and finished work.
     *
     * @param  array<int>  $ids
     * @return array<int, array{rating: float|null, reviews: int, done: int}>
     */
    public function freelancers(array $ids): array
    {
        return $this->of('freelancer_id', 'user_id', MarketSide::Company, $ids);
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, array{rating: float|null, reviews: int, done: int}>
     */
    public function companies(array $ids): array
    {
        return $this->of('company_id', 'company_id', MarketSide::Freelancer, $ids);
    }

    /**
     * What companies said about a freelancer, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function reviewsOf(int $userId): array
    {
        return array_values(MarketReview::withoutGlobalScope(CompanyScope::class)->shown()
            ->where('freelancer_id', $userId)->where('side', MarketSide::Company)
            ->with('company')->latest('id')->limit(50)->get()
            ->map(fn (MarketReview $review) => [
                'id' => $review->id,
                'rating' => $review->rating,
                'body' => $review->body,
                'from' => $review->company?->name,
                'created_at' => $review->created_at?->toIso8601String(),
            ])->all());
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, array{rating: float|null, reviews: int, done: int}>
     */
    private function of(string $reviewed, string $worked, MarketSide $by, array $ids): array
    {
        $ids = array_values(array_unique($ids));
        $found = array_fill_keys($ids, ['rating' => null, 'reviews' => 0, 'done' => 0]);

        $reviews = MarketReview::withoutGlobalScope(CompanyScope::class)->shown()->whereIn($reviewed, $ids)->where('side', $by)
            ->select($reviewed)->selectRaw('AVG(rating) as rating, COUNT(*) as n')->groupBy($reviewed)->toBase()->get();

        foreach ($reviews as $row) {
            $found[(int) $row->{$reviewed}] = [...$found[(int) $row->{$reviewed}], 'rating' => round((float) $row->rating, 1), 'reviews' => (int) $row->n];
        }

        $done = MarketAgreement::withoutGlobalScope(CompanyScope::class)->whereIn($worked, $ids)->where('status', AgreementStatus::Completed)
            ->select($worked)->selectRaw('COUNT(*) as n')->groupBy($worked)->toBase()->get();

        foreach ($done as $row) {
            $found[(int) $row->{$worked}] = [...$found[(int) $row->{$worked}], 'done' => (int) $row->n];
        }

        return $found;
    }
}
