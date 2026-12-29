<?php

namespace App\Http\Controllers\Time;

use App\Domain\Companies\Models\Company;
use App\Domain\TimeTracking\Actions\DeleteTimeEntry;
use App\Domain\TimeTracking\Actions\LogTime;
use App\Domain\TimeTracking\Actions\SetTimesheetCell;
use App\Domain\TimeTracking\Actions\StartTimer;
use App\Domain\TimeTracking\Actions\StopTimer;
use App\Domain\TimeTracking\Actions\SubmitTimesheet;
use App\Domain\TimeTracking\Actions\UpdateTimeEntry;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Http\Controllers\Controller;
use App\Http\Requests\Time\TimeRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Time changes from the web app: the timer, manual entries, timesheet
 * cells and submitting a week. Each goes back to the page it came from.
 */
class TimeEntryController extends Controller
{
    public function start(Request $request, Company $company, StartTimer $start): RedirectResponse
    {
        $data = $request->validate(TimeRules::timer());
        $task = TimeRules::resolveTask($data);

        $start->handle($request->user(), $task, $data['note'] ?? null, isset($data['billable']) ? (bool) $data['billable'] : null);

        return back();
    }

    public function stop(Request $request, Company $company, StopTimer $stop): RedirectResponse
    {
        $entry = $stop->handle($request->user());

        if ($entry) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('time.stopped', ['minutes' => intdiv($entry->duration_seconds, 60)])]);
        }

        return back();
    }

    public function store(Request $request, Company $company, LogTime $log): RedirectResponse
    {
        $data = $request->validate(TimeRules::entry());
        $task = TimeRules::resolveTask($data);

        $log->handle($request->user(), $task, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('time.logged')]);

        return back();
    }

    public function update(Request $request, Company $company, TimeEntry $timeEntry, UpdateTimeEntry $update): RedirectResponse
    {
        Gate::authorize('update', $timeEntry);

        $data = $request->validate(TimeRules::entry(partial: true));
        $update->handle($timeEntry, $data, TimeRules::resolveTask($data, required: false));

        return back();
    }

    public function destroy(Company $company, TimeEntry $timeEntry, DeleteTimeEntry $delete): RedirectResponse
    {
        Gate::authorize('delete', $timeEntry);

        $delete->handle($timeEntry);

        return back();
    }

    public function cell(Request $request, Company $company, SetTimesheetCell $cell): RedirectResponse
    {
        $data = $request->validate(TimeRules::cell());
        $task = TimeRules::resolveTask($data);

        $cell->handle($request->user(), $task, $data['day'], (int) $data['minutes']);

        return back();
    }

    public function submit(Request $request, Company $company, SubmitTimesheet $submit): RedirectResponse
    {
        $data = $request->validate(['week' => ['required', 'date_format:Y-m-d']]);

        $submit->handle($request->user(), $data['week']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('time.submitted')]);

        return back();
    }
}
