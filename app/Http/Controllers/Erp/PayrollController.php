<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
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
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\PayrollRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Each month's payroll with its rates, for whoever runs it, and everyone's
 * own payslips.
 */
class PayrollController extends Controller
{
    public function __construct(
        private PayrollAccess $access,
        private ManagePayroll $manage,
        private ManagePayrollRates $rates,
        private PayrollPresenter $present,
        private PayrollList $list,
        private Erp $erp,
    ) {}

    public function index(Company $company, CompanyCalendar $calendar): Response
    {
        $this->access->authorize();
        $taken = Payroll::query()->pluck('month')->map(fn ($month) => substr((string) $month, 0, 7))->all();
        $today = $calendar->today();

        return Inertia::render('erp/payroll/index', [
            'payrolls' => $this->list->months(),
            // This month and the five before it, where none was started.
            'months' => array_values(array_diff(array_map(fn (int $i) => $today->startOfMonth()->subMonths($i)->format('Y-m'), range(0, 5)), $taken)),
            'settings' => $this->present->settings($this->erp->settings($company)),
        ]);
    }

    public function store(Request $request, Company $company): RedirectResponse
    {
        $this->access->authorize();
        $payroll = $this->manage->start($company, $request->user(), $request->validate(PayrollRules::month())['month']);

        return to_route('erp.payroll.show', [$company, $payroll]);
    }

    public function show(Request $request, Company $company, Payroll $payroll, WagesFile $wages): Response
    {
        $this->access->authorize();

        return Inertia::render('erp/payroll/show', [
            ...$this->list->month($payroll, $request->user()),
            'wages' => $wages->check($payroll),
            'settings' => $this->present->settings($this->erp->settings($company)),
        ]);
    }

    public function refresh(Company $company, Payroll $payroll): RedirectResponse
    {
        $this->access->authorize();
        $this->manage->refresh($company, $payroll);

        return $this->done('payroll_refreshed');
    }

    public function approve(Request $request, Company $company, Payroll $payroll): RedirectResponse
    {
        $this->access->authorize();
        $this->manage->approve($company, $payroll, $request->user());

        return $this->done('payroll_approved');
    }

    public function reopen(Request $request, Company $company, Payroll $payroll): RedirectResponse
    {
        $this->access->authorize();
        $this->manage->reopen($payroll, $request->user());

        return $this->done('payroll_reopened');
    }

    public function pay(Request $request, Company $company, Payroll $payroll): RedirectResponse
    {
        $this->access->authorize();
        $this->manage->pay($payroll, $request->user(), $request->validate(PayrollRules::payout()));

        return $this->done('payroll_paid');
    }

    public function destroy(Request $request, Company $company, Payroll $payroll): RedirectResponse
    {
        $this->access->authorize();
        $this->manage->delete($payroll, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.payroll.payroll_deleted')]);

        return to_route('erp.payroll.index', $company);
    }

    public function export(Request $request, Company $company, Payroll $payroll, PayrollExport $export): StreamedResponse
    {
        $this->access->authorize();
        $content = $export->csv($payroll);
        // It holds everyone's bank account, so taking it out is recorded.
        AuditLog::record($request->user(), 'erp.payroll_exported', $payroll, ['month' => $payroll->month->format('Y-m')]);

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, 'payroll-'.$payroll->month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function storeLine(Request $request, Company $company, Payslip $payslip): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $payslip->user_id);
        $this->manage->addLine($company, $payslip, $request->user(), $request->validate(PayrollRules::line()));

        return $this->done('saved');
    }

    public function destroyLine(Request $request, Company $company, Payslip $payslip, PayslipLine $line): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $payslip->user_id);
        $this->manage->removeLine($company, $payslip, $line, $request->user());

        return $this->done('saved');
    }

    public function setAdvance(Request $request, Company $company, Payslip $payslip): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $payslip->user_id);
        $amount = $request->validate(PayrollRules::advance())['amount'];
        $this->manage->setAdvance($company, $payslip, $request->user(), $amount === null ? null : (string) $amount);

        return $this->done('saved');
    }

    public function setOvertime(Request $request, Company $company, Payslip $payslip): RedirectResponse
    {
        $this->access->authorizeChange($request->user(), $payslip->user_id);
        $this->manage->setOvertime($company, $payslip, $request->user(), $request->validate(PayrollRules::overtime()));

        return $this->done('saved');
    }

    /** The month as the file Saudi banks take. */
    public function wages(Request $request, Company $company, Payroll $payroll, WagesFile $file): StreamedResponse
    {
        $this->access->authorize();
        $day = $request->validate(PayrollRules::valueDate())['day'];
        $check = $file->check($payroll);
        abort_unless($check !== null && $check['ready'] && $check['people'] > 0, 404);
        $content = $file->content($payroll, $day);
        AuditLog::record($request->user(), 'erp.payroll_exported', $payroll, ['month' => $payroll->month->format('Y-m')]);

        return response()->streamDownload(function () use ($content) {
            echo $content;
        }, 'wages-'.$payroll->month->format('Y-m').'.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function updateRules(Request $request, Company $company): RedirectResponse
    {
        $this->access->authorize();
        $this->rates->rules($company, $request->user(), $request->validate(PayrollRules::rules()));

        return $this->done('rate_saved');
    }

    public function updateWagesFile(Request $request, Company $company): RedirectResponse
    {
        $this->access->authorize();
        $this->rates->wagesFile($company, $request->user(), $request->validate(PayrollRules::wagesFile()));

        return $this->done('saved');
    }

    /** Everyone's own: their contracts, and payslips once approved. */
    public function mine(Request $request, ContractList $contracts): Response
    {
        return Inertia::render('erp/payslips', [
            'contracts' => $contracts->mine($request->user()),
            'payslips' => $this->list->mine($request->user()),
            'settlements' => $this->list->mySettlements($request->user()),
        ]);
    }

    public function pdf(Request $request, Company $company, Payslip $payslip, PayslipPdf $pdf): HttpResponse
    {
        $own = $payslip->user_id === $request->user()->id && $payslip->payroll->status !== PayrollStatus::Draft;
        abort_unless($own || $this->access->runs(), 403);

        return response($pdf->render($payslip, $company, $request->user()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.PayslipPdf::fileName($payslip).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function settings(Company $company, CompanyCalendar $calendar): Response
    {
        $this->access->authorize();

        return Inertia::render('erp/payroll/settings', [
            ...$this->list->rules($this->erp->settings($company)),
            'banks' => array_values(array_unique(WagesFile::BANKS)),
            'today' => $calendar->today()->toDateString(),
        ]);
    }

    public function updateSettings(Request $request, Company $company): RedirectResponse
    {
        $this->access->authorize();
        $this->rates->settings($company, $request->user(), $request->validate(PayrollRules::settings()));

        return $this->done('saved');
    }

    public function storeRate(Request $request, Company $company): RedirectResponse
    {
        $this->access->authorize();
        $this->rates->save($company, $request->user(), $request->validate(PayrollRules::rate($request->string('scheme')->toString())));

        return $this->done('rate_saved');
    }

    public function destroyRate(Request $request, Company $company, PayrollRate $payrollRate): RedirectResponse
    {
        $this->access->authorize();
        $this->rates->delete($company, $payrollRate, $request->user());

        return $this->done('saved');
    }

    public function review(Request $request, Company $company): RedirectResponse
    {
        $this->access->authorize();
        $this->rates->review($company, $request->user(), $request->validate(PayrollRules::review())['reviewer']);

        return $this->done('saved');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.payroll.'.$message)]);

        return back();
    }
}
