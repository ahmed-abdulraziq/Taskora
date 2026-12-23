<?php

namespace App\Domain\Erp\Enums;

enum LeavePart: string
{
    case Full = 'full';
    case Morning = 'morning';
    case Afternoon = 'afternoon';
}
