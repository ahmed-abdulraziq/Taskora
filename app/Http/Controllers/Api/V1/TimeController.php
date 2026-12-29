<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\TimeTracking\Actions\DeleteTimeEntry;
use App\Domain\TimeTracking\Actions\LogTime;
use App\Domain\TimeTracking\Actions\SetTimesheetCell;
use App\Domain\TimeTracking\Actions\StartTimer;
use App\Domain\TimeTracking\Actions\StopTimer;
use App\Domain\TimeTracking\Actions\SubmitTimesheet;
use App\Domain\TimeTracking\Actions\UpdateTimeEntry;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Queries\TimeReport;
use App\Domain\TimeTracking\Queries\WeeklyTimesheet;
use App\Http\Controllers\Controller;
use App\Http\Presenters\TimerState;
use App\Http\Requests\Time\TimeRules;
use App\Http\Resources\V1\TimeEntryResource;
use App\Http\Resources\V1\TimesheetResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Time tracking for the mobile app: the timer, entries, the weekly
 * timesheet and the report. Same Actions as the web app.
 */
class TimeController extends Controller
{
    public function timer(Request $request, TimerState $timer): JsonResponse
    {
        return response()->json(['data' => $timer->for($request->user())]);
    }

    public function start(Request $request, StartTimer $start, TimerState $timer): JsonResponse
    {
        $data = $request->validate(TimeRules::timer());
        $start->handle($request->user(), TimeRules::resolveTask($data), $data['note'] ?? null, isset($data['billable']) ? (bool) $data['billable'] : null);

        return response()->json(['data' => $timer->for($request->user())], 201);
    }

    public function stop(Request $request, StopTimer $stop): TimeEntryResource|Response
    {
        $entry = $stop->handle($request->user());

        return $entry ? $this->resource($entry) : response()->noContent();
    }

    /**
     * Entries, newest first. Filters: from, to (Y-m-d; the last 30 days by
     * default), project_id, user_id (people you may see).
     */
    public function index(Request $request, TimeReport $report): AnonymousResourceCollection
    {
        $filters = $report->normalize($request->validate(TimeRules::report()));

        $entries = $report->query($request->user(), $filters)
            ->with(['user:id,name,avatar_url', 'task:id,project_id,number,title,estimate_minutes', 'task.project:id,key,name,color'])
            ->orderByDesc('spent_on')
            ->orderByDesc('id')
            ->cursorPaginate(100);

        return TimeEntryResource::collection($entries);
    }

    public function store(Request $request, LogTime $log): JsonResponse
    {
        $data = $request->validate(TimeRules::entry());
        $entry = $log->handle($request->user(), TimeRules::resolveTask($data), $data);

        return $this->resource($entry)->response()->setStatusCode(201);
    }

    public function update(Request $request, TimeEntry $timeEntry, UpdateTimeEntry $update): TimeEntryResource
    {
        Gate::authorize('update', $timeEntry);

        $data = $request->validate(TimeRules::entry(partial: true));

        return $this->resource($update->handle($timeEntry, $data, TimeRules::resolveTask($data, required: false)));
    }

    public function destroy(TimeEntry $timeEntry, DeleteTimeEntry $delete): Response
    {
        Gate::authorize('delete', $timeEntry);

        $delete->handle($timeEntry);

        return response()->noContent();
    }

    /**
     * The week holding ?week= (today by default), as a grid.
     */
    public function week(Request $request, WeeklyTimesheet $sheet): JsonResponse
    {
        $data = $request->validate(['week' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $sheet->for($request->user(), $data['week'] ?? null)]);
    }

    public function cell(Request $request, SetTimesheetCell $cell, WeeklyTimesheet $sheet): JsonResponse
    {
        $data = $request->validate(TimeRules::cell());
        $cell->handle($request->user(), TimeRules::resolveTask($data), $data['day'], (int) $data['minutes']);

        return response()->json(['data' => $sheet->for($request->user(), $data['day'])]);
    }

    public function submit(Request $request, SubmitTimesheet $submit): TimesheetResource
    {
        $data = $request->validate(['week' => ['required', 'date_format:Y-m-d']]);

        return new TimesheetResource($submit->handle($request->user(), $data['week']));
    }

    /**
     * Hours per project, per member and per task for a period.
     */
    public function report(Request $request, TimeReport $report): JsonResponse
    {
        $data = $report->run($request->user(), $request->validate(TimeRules::report()));

        return response()->json(['data' => [
            ...$data,
            'entries' => TimeEntryResource::collection($data['entries']->load('task.project'))->resolve(),
        ]]);
    }

    private function resource(TimeEntry $entry): TimeEntryResource
    {
        return new TimeEntryResource($entry->load(['task:id,project_id,number,title,estimate_minutes', 'task.project:id,key,name,color']));
    }
}
