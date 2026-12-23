<?php

namespace App\Domain\Erp\Enums;

enum ContractKind: string
{
    case Open = 'open';
    case Fixed = 'fixed';
}
