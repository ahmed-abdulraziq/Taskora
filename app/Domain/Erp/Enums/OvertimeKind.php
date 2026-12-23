<?php

namespace App\Domain\Erp\Enums;

/**
 * When extra hours were worked, which is what sets their rate.
 */
enum OvertimeKind: string
{
    case Day = 'day';
    case Night = 'night';
    /** The week's days off and public holidays. */
    case Rest = 'rest';
}
