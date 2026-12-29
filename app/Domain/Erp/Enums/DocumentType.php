<?php

namespace App\Domain\Erp\Enums;

/**
 * The kinds of document the ERP makes. Tax invoices and credit notes join
 * here once the tax authority integrations are built.
 */
enum DocumentType: string
{
    case Quote = 'quote';
    // "كشف مستحقات": what a client owes. Never called an invoice, as only
    // the tax authority's e-invoice is one.
    case Statement = 'statement';

    public function prefix(): string
    {
        return match ($this) {
            self::Quote => 'QT',
            self::Statement => 'ST',
        };
    }
}
