<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageAdvance;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AdvanceRepayment;
use App\Domain\Erp\Queries\PeopleLists;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\People;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PeopleRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Advances: everyone's own, and everyone's for whoever runs them.
 */
class AdvanceController extends Controller
{
    public function __construct(private People $people) {}

    public function index(Request $request, PeopleLists $lists, Erp $erp, CompanyCalendar $calendar): Response
    {
        $user = $request->user();
        $filters = $request->validate(PeopleRules::advanceFilters());
        $runs = $this->people->runs();
        $waiting = $lists->advancesWaiting($user);
        $view = $runs ? $filters['view'] ?? ($waiting > 0 ? 'review' : 'mine') : 'mine';

        return Inertia::render('erp/advances', [
            'advances' => $lists->advances($user, $view, $filters['status'] ?? null),
            'filters' => ['view' => $view, 'status' => $filters['status'] ?? null],
            'runs' => $runs,
            'waiting' => $waiting,
            'outstanding' => $lists->outstanding($view === 'mine' ? $user : null),
            'currency' => $erp->settings()->currency,
            'today' => $calendar->today()->toDateString(),
        ]);
    }

    public function store(Request $request, Company $company, ManageAdvance $manage): RedirectResponse
    {
        $manage->request($company, $request->user(), $request->validate(PeopleRules::advance()));

        return $this->done('advance_sent');
    }

    public function approve(Request $request, Company $company, Advance $advance, ManageAdvance $manage): RedirectResponse
    {
        $this->authorizeRun($request, $advance);
        $manage->approve($advance, $request->user(), $request->validate(PeopleRules::advance(false)));

        return $this->done('advance_approved');
    }

    public function reject(Request $request, Company $company, Advance $advance, ManageAdvance $manage): RedirectResponse
    {
        $this->authorizeRun($request, $advance);
        $manage->reject($advance, $request->user(), $request->validate(PeopleRules::note())['note']);

        return $this->done('request_rejected');
    }

    public function cancel(Request $request, Company $company, Advance $advance, ManageAdvance $manage): RedirectResponse
    {
        abort_unless($advance->user_id === $request->user()->id || $this->people->canRunAdvance($request->user(), $advance->user_id), 403);
        $manage->cancel($advance, $request->user());

        return $this->done('request_cancelled');
    }

    public function pay(Request $request, Company $company, Advance $advance, ManageAdvance $manage): RedirectResponse
    {
        $this->authorizeRun($request, $advance);
        $manage->pay($advance, $request->user(), $request->validate(PeopleRules::payout()));

        return $this->done('advance_paid');
    }

    public function storeRepayment(Request $request, Company $company, Advance $advance, ManageAdvance $manage): RedirectResponse
    {
        $this->authorizeRun($request, $advance);
        $manage->repay($advance, $request->user(), $request->validate(PeopleRules::repayment()));

        return $this->done('repayment_saved');
    }

    public function destroyRepayment(Request $request, Company $company, Advance $advance, AdvanceRepayment $repayment, ManageAdvance $manage): RedirectResponse
    {
        $this->authorizeRun($request, $advance);
        $manage->removeRepayment($advance, $repayment, $request->user());

        return $this->done('saved');
    }

    private function authorizeRun(Request $request, Advance $advance): void
    {
        abort_unless($this->people->canRunAdvance($request->user(), $advance->user_id), 403);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.people.'.$message)]);

        return back();
    }
}
