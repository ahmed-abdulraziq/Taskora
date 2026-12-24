<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Actions\ManageHomeWork;
use App\Domain\Erp\Models\HomeRequest;
use App\Domain\Erp\Queries\PeopleLists;
use App\Domain\Erp\Queries\PeoplePresenter;
use App\Domain\Erp\Support\People;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PeopleRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Working from home: everyone's own requests, and the ones a manager
 * decides on or writes down for their people.
 */
class HomeWorkController extends Controller
{
    public function __construct(private People $people, private PeoplePresenter $present) {}

    public function index(Request $request, PeopleLists $lists, CompanyCalendar $calendar): Response
    {
        $user = $request->user();
        $reviews = $this->people->reviews($user);
        $waiting = $lists->homeWaiting($user);
        $view = $reviews ? $request->validate(PeopleRules::homeFilters())['view'] ?? ($waiting > 0 ? 'review' : 'mine') : 'mine';

        return Inertia::render('erp/home', [
            'requests' => $lists->home($user, $view),
            'view' => $view,
            'reviews' => $reviews,
            'waiting' => $waiting,
            'people' => $reviews
                ? $this->people->team($user)->filter(fn (Membership $m) => $m->user_id !== $user->id)->map(fn (Membership $m) => $this->present->person($m))->values()
                : [],
            'today' => $calendar->today()->toDateString(),
            'workWeek' => $calendar->workWeek(),
        ]);
    }

    public function store(Request $request, Company $company, ManageHomeWork $manage): RedirectResponse
    {
        $data = $request->validate(PeopleRules::home());
        $personId = (int) ($data['user_id'] ?? 0);

        if ($personId && $personId !== $request->user()->id) {
            $manage->record($company, $this->people->employee($request->user(), $personId)->user_id, $request->user(), $data);

            return $this->done('home_recorded');
        }

        $manage->request($company, $request->user(), $data);

        return $this->done('home_sent');
    }

    public function approve(Request $request, Company $company, HomeRequest $homeRequest, ManageHomeWork $manage): RedirectResponse
    {
        abort_unless($this->people->canReview($request->user(), $homeRequest->user_id), 403);
        $manage->approve($homeRequest, $request->user());

        return $this->done('home_approved');
    }

    public function reject(Request $request, Company $company, HomeRequest $homeRequest, ManageHomeWork $manage): RedirectResponse
    {
        abort_unless($this->people->canReview($request->user(), $homeRequest->user_id), 403);
        $manage->reject($homeRequest, $request->user(), $request->validate(PeopleRules::note())['note']);

        return $this->done('request_rejected');
    }

    public function cancel(Request $request, Company $company, HomeRequest $homeRequest, ManageHomeWork $manage): RedirectResponse
    {
        abort_unless($homeRequest->user_id === $request->user()->id || $this->people->canReview($request->user(), $homeRequest->user_id), 403);
        $manage->cancel($homeRequest, $request->user(), $request->validate(PeopleRules::note(false))['note'] ?? null);

        return $this->done('request_cancelled');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.people.'.$message)]);

        return back();
    }
}
