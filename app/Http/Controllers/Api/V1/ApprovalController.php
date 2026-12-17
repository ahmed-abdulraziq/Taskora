<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\TimeTracking\Actions\ReopenTimesheet;
use App\Domain\TimeTracking\Actions\ReviewTimesheet;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Queries\ApprovalQueue;
use App\Domain\TimeTracking\Support\Approvers;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TimesheetResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ApprovalController extends Controller
{
    public function index(Request $request, ApprovalQueue $queue, Approvers $approvers): JsonResponse
    {
        $user = $request->user();
        abort_unless($approvers->reviewsAnyone($user), 403);

        return response()->json(['data' => [
            'pending' => TimesheetResource::collection($queue->pending($user))->resolve(),
            'recent' => TimesheetResource::collection($queue->recent($user))->resolve(),
        ]]);
    }

    public function approve(Request $request, Timesheet $timesheet, ReviewTimesheet $review): TimesheetResource
    {
        Gate::authorize('review', $timesheet);

        return new TimesheetResource($review->approve($request->user(), $timesheet));
    }

    public function reject(Request $request, Timesheet $timesheet, ReviewTimesheet $review): TimesheetResource
    {
        Gate::authorize('review', $timesheet);

        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return new TimesheetResource($review->reject($request->user(), $timesheet, $data['note']));
    }

    public function reopen(Request $request, Timesheet $timesheet, ReopenTimesheet $reopen): TimesheetResource
    {
        Gate::authorize('reopen', $timesheet);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return new TimesheetResource($reopen->handle($request->user(), $timesheet, $data['reason'] ?? null));
    }
}
