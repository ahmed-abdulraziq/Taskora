<?php

namespace App\Domain\Erp\Enums;

enum PaymentMethod: string
{
    case Transfer = 'transfer';
    case Cash = 'cash';
    case Card = 'card';
    case Cheque = 'cheque';
    case Other = 'other';
}
