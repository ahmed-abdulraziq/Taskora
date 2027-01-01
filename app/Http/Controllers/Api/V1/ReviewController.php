<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Performance\Actions\ManageReview;
use App\Domain\Performance\Models\PerformanceReview;
use App\Domain\Performance\Queries\PerformanceAudience;
use App\Domain\Performance\Queries\ReviewPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Performance\ReviewRules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * A manager's reviews of whoever reports to them.
 */
class ReviewController extends Controller
{
    public function __construct(private CurrentCompany $current, private ManageReview $manage, private ReviewPresenter $present) {}

    public function index(Request $request, User $user, PerformanceAudience $audience): JsonResponse
    {
        abort_if($audience->memberFor($request->user(), $user->id) === null, 404);

        return response()->json(['data' => $this->present->of($request->user(), $user->id)]);
    }

    public function store(Request $request, User $user): JsonResponse
    {
        $member = $this->present->reviewable($request->user(), $user->id) ?? abort(404);

        return $this->one($request, $this->manage->start($this->company(), $member, $request->user(), $request->validate(ReviewRules::months())), 201);
    }

    public function show(Request $request, PerformanceReview $performanceReview): JsonResponse
    {
        abort_unless($this->present->canSee($request->user(), $performanceReview), 403);

        return $this->one($request, $performanceReview);
    }

    public function update(Request $request, PerformanceReview $performanceReview): JsonResponse
    {
        $this->writing($request, $performanceReview);

        return $this->one($request, $this->manage->write($performanceReview, $request->validate(ReviewRules::words())));
    }

    public function share(Request $request, PerformanceReview $performanceReview): JsonResponse
    {
        $this->writing($request, $performanceReview);
        $member = $this->present->reviewable($request->user(), $performanceReview->user_id) ?? abort(403);

        return $this->one($request, $this->manage->share($this->company(), $performanceReview, $member));
    }

    public function takeBack(Request $request, PerformanceReview $performanceReview): JsonResponse
    {
        $this->writing($request, $performanceReview);

        return $this->one($request, $this->manage->takeBack($performanceReview));
    }

    public function acknowledge(Request $request, PerformanceReview $performanceReview): JsonResponse
    {
        abort_unless($performanceReview->user_id === $request->user()->id && $this->present->canSee($request->user(), $performanceReview), 403);

        return $this->one($request, $this->manage->acknowledge($this->company(), $performanceReview, $request->validate(ReviewRules::reply())['reply'] ?? null));
    }

    public function destroy(Request $request, PerformanceReview $performanceReview): Response
    {
        $this->writing($request, $performanceReview);
        $this->manage->delete($performanceReview);

        return response()->noContent();
    }

    private function writing(Request $request, PerformanceReview $review): void
    {
        abort_unless($this->present->canWrite($request->user(), $review), 403);
    }

    private function one(Request $request, PerformanceReview $review, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->review($this->company(), $request->user(), $review)], $status);
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(404);
    }
}
