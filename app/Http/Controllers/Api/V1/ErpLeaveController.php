<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Leave: a person's own requests and balance, and the ones they decide
 * on. With user_id, whoever runs leave writes one down for someone.
 */
class ErpLeaveController extends Controller
{
    public function __construct(private CurrentCompany $current, private People $people, private PeoplePresenter $present) {}

    public function index(Request $request, PeopleLists $lists): JsonResponse
    {
        $data = $request->validate(PeopleRules::leaveFilters());

        return response()->json($lists->leave($request->user(), $data['view'] ?? 'mine', $data['status'] ?? null));
    }

    public function store(Request $request, ManageLeave $manage): JsonResponse
    {
        $data = $request->validate(PeopleRules::leave());
        $user = $request->user();
        $personId = (int) ($data['user_id'] ?? $user->id);
        abort_unless($personId === $user->id || $this->people->runs(), 403);
        $leave = $personId === $user->id
            ? $manage->request($this->company(), $user, $data)
            : $manage->record($this->company(), $this->people->employee($user, $personId)->user_id, $user, $data);

        return $this->answer($request, $leave, 201);
    }

    public function approve(Request $request, LeaveRequest $leaveRequest, ManageLeave $manage): JsonResponse
    {
        abort_unless($this->people->canReview($request->user(), $leaveRequest->user_id), 403);

        return $this->answer($request, $manage->approve($leaveRequest, $request->user()));
    }

    public function reject(Request $request, LeaveRequest $leaveRequest, ManageLeave $manage): JsonResponse
    {
        abort_unless($this->people->canReview($request->user(), $leaveRequest->user_id), 403);

        return $this->answer($request, $manage->reject($leaveRequest, $request->user(), $request->validate(PeopleRules::note())['note']));
    }

    public function cancel(Request $request, LeaveRequest $leaveRequest, ManageLeave $manage): JsonResponse
    {
        $reviews = $this->people->canReview($request->user(), $leaveRequest->user_id);
        abort_unless($reviews || $leaveRequest->user_id === $request->user()->id, 403);

        return $this->answer($request, $manage->cancel($leaveRequest, $request->user(), $reviews, $request->validate(PeopleRules::note(false))['note'] ?? null));
    }

    /**
     * The balances of the person and of everyone they look after.
     */
    public function balances(Request $request, LeaveBalances $balances, CompanyCalendar $calendar): JsonResponse
    {
        $year = (int) ($request->validate(PeopleRules::year())['year'] ?? $calendar->today()->year);
        $user = $request->user();
        $team = $this->people->team($user)->reject(fn (Membership $m) => $m->user_id === $user->id);
        $rows = $balances->for([$user->id, ...array_values($team->pluck('user_id')->all())], $year);

        return response()->json(['data' => [
            'year' => $year,
            'mine' => array_values($rows[$user->id]),
            'team' => array_values($team->map(fn (Membership $m) => ['person' => $this->present->person($m), 'balances' => array_values($rows[$m->user_id])])->all()),
        ]]);
    }

    public function setAllowance(Request $request, ManageLeaveTypes $manage): Response
    {
        abort_unless($this->people->runs(), 403);
        $data = $request->validate(PeopleRules::allowance());
        $person = $this->people->employee($request->user(), (int) $data['user_id']);
        abort_unless($this->people->canReview($request->user(), $person->user_id), 403);
        $manage->setAllowance($this->company(), $request->user(), $person->user_id, $data);

        return response()->noContent();
    }

    public function types(): JsonResponse
    {
        return response()->json(['data' => LeaveType::query()->orderBy('id')->get()->map(fn (LeaveType $type) => $this->present->leaveType($type))]);
    }

    public function storeType(Request $request, ManageLeaveTypes $manage): JsonResponse
    {
        abort_unless($this->people->runs(), 403);
        $type = $manage->create($this->company(), $request->user(), $request->validate(PeopleRules::leaveType()));

        return response()->json(['data' => $this->present->leaveType($type)], 201);
    }

    public function updateType(Request $request, LeaveType $leaveType, ManageLeaveTypes $manage): JsonResponse
    {
        abort_unless($this->people->runs(), 403);

        return response()->json(['data' => $this->present->leaveType($manage->update($leaveType, $request->user(), $request->validate(PeopleRules::leaveType())))]);
    }

    public function destroyType(Request $request, LeaveType $leaveType, ManageLeaveTypes $manage): Response
    {
        abort_unless($this->people->runs(), 403);
        $manage->delete($leaveType, $request->user());

        return response()->noContent();
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(404);
    }

    private function answer(Request $request, LeaveRequest $leave, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->leave($leave->load(['user', 'type', 'reviewer:id,name']), $request->user())], $status);
    }
}
