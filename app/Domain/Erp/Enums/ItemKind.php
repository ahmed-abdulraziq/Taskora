<?php

namespace App\Domain\Erp\Enums;

enum ItemKind: string
{
    case Service = 'service';
    case Product = 'product';
}
