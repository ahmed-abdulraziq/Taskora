<?php

namespace App\Domain\Companies\Enums;

enum MemberStatus: string
{
    case Active = 'active';
    case Deactivated = 'deactivated';
}
