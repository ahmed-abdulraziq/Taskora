<?php

namespace App\Http\Controllers\Time;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Queries\AccessReviewers;
use App\Domain\Files\Queries\FileBrowser;
use App\Domain\TimeTracking\Actions\ReopenTimesheet;
use App\Domain\TimeTracking\Actions\ReviewTimesheet;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Queries\ApprovalQueue;
use App\Domain\TimeTracking\Queries\WeeklyTimesheet;
use App\Domain\TimeTracking\Support\Approvers;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TimesheetResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Timesheet approval (T-210): the weeks waiting for this reviewer, and
 * the ones they reviewed in the last 30 days, which admins can reopen.
 * File access requests waiting for this user show here too (T-408).
 */
class ApprovalController extends Controller
{
    public function index(Request $request, Company $company, ApprovalQueue $queue, Approvers $approvers, WeeklyTimesheet $sheet, AccessReviewers $reviewers, FileBrowser $browser): Response
    {
        $user = $request->user();
        $accessRequests = $reviewers->pendingFor($user);
        abort_unless($approvers->reviewsAnyone($user) || $accessRequests->isNotEmpty(), 403);

        $open = $request->validate(['timesheet' => ['nullable', 'integer']])['timesheet'] ?? null;

        return Inertia::render('time/approvals', [
            'pending' => TimesheetResource::collection($queue->pending($user))->resolve(),
            'recent' => TimesheetResource::collection($queue->recent($user))->resolve(),
            'canReopen' => $approvers->managesAll(),
            'reviewsTime' => $approvers->reviewsAnyone($user),
            // File access requests waiting for this user (T-408).
            'accessRequests' => $accessRequests->map(fn (AccessRequest $r) => [
                'id' => $r->id,
                'level' => $r->level->value,
                'message' => $r->message,
                'created_at' => $r->created_at?->toIso8601String(),
                'person' => $r->user->only(['id', 'name', 'avatar_url']),
                'item' => $r->subject instanceof Folder
                    ? $browser->folder($r->subject, $user)
                    : ($r->subject instanceof File ? $browser->file($r->subject, $user) : null),
            ])->values()->all(),
            // The week behind one timesheet, when the reviewer opens it.
            'detail' => fn () => $open ? $this->detail((int) $open, $sheet) : null,
        ]);
    }

    public function approve(Request $request, Company $company, Timesheet $timesheet, ReviewTimesheet $review): RedirectResponse
    {
        Gate::authorize('review', $timesheet);

        $review->approve($request->user(), $timesheet);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('time.approved')]);

        return back();
    }

    public function reject(Request $request, Company $company, Timesheet $timesheet, ReviewTimesheet $review): RedirectResponse
    {
        Gate::authorize('review', $timesheet);

        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $review->reject($request->user(), $timesheet, $data['note']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('time.rejected')]);

        return back();
    }

    public function reopen(Request $request, Company $company, Timesheet $timesheet, ReopenTimesheet $reopen): RedirectResponse
    {
        Gate::authorize('reopen', $timesheet);

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $reopen->handle($request->user(), $timesheet, $data['reason'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('time.reopened')]);

        return back();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function detail(int $id, WeeklyTimesheet $sheet): ?array
    {
        $timesheet = Timesheet::query()->find($id);

        if (! $timesheet || Gate::denies('view', $timesheet)) {
            return null;
        }

        $owner = User::query()->findOrFail($timesheet->user_id);

        return [
            'id' => $timesheet->id,
            'user' => $owner->only(['id', 'name', 'avatar_url']),
            ...$sheet->for($owner, $timesheet->week_start->toDateString()),
        ];
    }
}
