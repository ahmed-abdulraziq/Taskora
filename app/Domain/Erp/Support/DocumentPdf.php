<?php

namespace App\Domain\Erp\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Shared\Enums\Locale;
use App\Support\Pdf\PdfRenderer;
use Illuminate\Support\Facades\App;

/**
 * A quote or a statement as a PDF, in the document's own language, which
 * is the client's and not the reader's.
 */
class DocumentPdf
{
    public function __construct(private PdfRenderer $renderer, private ErpPresenter $present) {}

    public function render(ErpDocument $document, Company $company): string
    {
        $document->loadMissing(['client', 'project:id,company_id,key,name', 'lines']);
        $before = App::getLocale();
        App::setLocale($document->language);

        try {
            $rtl = Locale::from($document->language)->direction() === 'rtl';
            $title = __('erp.documents.'.$document->type->value).($document->number ? ' '.$document->number : '');

            return $this->renderer->render(view('erp.document', [
                'document' => [...$this->present->document($document), ...$this->present->documentBody($document)],
                'company' => $company,
                'title' => $title,
                'rtl' => $rtl,
            ])->render(), $title, $rtl);
        } finally {
            App::setLocale($before);
        }
    }

    public static function fileName(ErpDocument $document): string
    {
        return ($document->number ?? $document->type->value.'-draft-'.$document->id).'.pdf';
    }
}
