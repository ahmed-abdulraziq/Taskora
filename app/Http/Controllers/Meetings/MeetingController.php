<?php

namespace App\Http\Controllers\Meetings;

use App\Domain\Companies\Models\Company;
use App\Domain\Files\Actions\UploadFile;
use App\Domain\Meetings\Actions\CancelMeeting;
use App\Domain\Meetings\Actions\LinkOnlineMeeting;
use App\Domain\Meetings\Actions\ScheduleMeeting;
use App\Domain\Meetings\Actions\UpdateMeeting;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Queries\MeetingFormOptions;
use App\Domain\Meetings\Queries\MeetingPresenter;
use App\Domain\Meetings\Summaries\SummaryAccess;
use App\Domain\Meetings\Support\IcsCalendar;
use App\Domain\Meetings\Support\MeetingAccess;
use App\Domain\Meetings\Support\MeetingFiles;
use App\Domain\Meetings\Support\MeetingProviders;
use App\Domain\Meetings\Support\MeetingSchedule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Files\FileRules;
use App\Http\Requests\Meetings\MeetingRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Meetings pages (T-310 to T-314): the list, one meeting, and making
 * or changing meetings. All the rules live in the Actions.
 */
class MeetingController extends Controller
{
    public function index(Request $request, Company $company, MeetingPresenter $presenter, MeetingAccess $access, MeetingFormOptions $options, SummaryAccess $summaries): Response
    {
        $user = $request->user();
        $filters = $request->validate(['project' => ['nullable', 'integer'], 'view' => ['nullable', Rule::in(['upcoming', 'past'])]]);
        $past = ($filters['view'] ?? 'upcoming') === 'past';
        $form = $options->for($company, $user);

        return Inertia::render('meetings/index', [
            'view' => $past ? 'past' : 'upcoming',
            'meetings' => $presenter->list($user, $past, isset($filters['project']) ? (int) $filters['project'] : null)->all(),
            'projectFilter' => isset($filters['project']) ? (int) $filters['project'] : null,
            'canOrganize' => $form['canOrganize'],
            'canManage' => $access->managesAll(),
            'summaries' => $summaries->available() ? $summaries->on($company) : null,
            'providers' => $form['providers'],
            'defaultProvider' => $form['defaultProvider'],
            'timezone' => $form['timezone'],
            'projects' => $form['projects'],
            'people' => $form['people'],
        ]);
    }

    public function show(Request $request, Company $company, Meeting $meeting, MeetingPresenter $presenter, MeetingProviders $providers, MeetingSchedule $schedule, MeetingFormOptions $options, LinkOnlineMeeting $link): Response
    {
        Gate::authorize('view', $meeting);

        return Inertia::render('meetings/show', [
            'meeting' => $presenter->detail($meeting, $request->user()),
            'people' => $options->people($company),
            // What it can move to, and where it is now even if that's no
            // longer offered (Teams while its organizer signs in again).
            'providers' => array_values(array_unique([
                ...array_map(fn (MeetingProvider $p) => $p->value, $providers->available($company)),
                $meeting->provider->value,
            ])),
            'timezone' => $schedule->timezone($company),
            'onlineCandidates' => Inertia::optional(fn () => $link->candidates($meeting)),
        ]);
    }

    public function store(Request $request, Company $company, ScheduleMeeting $schedule): RedirectResponse
    {
        $meeting = $schedule->handle($company, $request->user(), $request->validate(MeetingRules::meeting()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('meetings.scheduled')]);

        return to_route('meetings.show', [$company, $meeting]);
    }

    public function update(Request $request, Company $company, Meeting $meeting, UpdateMeeting $update): RedirectResponse
    {
        Gate::authorize('update', $meeting);
        $data = $request->validate(MeetingRules::meeting(partial: true));

        $update->handle($meeting, $request->user(), $data, ($data['scope'] ?? 'one') === 'following');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('meetings.updated')]);

        return back();
    }

    public function cancel(Request $request, Company $company, Meeting $meeting, CancelMeeting $cancel): RedirectResponse
    {
        Gate::authorize('update', $meeting);

        $count = $cancel->handle($meeting, $request->user(), $request->boolean('following'));

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('meetings.cancelled', $count, ['count' => $count])]);

        return back();
    }

    /**
     * Adds files to the meeting's folder in the file library.
     */
    public function upload(Request $request, Company $company, Meeting $meeting, MeetingFiles $files, UploadFile $upload): RedirectResponse
    {
        Gate::authorize('view', $meeting);
        $request->validate(FileRules::upload());

        $folder = $files->folder($meeting);
        Gate::authorize('update', $folder);

        $count = 0;

        foreach ($request->file('files', []) as $file) {
            $upload->handle($folder, $request->user(), $file);
            $count++;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('files.uploaded', $count, ['count' => $count])]);

        return back();
    }

    /**
     * The calendar file, to add the meeting to any calendar by hand.
     */
    public function ics(Company $company, Meeting $meeting, IcsCalendar $ics): HttpResponse
    {
        Gate::authorize('view', $meeting);

        return response($ics->invite($meeting, $meeting->isCancelled()), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="meeting-'.$meeting->id.'.ics"',
        ]);
    }

    /**
     * The company's default place for new meetings (Owners and Admins).
     */
    public function settings(Request $request, Company $company, MeetingAccess $access, MeetingProviders $providers): RedirectResponse
    {
        abort_unless($access->managesAll(), 403);
        $data = $request->validate(['provider' => ['required', Rule::in(MeetingProvider::values())]]);

        $providers->setDefault($company, MeetingProvider::from($data['provider']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('meetings.settings_saved')]);

        return back();
    }
}
