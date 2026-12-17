<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reports\Queries\DashboardStats;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    /**
     * The dashboard cards in one call: overall tasks, project track and
     * project progress.
     */
    public function __invoke(Request $request, DashboardStats $stats): JsonResponse
    {
        $data = $request->validate([
            'project_id' => ['nullable', 'integer'],
            'months' => ['nullable', 'integer', Rule::in(DashboardStats::PERIODS)],
        ]);

        return response()->json(['data' => $stats->for(
            $request->user(),
            isset($data['project_id']) ? (int) $data['project_id'] : null,
            (int) ($data['months'] ?? 6),
        )]);
    }
}
