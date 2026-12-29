<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Queries\PayrollPresenter;
use App\Domain\Shared\Enums\Locale;
use App\Models\User;
use App\Support\Pdf\PdfRenderer;

/**
 * An end-of-service settlement as a PDF to sign, in the reader's language.
 */
class SettlementPdf
{
    public function __construct(private PdfRenderer $renderer, private PayrollPresenter $present, private Erp $erp) {}

    public function render(Settlement $settlement, Company $company, User $reader): string
    {
        $rtl = Locale::from(app()->getLocale())->direction() === 'rtl';
        $title = __('erp.settlement.title');

        return $this->renderer->render(view('erp.settlement', [
            'it' => $this->present->settlement($settlement->loadMissing('user'), $reader),
            'company' => $company,
            'legal' => $this->erp->settings($company)->legal,
            'title' => $title,
            'rtl' => $rtl,
        ])->render(), $title, $rtl);
    }

    public static function fileName(Settlement $settlement): string
    {
        return 'settlement-'.$settlement->left_on->toDateString().'-'.$settlement->id.'.pdf';
    }
}
