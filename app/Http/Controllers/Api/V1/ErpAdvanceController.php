<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageAdvance;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AdvanceRepayment;
use App\Domain\Erp\Queries\PeopleLists;
use App\Domain\Erp\Queries\PeoplePresenter;
use App\Domain\Erp\Support\People;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PeopleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Advances: a person's own, and everyone's for whoever runs them.
 */
class ErpAdvanceController extends Controller
{
    public function __construct(private CurrentCompany $current, private People $people, private PeoplePresenter $present) {}

    public function index(Request $request, PeopleLists $lists): JsonResponse
    {
        $data = $request->validate(PeopleRules::advanceFilters());

        return response()->json($lists->advances($request->user(), $data['view'] ?? 'mine', $data['status'] ?? null));
    }

    public function store(Request $request, ManageAdvance $manage): JsonResponse
    {
        $company = $this->current->get() ?? abort(404);

        return $this->answer($request, $manage->request($company, $request->user(), $request->validate(PeopleRules::advance())), 201);
    }

    public function approve(Request $request, Advance $advance, ManageAdvance $manage): JsonResponse
    {
        $this->authorizeRun($request, $advance);

        return $this->answer($request, $manage->approve($advance, $request->user(), $request->validate(PeopleRules::advance(false))));
    }

    public function reject(Request $request, Advance $advance, ManageAdvance $manage): JsonResponse
    {
        $this->authorizeRun($request, $advance);

        return $this->answer($request, $manage->reject($advance, $request->user(), $request->validate(PeopleRules::note())['note']));
    }

    public function cancel(Request $request, Advance $advance, ManageAdvance $manage): JsonResponse
    {
        abort_unless($advance->user_id === $request->user()->id || $this->people->canRunAdvance($request->user(), $advance->user_id), 403);

        return $this->answer($request, $manage->cancel($advance, $request->user()));
    }

    public function pay(Request $request, Advance $advance, ManageAdvance $manage): JsonResponse
    {
        $this->authorizeRun($request, $advance);

        return $this->answer($request, $manage->pay($advance, $request->user(), $request->validate(PeopleRules::payout())));
    }

    public function storeRepayment(Request $request, Advance $advance, ManageAdvance $manage): JsonResponse
    {
        $this->authorizeRun($request, $advance);
        $manage->repay($advance, $request->user(), $request->validate(PeopleRules::repayment()));

        return $this->answer($request, $advance->refresh(), 201);
    }

    public function destroyRepayment(Request $request, Advance $advance, AdvanceRepayment $repayment, ManageAdvance $manage): Response
    {
        $this->authorizeRun($request, $advance);
        $manage->removeRepayment($advance, $repayment, $request->user());

        return response()->noContent();
    }

    private function authorizeRun(Request $request, Advance $advance): void
    {
        abort_unless($this->people->canRunAdvance($request->user(), $advance->user_id), 403);
    }

    private function answer(Request $request, Advance $advance, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->advance($advance->load(['user', 'reviewer:id,name', 'repayments']), $request->user())], $status);
    }
}
