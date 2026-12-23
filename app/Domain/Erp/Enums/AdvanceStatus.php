<?php

namespace App\Domain\Erp\Enums;

enum AdvanceStatus: string
{
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    // The person has the money and pays it back.
    case Paid = 'paid';
    case Settled = 'settled';
}
