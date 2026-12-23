<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Actions\ManageLeave;
use App\Domain\Erp\Actions\ManageLeaveTypes;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Queries\LeaveBalances;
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
 * Leave: everyone's own with its balance, the requests a manager decides
 * on, and for whoever runs it, the types and everyone's balances.
 */
class LeaveController extends Controller
{
    public function __construct(private People $people, private PeoplePresenter $present, private CompanyCalendar $calendar) {}

    public function index(Request $request, PeopleLists $lists, LeaveBalances $balances): Response
    {
        $user = $request->user();
        $filters = $request->validate(PeopleRules::leaveFilters());
        $reviews = $this->people->reviews($user);
        $waiting = $lists->leaveWaiting($user);
        $view = $reviews ? $filters['view'] ?? ($waiting > 0 ? 'review' : 'mine') : 'mine';
        $today = $this->calendar->today();

        return Inertia::render('erp/leave/index', [
            'requests' => $lists->leave($user, $view, $filters['status'] ?? null),
            'filters' => ['view' => $view, 'status' => $filters['status'] ?? null],
            'reviews' => $reviews,
            'runs' => $this->people->runs(),
            'waiting' => $waiting,
            'types' => $this->types(),
            'balances' => array_values($balances->for([$user->id], $today->year)[$user->id]),
            'people' => $this->people->runs() ? $this->people->team($user)->map(fn (Membership $m) => $this->present->person($m)) : [],
            'today' => $today->toDateString(),
            // To count a leave's days while someone picks them.
            'workWeek' => $this->calendar->workWeek(),
            'holidays' => (object) $this->calendar->holidays($today->subYear(), $today->addMonths(18)),
        ]);
    }

    public function store(Request $request, Company $company, ManageLeave $manage): RedirectResponse
    {
        $data = $request->validate(PeopleRules::leave());
        $personId = (int) ($data['user_id'] ?? 0);

        if ($personId && $personId !== $request->user()->id) {
            abort_unless($this->people->runs(), 403);
            $manage->record($company, $this->people->employee($request->user(), $personId)->user_id, $request->user(), $data);

            return $this->done('leave_recorded');
        }

        $manage->request($company, $request->user(), $data);

        return $this->done('leave_sent');
    }

    public function approve(Request $request, Company $company, LeaveRequest $leaveRequest, ManageLeave $manage): RedirectResponse
    {
        abort_unless($this->people->canReview($request->user(), $leaveRequest->user_id), 403);
        $manage->approve($leaveRequest, $request->user());

        return $this->done('leave_approved');
    }

    public function reject(Request $request, Company $company, LeaveRequest $leaveRequest, ManageLeave $manage): RedirectResponse
    {
        abort_unless($this->people->canReview($request->user(), $leaveRequest->user_id), 403);
        $manage->reject($leaveRequest, $request->user(), $request->validate(PeopleRules::note())['note']);

        return $this->done('request_rejected');
    }

    public function cancel(Request $request, Company $company, LeaveRequest $leaveRequest, ManageLeave $manage): RedirectResponse
    {
        $reviews = $this->people->canReview($request->user(), $leaveRequest->user_id);
        abort_unless($reviews || $leaveRequest->user_id === $request->user()->id, 403);
        $manage->cancel($leaveRequest, $request->user(), $reviews, $request->validate(PeopleRules::note(false))['note'] ?? null);

        return $this->done('request_cancelled');
    }

    public function balances(Request $request, LeaveBalances $balances): Response
    {
        abort_unless($this->people->reviews($request->user()), 403);
        $year = (int) ($request->validate(PeopleRules::year())['year'] ?? $this->calendar->today()->year);
        $team = $this->people->team($request->user());
        $rows = $balances->for(array_values($team->pluck('user_id')->all()), $year);

        return Inertia::render('erp/leave/balances', [
            'year' => $year,
            'types' => $this->types(),
            'rows' => $team->map(fn (Membership $m) => ['person' => $this->present->person($m), 'balances' => array_values($rows[$m->user_id])]),
            'runs' => $this->people->runs(),
        ]);
    }

    public function setAllowance(Request $request, Company $company, ManageLeaveTypes $manage): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $data = $request->validate(PeopleRules::allowance());
        $person = $this->people->employee($request->user(), (int) $data['user_id']);
        // As with requests, your own is someone else's to change.
        abort_unless($this->people->canReview($request->user(), $person->user_id), 403);
        $manage->setAllowance($company, $request->user(), $person->user_id, $data);

        return $this->done('saved');
    }

    public function storeType(Request $request, Company $company, ManageLeaveTypes $manage): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $manage->create($company, $request->user(), $request->validate(PeopleRules::leaveType()));

        return $this->done('saved');
    }

    public function updateType(Request $request, Company $company, LeaveType $leaveType, ManageLeaveTypes $manage): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $manage->update($leaveType, $request->user(), $request->validate(PeopleRules::leaveType()));

        return $this->done('saved');
    }

    public function destroyType(Request $request, Company $company, LeaveType $leaveType, ManageLeaveTypes $manage): RedirectResponse
    {
        abort_unless($this->people->runs(), 403);
        $manage->delete($leaveType, $request->user());

        return $this->done('leave_type_deleted');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function types(): array
    {
        return LeaveType::query()->orderByRaw('archived_at IS NOT NULL')->orderBy('id')->get()
            ->map(fn (LeaveType $type) => $this->present->leaveType($type))->all();
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.people.'.$message)]);

        return back();
    }
}
