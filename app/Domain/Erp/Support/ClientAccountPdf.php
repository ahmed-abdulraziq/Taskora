<?php

namespace App\Domain\Erp\Support;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Queries\ClientAccount;
use App\Domain\Shared\Enums\Locale;
use App\Support\Pdf\PdfRenderer;

/**
 * A client's account to send them, in the reader's language.
 */
class ClientAccountPdf
{
    public function __construct(private PdfRenderer $renderer, private ClientAccount $account, private Erp $erp) {}

    public function render(Company $company, Client $client, string $from, string $to): string
    {
        $rtl = Locale::from(app()->getLocale())->direction() === 'rtl';
        $settings = $this->erp->settings($company);
        $title = __('erp.account.title').' - '.$client->name;

        return $this->renderer->render(view('erp.account', [
            'account' => $this->account->for($client, $from, $to),
            'client' => $client,
            'company' => $company,
            'legal' => $settings->legal,
            'currency' => $settings->currency,
            'from' => $from,
            'to' => $to,
            'title' => $title,
            'rtl' => $rtl,
        ])->render(), $title, $rtl);
    }
}
