<?php

namespace App\Http\Controllers\Requests;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\Staff;
use App\Domain\Intake\Support\Questions;
use App\Domain\Requests\Actions\ManageStaffRequest;
use App\Domain\Requests\Enums\RequestStatus;
use App\Domain\Requests\Models\RequestType;
use App\Domain\Requests\Models\StaffRequest;
use App\Domain\Requests\Queries\RequestPresenter;
use App\Domain\Requests\Support\RequestAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Requests\StaffRequestRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What people ask the company for, and deciding on it.
 */
class StaffRequestController extends Controller
{
    public function __construct(private RequestAccess $access, private Staff $staff, private ManageStaffRequest $manage) {}

    public function index(Request $request, Company $company, RequestPresenter $present): Response
    {
        abort_unless($this->staff->includesMe(), 403);
        $filter = $request->validate(StaffRequestRules::filter());
        $view = $filter['view'] ?? 'mine';
        abort_if($view === 'all' && ! $this->access->runs(), 403);
        $status = $filter['status'] ?? null;

        return Inertia::render('requests/index', [
            'view' => $view,
            'status' => $status,
            'requests' => $present->list($request->user(), $view, $status ? RequestStatus::from($status) : null),
            'types' => $present->types(),
            'runs' => $this->access->runs(),
            'people' => $this->access->runs() ? $this->staff->options() : [],
        ]);
    }

    public function store(Request $request, Company $company, RequestType $requestType): RedirectResponse
    {
        abort_unless($this->staff->includesMe(), 403);
        $this->manage->send($company, $request->user(), $requestType, $request->validate(StaffRequestRules::request($requestType), [], Questions::names($requestType->questions)));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('requests.sent')]);

        return redirect()->route('requests.index', $company);
    }

    public function approve(Request $request, Company $company, StaffRequest $staffRequest): RedirectResponse
    {
        abort_unless($this->access->canDecide($request->user(), $staffRequest), 403);
        $this->manage->approve($company, $staffRequest, $request->user(), $request->validate(StaffRequestRules::note(false))['note'] ?? null);

        return back();
    }

    public function reject(Request $request, Company $company, StaffRequest $staffRequest): RedirectResponse
    {
        abort_unless($this->access->canDecide($request->user(), $staffRequest), 403);
        $this->manage->reject($company, $staffRequest, $request->user(), $request->validate(StaffRequestRules::note(true))['note']);

        return back();
    }

    public function cancel(Request $request, Company $company, StaffRequest $staffRequest): RedirectResponse
    {
        abort_unless($staffRequest->user_id === $request->user()->id, 403);
        $this->manage->cancel($staffRequest);

        return back();
    }
}
