<?php

namespace App\Domain\Erp\Enums;

/**
 * A draft is worked out again as often as needed. An approved one shows
 * to its people, and a paid one never changes.
 */
enum PayrollStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';
    case Paid = 'paid';
}
