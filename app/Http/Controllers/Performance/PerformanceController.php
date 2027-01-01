<?php

namespace App\Http\Controllers\Performance;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Performance\Queries\PerformanceAudience;
use App\Domain\Performance\Queries\PerformanceReport;
use App\Domain\Performance\Queries\ReviewPresenter;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Someone's performance page: their own, or of whoever reports to them.
 */
class PerformanceController extends Controller
{
    public function show(Request $request, Company $company, PerformanceAudience $audience, PerformanceReport $report, ReviewPresenter $reviews, ?User $user = null): Response
    {
        $viewer = $request->user();
        $userId = $user->id ?? $viewer->id;
        $member = $audience->memberFor($viewer, $userId);
        abort_if($member === null, $userId === $viewer->id ? 403 : 404);
        $data = $request->validate(self::rules());

        return Inertia::render('performance/show', [
            'person' => $member->user->only(['id', 'name', 'avatar_url']),
            'people' => $audience->people($viewer)->map(fn (Membership $m) => $m->user->only(['id', 'name', 'avatar_url']))->all(),
            'report' => $report->for($company, $member, $viewer, $data['by'] ?? 'month', $data['at'] ?? null),
            'reviews' => $reviews->of($viewer, $userId),
            'can_review' => $reviews->reviewable($viewer, $userId) !== null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return ['by' => ['nullable', 'in:week,month'], 'at' => ['nullable', 'date_format:Y-m-d']];
    }
}
