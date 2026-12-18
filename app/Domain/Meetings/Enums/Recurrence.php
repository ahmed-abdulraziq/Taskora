<?php

namespace App\Domain\Meetings\Enums;

/**
 * How a series repeats. Daily means every work day of the company.
 */
enum Recurrence: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Biweekly = 'biweekly';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
