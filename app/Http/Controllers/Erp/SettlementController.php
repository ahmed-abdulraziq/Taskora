<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageContract;
use App\Domain\Erp\Actions\ManageSettlement;
use App\Domain\Erp\Enums\LeavingReason;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Queries\PayrollPresenter;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\PayrollAccess;
use App\Domain\Erp\Support\SettlementPdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PayrollRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What someone who leaves is owed, for whoever runs payroll. They read and
 * print their own once it's approved.
 */
class SettlementController extends Controller
{
    public function __construct(
        private PayrollAccess $access,
        private ManageSettlement $manage,
        private PayrollPresenter $present,
    ) {}

    public function store(Request $request, Company $company, Contract $contract): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $contract->user_id);
        $settlement = $this->manage->create($company, $contract, $request->user(), $request->validate(PayrollRules::settlement()));

        return to_route('erp.settlements.show', [$company, $settlement]);
    }

    public function show(Request $request, Company $company, Settlement $settlement, Erp $erp, ManageContract $contracts): Response
    {
        $this->access->authorize();
        $settings = $erp->settings($company);
        $paidTo = $settlement->user_id === null ? null : $contracts->approvedTo($settlement->user_id);

        return Inertia::render('erp/contracts/settlement', [
            'settlement' => $this->present->settlement($settlement->load(['user:id,name,avatar_url', 'approver:id,name']), $request->user()),
            'suggested' => $this->manage->suggest($settlement->contract),
            'reasons' => array_map(fn (LeavingReason $reason) => $reason->value, LeavingReason::of($settings->payroll_country)),
            // Their last salary is payroll's, and may not be done yet.
            'salary_done' => $settlement->user_id === null || ($paidTo !== null && $paidTo->greaterThanOrEqualTo($settlement->left_on)),
            'settings' => $this->present->settings($settings),
        ]);
    }

    public function update(Request $request, Company $company, Settlement $settlement): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);
        $this->manage->update($company, $settlement, $request->validate(PayrollRules::settlement()));

        return $this->done('saved');
    }

    public function destroy(Request $request, Company $company, Settlement $settlement): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);
        $this->manage->delete($settlement, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.payroll.settlement_deleted')]);

        return $settlement->user_id === null ? to_route('erp.contracts.index', $company) : to_route('erp.contracts.show', [$company, $settlement->user_id]);
    }

    public function approve(Request $request, Company $company, Settlement $settlement): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);
        $this->manage->approve($company, $settlement, $request->user());

        return $this->done('settlement_approved');
    }

    public function reopen(Request $request, Company $company, Settlement $settlement): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);
        $this->manage->reopen($settlement, $request->user());

        return $this->done('settlement_reopened');
    }

    public function pay(Request $request, Company $company, Settlement $settlement): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $settlement->user_id);
        $this->manage->pay($settlement, $request->user(), $request->validate(PayrollRules::payout()));

        return $this->done('settlement_paid');
    }

    public function pdf(Request $request, Company $company, Settlement $settlement, SettlementPdf $pdf): HttpResponse
    {
        $own = $settlement->user_id === $request->user()->id && $settlement->status !== PayrollStatus::Draft;
        abort_unless($own || $this->access->runs(), 403);

        return response($pdf->render($settlement, $company, $request->user()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.SettlementPdf::fileName($settlement).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.payroll.'.$message)]);

        return back();
    }
}
