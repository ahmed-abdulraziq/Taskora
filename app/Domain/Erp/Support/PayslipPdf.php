<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Queries\PayrollPresenter;
use App\Domain\Shared\Enums\Locale;
use App\Models\User;
use App\Support\Pdf\PdfRenderer;
use Carbon\CarbonImmutable;

/**
 * A payslip as a PDF, in the reader's language.
 */
class PayslipPdf
{
    public function __construct(private PdfRenderer $renderer, private PayrollPresenter $present, private Erp $erp) {}

    public function render(Payslip $slip, Company $company, User $reader): string
    {
        $locale = app()->getLocale();
        $rtl = Locale::from($locale)->direction() === 'rtl';
        $month = CarbonImmutable::parse($slip->payroll->month->toDateString())->settings(['locale' => $locale])->isoFormat('MMMM YYYY');
        $title = __('erp.payslip.title').' '.$month;

        return $this->renderer->render(view('erp.payslip', [
            'slip' => $this->present->payslip($slip->loadMissing(['lines', 'user', 'payroll']), $reader),
            'company' => $company,
            'legal' => $this->erp->settings($company)->legal,
            'month' => $month,
            'title' => $title,
            'rtl' => $rtl,
        ])->render(), $title, $rtl);
    }

    public static function fileName(Payslip $slip): string
    {
        return 'payslip-'.$slip->payroll->month->format('Y-m').'-'.$slip->id.'.pdf';
    }
}
