<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Queries\StockPresenter;
use App\Domain\Shared\Enums\Locale;
use App\Support\Pdf\PdfRenderer;

/**
 * A purchase order to send the supplier, in the reader's language.
 */
class PurchasePdf
{
    public function __construct(private PdfRenderer $renderer, private StockPresenter $present, private Erp $erp) {}

    public function render(Purchase $purchase, Company $company): string
    {
        $rtl = Locale::from(app()->getLocale())->direction() === 'rtl';
        $title = __('erp.purchase.title').($purchase->number ? ' '.$purchase->number : '');

        return $this->renderer->render(view('erp.purchase', [
            'it' => $this->present->purchaseDetails($purchase),
            'company' => $company,
            'legal' => $this->erp->settings($company)->legal,
            'title' => $title,
            'rtl' => $rtl,
        ])->render(), $title, $rtl);
    }

    public static function fileName(Purchase $purchase): string
    {
        return ($purchase->number ?? 'purchase-'.$purchase->id).'.pdf';
    }
}
