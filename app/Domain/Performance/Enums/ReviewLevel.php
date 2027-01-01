<?php

namespace App\Domain\Performance\Enums;

/**
 * The manager's own judgement, never worked out from the numbers.
 */
enum ReviewLevel: string
{
    case Exceeds = 'exceeds';
    case Meets = 'meets';
    case Partly = 'partly';
    case Below = 'below';
}
