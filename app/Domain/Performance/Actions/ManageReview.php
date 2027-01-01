<?php

namespace App\Domain\Performance\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Performance\Models\PerformanceReview;
use App\Domain\Performance\Notifications\ReviewAcknowledged;
use App\Domain\Performance\Notifications\ReviewShared;
use App\Domain\Performance\Queries\PerformanceReport;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * A review's life: started for some months, written, shared with its
 * person and answered. Its words and numbers stay as they were shared.
 */
class ManageReview
{
    public const MAX_MONTHS = 12;

    public function __construct(private PerformanceReport $report, private CompanyCalendar $calendar) {}

    /**
     * @param  array<string, mixed>  $data  validated by ReviewRules::months()
     */
    public function start(Company $company, Membership $member, User $reviewer, array $data): PerformanceReview
    {
        $from = $this->calendar->date($data['from'].'-01');
        $to = $this->calendar->date($data['to'].'-01');

        if ($to->lessThan($from) || $from->addMonthsNoOverflow(self::MAX_MONTHS)->lessThanOrEqualTo($to)) {
            throw ValidationException::withMessages(['to' => __('reviews.errors.months', ['max' => self::MAX_MONTHS])]);
        }

        if ($to->toDateString() > $this->calendar->today()->toDateString()) {
            throw ValidationException::withMessages(['to' => __('reviews.errors.future')]);
        }

        return PerformanceReview::query()->create([
            'company_id' => $company->id,
            'user_id' => $member->user_id,
            'reviewer_id' => $reviewer->id,
            'reviewer_name' => $reviewer->name,
            'from_month' => $from->toDateString(),
            'to_month' => $to->toDateString(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data  validated by ReviewRules::words()
     */
    public function write(PerformanceReview $review, array $data): PerformanceReview
    {
        $this->draft($review);
        $review->fill([
            'level' => $data['level'] ?? null,
            'strengths' => $data['strengths'] ?? null,
            'improve' => $data['improve'] ?? null,
            'goals' => $data['goals'] ?? null,
        ])->save();

        return $review;
    }

    public function share(Company $company, PerformanceReview $review, Membership $member): PerformanceReview
    {
        $this->draft($review);

        if (! $review->strengths && ! $review->improve && ! $review->goals) {
            throw ValidationException::withMessages(['review' => __('reviews.errors.empty')]);
        }

        $review->fill(['numbers' => $this->report->between($company, $member, $review->from_month, $review->to_month), 'shared_at' => now()])->save();
        $review->user->notify((new ReviewShared($review->id, $review->reviewer_name, $company->slug))->locale($review->user->locale ?? $company->locale));

        return $review;
    }

    /**
     * Back to a draft to fix something, until its person has answered.
     */
    public function takeBack(PerformanceReview $review): PerformanceReview
    {
        if (! $review->shared_at || $review->acknowledged_at) {
            throw ValidationException::withMessages(['review' => __('reviews.errors.answered')]);
        }

        $review->fill(['shared_at' => null, 'numbers' => null])->save();

        return $review;
    }

    /**
     * Its person read it, with their own words if they have any.
     */
    public function acknowledge(Company $company, PerformanceReview $review, ?string $reply): PerformanceReview
    {
        if (! $review->shared_at || $review->acknowledged_at) {
            throw ValidationException::withMessages(['review' => __('reviews.errors.answered')]);
        }

        $review->fill(['reply' => $reply, 'acknowledged_at' => now()])->save();
        $review->reviewer?->notify((new ReviewAcknowledged($review->id, $review->user->name, $company->slug))->locale($review->reviewer->locale ?? $company->locale));

        return $review;
    }

    /**
     * Only a draft: what was shared stays.
     */
    public function delete(PerformanceReview $review): void
    {
        $this->draft($review);
        $review->delete();
    }

    private function draft(PerformanceReview $review): void
    {
        if ($review->shared_at) {
            throw ValidationException::withMessages(['review' => __('reviews.errors.shared')]);
        }
    }
}
