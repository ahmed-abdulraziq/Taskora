<?php

namespace App\Http\Controllers\Meetings;

use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Actions\SummarizeMeeting;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Summaries\SummaryAccess;
use App\Domain\Meetings\Support\MeetingAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Meetings\MeetingRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * A draft of one meeting's minutes, from its text.
 */
class MeetingSummaryController extends Controller
{
    public function __construct(private SummarizeMeeting $summarize) {}

    public function store(Request $request, Company $company, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        $this->summarize->start($meeting, $request->user(), (string) $request->validate(MeetingRules::summaryText())['text']);

        return back();
    }

    public function update(Request $request, Company $company, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{minutes?: string|null, decisions?: string|null, items?: list<array{title: string, assignee_id?: int|null, due_on?: string|null}>} $data */
        $data = $request->validate(MeetingRules::summary());
        $this->summarize->use($meeting, $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('meetings.summary.used')]);

        return back();
    }

    public function destroy(Request $request, Company $company, Meeting $meeting): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        $this->summarize->dismiss($meeting);

        return back();
    }

    /**
     * Owners and Admins let the company's meetings be summarized.
     */
    public function turn(Request $request, Company $company, MeetingAccess $access, SummaryAccess $summaries): RedirectResponse
    {
        abort_unless($access->managesAll() && $summaries->available(), 403);
        $summaries->turn($company, $request->user(), (bool) $request->validate(['on' => ['required', 'boolean']])['on']);

        return back();
    }
}
