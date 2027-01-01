<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\Staff;
use App\Domain\Intake\Support\Questions;
use App\Domain\Requests\Actions\ManageRequestType;
use App\Domain\Requests\Actions\ManageStaffRequest;
use App\Domain\Requests\Enums\RequestStatus;
use App\Domain\Requests\Models\RequestType;
use App\Domain\Requests\Models\StaffRequest;
use App\Domain\Requests\Queries\RequestPresenter;
use App\Domain\Requests\Support\RequestAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Requests\StaffRequestRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * What people ask the company for, its kinds, and deciding on it.
 */
class StaffRequestController extends Controller
{
    public function __construct(private CurrentCompany $current, private RequestAccess $access, private Staff $staff, private RequestPresenter $present, private ManageStaffRequest $manage, private ManageRequestType $types) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($this->staff->includesMe(), 403);
        $filter = $request->validate(StaffRequestRules::filter());
        $view = $filter['view'] ?? 'mine';
        abort_if($view === 'all' && ! $this->access->runs(), 403);

        return response()->json($this->present->list($request->user(), $view, isset($filter['status']) ? RequestStatus::from($filter['status']) : null));
    }

    public function show(Request $request, StaffRequest $staffRequest): JsonResponse
    {
        abort_unless($this->access->canSee($request->user(), $staffRequest), 403);

        return $this->one($request, $staffRequest);
    }

    public function store(Request $request, RequestType $requestType): JsonResponse
    {
        abort_unless($this->staff->includesMe(), 403);
        $sent = $this->manage->send($this->company(), $request->user(), $requestType, $request->validate(StaffRequestRules::request($requestType), [], Questions::names($requestType->questions)));

        return $this->one($request, $sent, 201);
    }

    public function approve(Request $request, StaffRequest $staffRequest): JsonResponse
    {
        abort_unless($this->access->canDecide($request->user(), $staffRequest), 403);

        return $this->one($request, $this->manage->approve($this->company(), $staffRequest, $request->user(), $request->validate(StaffRequestRules::note(false))['note'] ?? null));
    }

    public function reject(Request $request, StaffRequest $staffRequest): JsonResponse
    {
        abort_unless($this->access->canDecide($request->user(), $staffRequest), 403);

        return $this->one($request, $this->manage->reject($this->company(), $staffRequest, $request->user(), $request->validate(StaffRequestRules::note(true))['note']));
    }

    public function cancel(Request $request, StaffRequest $staffRequest): JsonResponse
    {
        abort_unless($staffRequest->user_id === $request->user()->id, 403);

        return $this->one($request, $this->manage->cancel($staffRequest));
    }

    public function types(): JsonResponse
    {
        abort_unless($this->staff->includesMe(), 403);

        return response()->json(['data' => $this->present->types()]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $company = $this->company();
        Gate::authorize('manageRequests', $company);

        return response()->json(['data' => $this->present->type($this->types->create($company, $request->validate(StaffRequestRules::type($company->id))))], 201);
    }

    public function updateType(Request $request, RequestType $requestType): JsonResponse
    {
        $company = $this->company();
        Gate::authorize('manageRequests', $company);

        return response()->json(['data' => $this->present->type($this->types->update($requestType, $request->validate(StaffRequestRules::type($company->id, $requestType->id))))]);
    }

    public function destroyType(RequestType $requestType): Response
    {
        Gate::authorize('manageRequests', $this->company());
        $this->types->delete($requestType);

        return response()->noContent();
    }

    private function one(Request $request, StaffRequest $found, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->request($request->user(), $found)], $status);
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(403);
    }
}
