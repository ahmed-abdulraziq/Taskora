<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Performance\Queries\PerformanceAudience;
use App\Domain\Performance\Queries\PerformanceReport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Performance\PerformanceController as Web;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What someone finished each week or month, next to their own earlier ones.
 */
class PerformanceController extends Controller
{
    /**
     * The people whose performance you see: yourself, those who report to
     * you, and everyone for the Owner.
     */
    public function index(Request $request, PerformanceAudience $audience): JsonResponse
    {
        return response()->json(['data' => $audience->people($request->user())->map(fn (Membership $m) => $m->user->only(['id', 'name', 'avatar_url']))->all()]);
    }

    public function show(Request $request, User $user, CurrentCompany $current, PerformanceAudience $audience, PerformanceReport $report): JsonResponse
    {
        $company = $current->get();
        $member = $audience->memberFor($request->user(), $user->id);
        abort_if($member === null || $company === null, 404);
        $data = $request->validate(Web::rules());

        return response()->json(['data' => $report->for($company, $member, $request->user(), $data['by'] ?? 'month', $data['at'] ?? null)]);
    }
}
