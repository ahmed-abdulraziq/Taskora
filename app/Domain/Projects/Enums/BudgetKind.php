<?php

namespace App\Domain\Projects\Enums;

/**
 * What a project's budget counts.
 */
enum BudgetKind: string
{
    case Hours = 'hours';
    // What the project costs the company, in the ERP's currency.
    case Amount = 'amount';
}
