<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageSettlement;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Queries\PayrollList;
use App\Domain\Erp\Queries\PayrollPresenter;
use App\Domain\Erp\Support\PayrollAccess;
use App\Domain\Erp\Support\SettlementPdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PayrollRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * End-of-service settlements for whoever runs payroll, and everyone's own
 * once approved.
 */
class ErpSettlementController extends Controller
{
    public function __construct(
        private CurrentCompany $current,
        private PayrollAccess $access,
        private ManageSettlement $manage,
        private PayrollPresenter $present,
    ) {}

    public function mine(Request $request, PayrollList $list): JsonResponse
    {
        return response()->json(['data' => $list->mySettlements($request->user())]);
    }

    /** What a new one would start from. */
    public function suggest(Contract $contract): JsonResponse
    {
        $this->access->authorize();

        return response()->json(['data' => $this->manage->suggest($contract)]);
    }

    public function store(Request $request, Contract $contract): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);

        return $this->answer($request, $this->manage->create($this->company(), $contract, $request->user(), $request->validate(PayrollRules::settlement())), 201);
    }

    public function show(Request $request, Settlement $settlement): JsonResponse
    {
        $this->access->authorize();

        return $this->answer($request, $settlement);
    }

    public function update(Request $request, Settlement $settlement): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);

        return $this->answer($request, $this->manage->update($this->company(), $settlement, $request->validate(PayrollRules::settlement())));
    }

    public function destroy(Request $request, Settlement $settlement): Response
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);
        $this->manage->delete($settlement, $request->user());

        return response()->noContent();
    }

    public function approve(Request $request, Settlement $settlement): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);

        return $this->answer($request, $this->manage->approve($this->company(), $settlement, $request->user()));
    }

    public function reopen(Request $request, Settlement $settlement): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);

        return $this->answer($request, $this->manage->reopen($settlement, $request->user()));
    }

    public function pay(Request $request, Settlement $settlement): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);

        return $this->answer($request, $this->manage->pay($settlement, $request->user(), $request->validate(PayrollRules::payout())));
    }

    public function pdf(Request $request, Settlement $settlement, SettlementPdf $pdf): Response
    {
        $own = $settlement->user_id === $request->user()->id && $settlement->status !== PayrollStatus::Draft;
        abort_unless($own || $this->access->runs(), 403);

        return response($pdf->render($settlement, $this->company(), $request->user()), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(404);
    }

    private function answer(Request $request, Settlement $settlement, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->settlement($settlement->load(['user:id,name,avatar_url', 'approver:id,name']), $request->user())], $status);
    }
}
