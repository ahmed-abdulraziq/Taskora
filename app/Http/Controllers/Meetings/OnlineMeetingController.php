<?php

namespace App\Http\Controllers\Meetings;

use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Actions\LinkOnlineMeeting;
use App\Domain\Meetings\Actions\SyncMeetingAttendance;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Support\OnlineMeetings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A meeting's online side (T-308, T-309, T-503): try making its Teams or
 * Google Meet meeting again, link one already made there, or read its
 * attendance now instead of waiting for the next automatic read.
 */
class OnlineMeetingController extends Controller
{
    /** Reading attendance by hand: once per meeting every five minutes. */
    private const SYNC_EVERY_SECONDS = 300;

    public function retry(Request $request, Company $company, Meeting $meeting, OnlineMeetings $online): RedirectResponse
    {
        Gate::authorize('update', $meeting);

        if (! $meeting->isOnline() || $meeting->isCancelled() || $meeting->join_url) {
            throw ValidationException::withMessages(['meeting' => __('meetings.errors.nothing_to_retry', ['service' => $this->service($meeting)])]);
        }

        $done = $online->retry($meeting);
        $service = ['service' => $this->service($meeting)];

        Inertia::flash('toast', $done
            ? ['type' => 'success', 'message' => __('meetings.online.created', $service)]
            : ['type' => 'error', 'message' => __('meetings.online.still_failing', $service)]);

        return back();
    }

    public function link(Request $request, Company $company, Meeting $meeting, LinkOnlineMeeting $link): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        $data = $request->validate(['join_url' => ['required', 'string', 'url:https', 'max:2048']]);

        $link->handle($meeting, $request->user(), $data['join_url']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('meetings.online.linked', ['service' => $this->service($meeting)])]);

        return back();
    }

    public function sync(Request $request, Company $company, Meeting $meeting, SyncMeetingAttendance $sync): RedirectResponse
    {
        Gate::authorize('update', $meeting);

        if (! $meeting->isOnline() || ! $meeting->external_id || ! $meeting->starts_at->isPast()) {
            throw ValidationException::withMessages(['attendance' => __('meetings.errors.no_attendance_report', ['service' => $this->service($meeting)])]);
        }

        $key = 'meetings:sync-now:'.$meeting->id;

        if (RateLimiter::tooManyAttempts($key, 1)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages(['attendance' => (string) trans_choice('meetings.errors.sync_wait', $minutes, ['count' => $minutes])]);
        }

        RateLimiter::hit($key, self::SYNC_EVERY_SECONDS);
        $found = $sync->handle($meeting, now: true);

        Inertia::flash('toast', $found === null
            ? ['type' => 'info', 'message' => __('meetings.online.no_report_yet', ['service' => $this->service($meeting)])]
            : ['type' => 'success', 'message' => trans_choice('meetings.online.synced', $found, ['count' => $found])]);

        return back();
    }

    private function service(Meeting $meeting): string
    {
        $providers = $meeting->provider->isOnline() ? [$meeting->provider] : MeetingProvider::online();

        return implode(' / ', array_map(fn (MeetingProvider $p) => (string) __('integrations.services.'.$p->value), $providers));
    }
}
