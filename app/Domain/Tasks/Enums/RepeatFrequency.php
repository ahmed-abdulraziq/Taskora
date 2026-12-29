<?php

namespace App\Domain\Tasks\Enums;

use Carbon\CarbonImmutable;

/**
 * How often a task repeats. Daily means every work day of the company.
 */
enum RepeatFrequency: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Biweekly = 'biweekly';
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Yearly = 'yearly';

    /**
     * The day $steps turns after $anchor. A month without that day uses
     * its last one.
     */
    public function after(CarbonImmutable $anchor, int $steps): CarbonImmutable
    {
        return match ($this) {
            self::Daily => $anchor->addDays($steps),
            self::Weekly => $anchor->addWeeks($steps),
            self::Biweekly => $anchor->addWeeks(2 * $steps),
            self::Monthly => $anchor->addMonthsNoOverflow($steps),
            self::Quarterly => $anchor->addMonthsNoOverflow(3 * $steps),
            self::Yearly => $anchor->addMonthsNoOverflow(12 * $steps),
        };
    }
}
