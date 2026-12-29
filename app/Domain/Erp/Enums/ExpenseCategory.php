<?php

namespace App\Domain\Erp\Enums;

enum ExpenseCategory: string
{
    case Travel = 'travel';
    case Meals = 'meals';
    case Software = 'software';
    case Equipment = 'equipment';
    case Materials = 'materials';
    case Subcontractor = 'subcontractor';
    case Office = 'office';
    case Marketing = 'marketing';
    case Fees = 'fees';
    case Other = 'other';
}
