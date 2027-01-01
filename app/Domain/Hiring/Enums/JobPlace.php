<?php

namespace App\Domain\Hiring\Enums;

enum JobPlace: string
{
    case Office = 'office';
    case Hybrid = 'hybrid';
    case Remote = 'remote';
}
