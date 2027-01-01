<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Meetings\Actions\CancelMeeting;
use App\Domain\Meetings\Actions\LogMeetingTime;
use App\Domain\Meetings\Actions\ManageActionItems;
use App\Domain\Meetings\Actions\RecordAttendance;
use App\Domain\Meetings\Actions\RecordMinutes;
use App\Domain\Meetings\Actions\RespondToMeeting;
use App\Domain\Meetings\Actions\SaveAgenda;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Actions\SummarizeMeeting;
use App\Domain\Meetings\Actions\UpdateMeeting;
use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingActionItem;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Queries\MeetingPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Meetings\MeetingRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Meetings for the mobile app (T-310 to T-314). Same Actions as the web
 * app; every change answers with the meeting as it is now.
 */
class MeetingController extends Controller
{
    public function __construct(private MeetingPresenter $presenter) {}

    /**
     * Your meetings: view=upcoming (default) or past, project_id.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['view' => ['nullable', Rule::in(['upcoming', 'past'])], 'project_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->presenter->list(
            $request->user(),
            ($filters['view'] ?? 'upcoming') === 'past',
            isset($filters['project_id']) ? (int) $filters['project_id'] : null,
        )->values()]);
    }

    public function store(Request $request, CurrentCompany $current, ScheduleMeeting $schedule): JsonResponse
    {
        $company = $current->get();
        abort_unless($company !== null, 404);

        $meeting = $schedule->handle($company, $request->user(), $request->validate(MeetingRules::meeting()));

        return $this->show($request, $meeting)->setStatusCode(201);
    }

    public function show(Request $request, Meeting $meeting): JsonResponse
    {
        Gate::authorize('view', $meeting);

        return response()->json(['data' => $this->presenter->detail($meeting, $request->user())]);
    }

    public function update(Request $request, Meeting $meeting, UpdateMeeting $update): JsonResponse
    {
        Gate::authorize('update', $meeting);
        $data = $request->validate(MeetingRules::meeting(partial: true));

        $update->handle($meeting, $request->user(), $data, ($data['scope'] ?? 'one') === 'following');

        return $this->show($request, $meeting->refresh());
    }

    public function cancel(Request $request, Meeting $meeting, CancelMeeting $cancel): JsonResponse
    {
        Gate::authorize('update', $meeting);

        $cancel->handle($meeting, $request->user(), $request->boolean('following'));

        return $this->show($request, $meeting->refresh());
    }

    public function respond(Request $request, Meeting $meeting, RespondToMeeting $respond): JsonResponse
    {
        Gate::authorize('attend', $meeting);
        $data = $request->validate(MeetingRules::respond());

        $respond->handle($this->mine($request, $meeting), AttendeeResponse::from($data['response']), (bool) ($data['following'] ?? false));

        return $this->show($request, $meeting);
    }

    public function agenda(Request $request, Meeting $meeting, SaveAgenda $agenda): JsonResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{items: list<array{title: string, duration_minutes?: int|null}>} $data */
        $data = $request->validate(MeetingRules::agenda());

        $agenda->handle($meeting, $data['items']);

        return $this->show($request, $meeting);
    }

    public function minutes(Request $request, Meeting $meeting, RecordMinutes $minutes): JsonResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{minutes?: string|null, decisions?: string|null} $data */
        $data = $request->validate(MeetingRules::minutes());

        $minutes->save($meeting, $data);

        if ($request->boolean('close')) {
            $minutes->close($meeting, $request->user());
        }

        return $this->show($request, $meeting->refresh());
    }

    /**
     * Starts a draft of the minutes from the meeting's text. It's ready in
     * `summary` of the meeting within a few minutes.
     */
    public function summarize(Request $request, Meeting $meeting, SummarizeMeeting $summarize): JsonResponse
    {
        Gate::authorize('update', $meeting);
        $summarize->start($meeting, $request->user(), (string) $request->validate(MeetingRules::summaryText())['text']);

        return $this->show($request, $meeting->refresh());
    }

    /**
     * Adds what you kept of the draft to the minutes.
     */
    public function useSummary(Request $request, Meeting $meeting, SummarizeMeeting $summarize): JsonResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{minutes?: string|null, decisions?: string|null, items?: list<array{title: string, assignee_id?: int|null, due_on?: string|null}>} $data */
        $data = $request->validate(MeetingRules::summary());
        $summarize->use($meeting, $request->user(), $data);

        return $this->show($request, $meeting->refresh());
    }

    public function dismissSummary(Request $request, Meeting $meeting, SummarizeMeeting $summarize): JsonResponse
    {
        Gate::authorize('update', $meeting);
        $summarize->dismiss($meeting);

        return $this->show($request, $meeting->refresh());
    }

    public function attendance(Request $request, Meeting $meeting, RecordAttendance $attendance): JsonResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{attendees: array<int, array{id: int, attended: bool}>} $data */
        $data = $request->validate(MeetingRules::attendance());

        $attendance->mark($meeting, collect($data['attendees'])->mapWithKeys(fn ($row) => [(int) $row['id'] => (bool) $row['attended']])->all());

        return $this->show($request, $meeting);
    }

    public function confirmAttendance(Request $request, Meeting $meeting, RecordAttendance $attendance): JsonResponse
    {
        Gate::authorize('attend', $meeting);

        $attendance->confirm($this->mine($request, $meeting));

        return $this->show($request, $meeting);
    }

    public function storeActionItem(Request $request, Meeting $meeting, ManageActionItems $items): JsonResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{title: string, assignee_id?: int|null, due_on?: string|null} $data */
        $data = $request->validate(MeetingRules::actionItem());

        $items->add($meeting, $request->user(), $data);

        return $this->show($request, $meeting)->setStatusCode(201);
    }

    public function updateActionItem(Request $request, Meeting $meeting, int $item, ManageActionItems $items): JsonResponse
    {
        Gate::authorize('update', $meeting);
        /** @var array{title?: string, assignee_id?: int|null, due_on?: string|null} $data */
        $data = $request->validate(MeetingRules::actionItem(partial: true));

        $items->update($this->item($meeting, $item), $data);

        return $this->show($request, $meeting);
    }

    public function destroyActionItem(Request $request, Meeting $meeting, int $item, ManageActionItems $items): JsonResponse
    {
        Gate::authorize('update', $meeting);

        $items->delete($this->item($meeting, $item));

        return $this->show($request, $meeting);
    }

    public function convertActionItem(Request $request, Meeting $meeting, int $item, ManageActionItems $items): JsonResponse
    {
        Gate::authorize('update', $meeting);

        $task = $items->convert($this->item($meeting, $item), $request->user());

        return response()->json(['data' => ['task_id' => $task->id, 'ref' => $task->ref]], 201);
    }

    public function logTime(Request $request, Meeting $meeting, LogMeetingTime $time): JsonResponse
    {
        Gate::authorize('attend', $meeting);
        $data = $request->validate(MeetingRules::logTime());

        $entry = $time->accept($this->mine($request, $meeting), (int) $data['task_id'], isset($data['minutes']) ? (int) $data['minutes'] : null);

        return response()->json(['data' => ['time_entry_id' => $entry->id, 'duration_seconds' => $entry->duration_seconds]], 201);
    }

    public function dismissTime(Request $request, Meeting $meeting, LogMeetingTime $time): JsonResponse
    {
        Gate::authorize('attend', $meeting);

        $time->dismiss($this->mine($request, $meeting));

        return $this->show($request, $meeting);
    }

    private function mine(Request $request, Meeting $meeting): MeetingAttendee
    {
        return $meeting->attendees()->where('user_id', $request->user()->id)->firstOrFail()->setRelation('meeting', $meeting);
    }

    private function item(Meeting $meeting, int $id): MeetingActionItem
    {
        return $meeting->actionItems()->findOrFail($id)->setRelation('meeting', $meeting);
    }
}
