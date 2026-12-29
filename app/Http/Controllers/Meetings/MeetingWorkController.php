<?php

namespace App\Http\Controllers\Meetings;

use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Actions\LogMeetingTime;
use App\Domain\Meetings\Actions\ManageActionItems;
use App\Domain\Meetings\Actions\RecordAttendance;
use App\Domain\Meetings\Actions\RecordMinutes;
use App\Domain\Meetings\Actions\RespondToMeeting;
use App\Domain\Meetings\Actions\SaveAgenda;
use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingActionItem;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Http\Controllers\Controller;
use App\Http\Requests\Meetings\MeetingRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Work inside one meeting: answers, agenda, minutes, attendance, action
 * items and the time it suggests (T-310 to T-312).
 */
class MeetingWorkController extends Controller
{
    public function respond(Request $request, Company $company, Meeting $meeting, RespondToMeeting $respond): RedirectResponse
    {
        Gate::authorize('attend', $meeting);
        $data = $request->validate(MeetingRules::respond());

        $respond->handle($this->mine($request, $meeting), AttendeeResponse::from($data['response']), (bool) ($data['following'] ?? false));

        return back();
    }

    public function agenda(Request $request, Company $company, Meeting $meeting, SaveAgenda $agenda): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{items: list<array{title: string, duration_minutes?: int|null}>} $data */
        $data = $request->validate(MeetingRules::agenda());

        $agenda->handle($meeting, $data['items']);

        return back();
    }

    public function minutes(Request $request, Company $company, Meeting $meeting, RecordMinutes $minutes): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{minutes?: string|null, decisions?: string|null} $data */
        $data = $request->validate(MeetingRules::minutes());

        $minutes->save($meeting, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('meetings.minutes_saved')]);

        return back();
    }

    public function closeMinutes(Request $request, Company $company, Meeting $meeting, RecordMinutes $minutes): RedirectResponse
    {
        Gate::authorize('update', $meeting);

        $minutes->close($meeting, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('meetings.minutes_sent')]);

        return back();
    }

    public function attendance(Request $request, Company $company, Meeting $meeting, RecordAttendance $attendance): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{attendees: array<int, array{id: int, attended: bool}>} $data */
        $data = $request->validate(MeetingRules::attendance());

        $attendance->mark($meeting, collect($data['attendees'])->mapWithKeys(fn ($row) => [(int) $row['id'] => (bool) $row['attended']])->all());

        return back();
    }

    public function confirmAttendance(Request $request, Company $company, Meeting $meeting, RecordAttendance $attendance): RedirectResponse
    {
        Gate::authorize('attend', $meeting);

        $attendance->confirm($this->mine($request, $meeting));

        return back();
    }

    public function storeActionItem(Request $request, Company $company, Meeting $meeting, ManageActionItems $items): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{title: string, assignee_id?: int|null, due_on?: string|null} $data */
        $data = $request->validate(MeetingRules::actionItem());

        $items->add($meeting, $request->user(), $data);

        return back();
    }

    public function updateActionItem(Request $request, Company $company, Meeting $meeting, MeetingActionItem $actionItem, ManageActionItems $items): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{title?: string, assignee_id?: int|null, due_on?: string|null} $data */
        $data = $request->validate(MeetingRules::actionItem(partial: true));

        $items->update($actionItem, $data);

        return back();
    }

    public function destroyActionItem(Company $company, Meeting $meeting, MeetingActionItem $actionItem, ManageActionItems $items): RedirectResponse
    {
        Gate::authorize('update', $meeting);

        $items->delete($actionItem);

        return back();
    }

    public function convertActionItem(Request $request, Company $company, Meeting $meeting, MeetingActionItem $actionItem, ManageActionItems $items): RedirectResponse
    {
        Gate::authorize('update', $meeting);

        $task = $items->convert($actionItem, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('tasks.created', ['ref' => $task->ref])]);

        return back();
    }

    public function logTime(Request $request, Company $company, Meeting $meeting, LogMeetingTime $time): RedirectResponse
    {
        Gate::authorize('attend', $meeting);
        $data = $request->validate(MeetingRules::logTime());

        $time->accept($this->mine($request, $meeting), (int) $data['task_id'], isset($data['minutes']) ? (int) $data['minutes'] : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('time.logged')]);

        return back();
    }

    public function dismissTime(Request $request, Company $company, Meeting $meeting, LogMeetingTime $time): RedirectResponse
    {
        Gate::authorize('attend', $meeting);

        $time->dismiss($this->mine($request, $meeting));

        return back();
    }

    private function mine(Request $request, Meeting $meeting): MeetingAttendee
    {
        $attendee = $meeting->attendees()->where('user_id', $request->user()->id)->firstOrFail();

        return $attendee->setRelation('meeting', $meeting);
    }
}
