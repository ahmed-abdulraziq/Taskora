<?php

namespace App\Domain\Erp\Enums;

enum RepaymentMethod: string
{
    case Salary = 'salary';
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Other = 'other';
}
