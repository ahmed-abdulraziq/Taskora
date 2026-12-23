<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManagePayroll;
use App\Domain\Erp\Actions\ManagePayrollRates;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\PayrollRate;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Models\PayslipLine;
use App\Domain\Erp\Queries\ContractList;
use App\Domain\Erp\Queries\PayrollList;
use App\Domain\Erp\Queries\PayrollPresenter;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\PayrollAccess;
use App\Domain\Erp\Support\PayrollExport;
use App\Domain\Erp\Support\PayslipPdf;
use App\Domain\Erp\Support\WagesFile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PayrollRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Payroll and its rates for whoever runs it, and everyone's own payslips.
 */
class ErpPayrollController extends Controller
{
    public function __construct(
        private CurrentCompany $current,
        private PayrollAccess $access,
        private ManagePayroll $manage,
        private ManagePayrollRates $rates,
        private PayrollList $list,
        private PayrollPresenter $present,
        private Erp $erp,
    ) {}

    public function index(): JsonResponse
    {
        $this->access->authorize();

        return response()->json($this->list->months());
    }

    public function store(Request $request): JsonResponse
    {
        $this->access->authorize();

        return $this->answer($request, $this->manage->start($this->company(), $request->user(), $request->validate(PayrollRules::month())['month']), 201);
    }

    public function show(Request $request, Payroll $payroll): JsonResponse
    {
        $this->access->authorize();

        return $this->answer($request, $payroll);
    }

    public function refresh(Request $request, Payroll $payroll): JsonResponse
    {
        $this->access->authorize();

        return $this->answer($request, $this->manage->refresh($this->company(), $payroll));
    }

    public function approve(Request $request, Payroll $payroll): JsonResponse
    {
        $this->access->authorize();

        return $this->answer($request, $this->manage->approve($this->company(), $payroll, $request->user()));
    }

    public function reopen(Request $request, Payroll $payroll): JsonResponse
    {
        $this->access->authorize();

        return $this->answer($request, $this->manage->reopen($payroll, $request->user()));
    }

    public function pay(Request $request, Payroll $payroll): JsonResponse
    {
        $this->access->authorize();

        return $this->answer($request, $this->manage->pay($payroll, $request->user(), $request->validate(PayrollRules::payout())));
    }

    public function destroy(Request $request, Payroll $payroll): Response
    {
        $this->access->authorize();
        $this->manage->delete($payroll, $request->user());

        return response()->noContent();
    }

    public function export(Request $request, Payroll $payroll, PayrollExport $export): Response
    {
        $this->access->authorize();
        $content = $export->csv($payroll);
        AuditLog::record($request->user(), 'erp.payroll_exported', $payroll, ['month' => $payroll->month->format('Y-m')]);

        return response($content, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function storeLine(Request $request, Payslip $payslip): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $payslip->user_id);

        return $this->slip($request, $this->manage->addLine($this->company(), $payslip, $request->user(), $request->validate(PayrollRules::line())), 201);
    }

    public function destroyLine(Request $request, Payslip $payslip, PayslipLine $line): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $payslip->user_id);

        return $this->slip($request, $this->manage->removeLine($this->company(), $payslip, $line, $request->user()));
    }

    public function setAdvance(Request $request, Payslip $payslip): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $payslip->user_id);
        $amount = $request->validate(PayrollRules::advance())['amount'];

        return $this->slip($request, $this->manage->setAdvance($this->company(), $payslip, $request->user(), $amount === null ? null : (string) $amount));
    }

    public function setOvertime(Request $request, Payslip $payslip): JsonResponse
    {
        $this->access->authorizeChange($request->user(), $payslip->user_id);

        return $this->slip($request, $this->manage->setOvertime($this->company(), $payslip, $request->user(), $request->validate(PayrollRules::overtime())));
    }

    /** The month as the file Saudi banks take, and who it leaves out. */
    public function checkWages(Payroll $payroll, WagesFile $file): JsonResponse
    {
        $this->access->authorize();

        return response()->json(['data' => $file->check($payroll)]);
    }

    public function wages(Request $request, Payroll $payroll, WagesFile $file): Response
    {
        $this->access->authorize();
        $day = $request->validate(PayrollRules::valueDate())['day'];
        $check = $file->check($payroll);
        abort_unless($check !== null && $check['ready'] && $check['people'] > 0, 404);
        $content = $file->content($payroll, $day);
        AuditLog::record($request->user(), 'erp.payroll_exported', $payroll, ['month' => $payroll->month->format('Y-m')]);

        return response($content, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function updateRules(Request $request): JsonResponse
    {
        $this->access->authorize();
        $this->rates->rules($this->company(), $request->user(), $request->validate(PayrollRules::rules()));

        return $this->rules();
    }

    public function updateWagesFile(Request $request): JsonResponse
    {
        $this->access->authorize();
        $this->rates->wagesFile($this->company(), $request->user(), $request->validate(PayrollRules::wagesFile()));

        return $this->rules();
    }

    /** A person's own payslips. */
    public function mine(Request $request): JsonResponse
    {
        return response()->json($this->list->mine($request->user()));
    }

    /** Their own contracts, latest first. */
    public function contracts(Request $request, ContractList $contracts): JsonResponse
    {
        return response()->json(['data' => $contracts->mine($request->user())]);
    }

    public function pdf(Request $request, Payslip $payslip, PayslipPdf $pdf): Response
    {
        $own = $payslip->user_id === $request->user()->id && $payslip->payroll->status !== PayrollStatus::Draft;
        abort_unless($own || $this->access->runs(), 403);

        return response($pdf->render($payslip, $this->company(), $request->user()), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    public function settings(): JsonResponse
    {
        $this->access->authorize();

        return $this->rules();
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $this->access->authorize();
        $this->rates->settings($this->company(), $request->user(), $request->validate(PayrollRules::settings()));

        return $this->rules();
    }

    public function storeRate(Request $request): JsonResponse
    {
        $this->access->authorize();
        $rate = $this->rates->save($this->company(), $request->user(), $request->validate(PayrollRules::rate($request->string('scheme')->toString())));

        return response()->json(['data' => $this->present->rate($rate)], 201);
    }

    public function destroyRate(Request $request, PayrollRate $payrollRate): Response
    {
        $this->access->authorize();
        $this->rates->delete($this->company(), $payrollRate, $request->user());

        return response()->noContent();
    }

    public function review(Request $request): JsonResponse
    {
        $this->access->authorize();
        $this->rates->review($this->company(), $request->user(), $request->validate(PayrollRules::review())['reviewer']);

        return $this->rules();
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(404);
    }

    private function rules(): JsonResponse
    {
        return response()->json(['data' => $this->list->rules($this->erp->settings($this->company()))]);
    }

    private function answer(Request $request, Payroll $payroll, int $status = 200): JsonResponse
    {
        ['payroll' => $month, 'payslips' => $slips] = $this->list->month($payroll, $request->user());

        return response()->json(['data' => [...$month, 'payslips' => $slips]], $status);
    }

    private function slip(Request $request, Payslip $payslip, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->payslip($payslip->load(['lines', 'user:id,name,avatar_url', 'payroll']), $request->user())], $status);
    }
}
