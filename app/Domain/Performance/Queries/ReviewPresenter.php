<?php

namespace App\Domain\Performance\Queries;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Performance\Models\PerformanceReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who reads a review, and what they see, for the web app and the API.
 *
 * - A draft: only whoever writes it.
 * - Shared: whoever sees its person's performance page (themselves, their
 *   manager now and the Owner), and whoever wrote it while they still can.
 */
class ReviewPresenter
{
    public function __construct(private PerformanceAudience $audience, private PerformanceReport $report) {}

    /**
     * Their membership when the viewer may review them: nobody reviews
     * themself.
     */
    public function reviewable(User $viewer, int $userId): ?Membership
    {
        return $viewer->id === $userId ? null : $this->audience->memberFor($viewer, $userId);
    }

    public function canSee(User $viewer, PerformanceReview $review): bool
    {
        return $this->audience->memberFor($viewer, $review->user_id) !== null && ($review->shared_at !== null || $review->reviewer_id === $viewer->id);
    }

    /**
     * Whoever wrote it, while its person still reports to them.
     */
    public function canWrite(User $viewer, PerformanceReview $review): bool
    {
        return $review->reviewer_id === $viewer->id && $this->reviewable($viewer, $review->user_id) !== null;
    }

    /**
     * Someone's reviews, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function of(User $viewer, int $userId): array
    {
        return array_values(PerformanceReview::query()->where('user_id', $userId)
            ->where(fn (Builder $q) => $q->whereNotNull('shared_at')->orWhere('reviewer_id', $viewer->id))
            ->with('reviewer')->orderByDesc('to_month')->orderByDesc('id')->get()
            ->map(fn (PerformanceReview $review) => $this->summary($review))->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function review(Company $company, User $viewer, PerformanceReview $review): array
    {
        $review->load(['user', 'reviewer']);
        $member = $this->audience->memberFor($viewer, $review->user_id);
        $writes = $this->canWrite($viewer, $review);

        return [
            ...$this->summary($review),
            'person' => $review->user->only(['id', 'name', 'avatar_url']),
            'strengths' => $review->strengths,
            'improve' => $review->improve,
            'goals' => $review->goals,
            'reply' => $review->reply,
            // Still moving while it's a draft.
            'numbers' => $review->numbers ?? ($member ? $this->report->between($company, $member, $review->from_month, $review->to_month) : null),
            'can' => [
                'write' => $writes && $review->shared_at === null,
                'take_back' => $writes && $review->shared_at !== null && $review->acknowledged_at === null,
                'acknowledge' => $review->user_id === $viewer->id && $member !== null && $review->shared_at !== null && $review->acknowledged_at === null,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(PerformanceReview $review): array
    {
        return [
            'id' => $review->id,
            'from' => $review->from_month->format('Y-m'),
            'to' => $review->to_month->format('Y-m'),
            'reviewer' => $review->reviewer->name ?? $review->reviewer_name,
            'level' => $review->level?->value,
            'shared_at' => $review->shared_at?->toIso8601String(),
            'acknowledged_at' => $review->acknowledged_at?->toIso8601String(),
        ];
    }
}
