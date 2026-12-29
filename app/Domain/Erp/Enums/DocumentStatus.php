<?php

namespace App\Domain\Erp\Enums;

/**
 * Draft → Issued. A quote then gets the client's answer (Accepted or
 * Rejected); a statement can be cancelled (Void). "Expired", "overdue" and
 * "paid" aren't stored: they follow from the dates and the payments.
 */
enum DocumentStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Void = 'void';
}
