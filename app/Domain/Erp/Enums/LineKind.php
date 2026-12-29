<?php

namespace App\Domain\Erp\Enums;

enum LineKind: string
{
    // From the catalogue, or typed in.
    case Item = 'item';
    // Approved hours, linked to the time entries they bill.
    case Hours = 'hours';
    // An approved expense charged to the client.
    case Expense = 'expense';
}
