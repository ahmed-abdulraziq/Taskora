<?php

namespace App\Http\Controllers\Performance;

use App\Domain\Companies\Models\Company;
use App\Domain\Performance\Actions\ManageReview;
use App\Domain\Performance\Models\PerformanceReview;
use App\Domain\Performance\Queries\ReviewPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Performance\ReviewRules;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A manager's reviews of whoever reports to them.
 */
class ReviewController extends Controller
{
    public function __construct(private ManageReview $manage, private ReviewPresenter $present) {}

    public function store(Request $request, Company $company, User $user): RedirectResponse
    {
        $member = $this->present->reviewable($request->user(), $user->id) ?? abort(404);
        $review = $this->manage->start($company, $member, $request->user(), $request->validate(ReviewRules::months()));

        return redirect()->route('reviews.show', ['company' => $company, 'performanceReview' => $review->id]);
    }

    public function show(Request $request, Company $company, PerformanceReview $performanceReview): Response
    {
        abort_unless($this->present->canSee($request->user(), $performanceReview), 403);

        return Inertia::render('performance/review', ['review' => $this->present->review($company, $request->user(), $performanceReview)]);
    }

    public function update(Request $request, Company $company, PerformanceReview $performanceReview): RedirectResponse
    {
        $this->writing($request, $performanceReview);
        $this->manage->write($performanceReview, $request->validate(ReviewRules::words()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('reviews.saved')]);

        return back();
    }

    /**
     * Saves what's written, and shares it.
     */
    public function share(Request $request, Company $company, PerformanceReview $performanceReview): RedirectResponse
    {
        $this->writing($request, $performanceReview);
        $member = $this->present->reviewable($request->user(), $performanceReview->user_id) ?? abort(403);
        $this->manage->write($performanceReview, $request->validate(ReviewRules::words()));
        $this->manage->share($company, $performanceReview, $member);

        return back();
    }

    public function takeBack(Request $request, Company $company, PerformanceReview $performanceReview): RedirectResponse
    {
        $this->writing($request, $performanceReview);
        $this->manage->takeBack($performanceReview);

        return back();
    }

    public function acknowledge(Request $request, Company $company, PerformanceReview $performanceReview): RedirectResponse
    {
        abort_unless($performanceReview->user_id === $request->user()->id && $this->present->canSee($request->user(), $performanceReview), 403);
        $this->manage->acknowledge($company, $performanceReview, $request->validate(ReviewRules::reply())['reply'] ?? null);

        return back();
    }

    public function destroy(Request $request, Company $company, PerformanceReview $performanceReview): RedirectResponse
    {
        $this->writing($request, $performanceReview);
        $this->manage->delete($performanceReview);

        return redirect()->route('performance.show', ['company' => $company, 'user' => $performanceReview->user_id]);
    }

    private function writing(Request $request, PerformanceReview $review): void
    {
        abort_unless($this->present->canWrite($request->user(), $review), 403);
    }
}
