<?php

namespace App\Domain\Erp\Enums;

use App\Domain\Tasks\Enums\RepeatFrequency;
use Carbon\CarbonImmutable;

/**
 * Which whole months a repeating statement says it's for.
 */
enum StatementCovers: string
{
    // Paid ahead: from the month it's made in.
    case Current = 'current';
    // Paid after: up to the month before it.
    case Previous = 'previous';

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    public function period(CarbonImmutable $day, RepeatFrequency $frequency): array
    {
        $months = match ($frequency) {
            RepeatFrequency::Quarterly => 3,
            RepeatFrequency::Yearly => 12,
            default => 1,
        };
        $month = $day->startOfMonth();
        $from = $this === self::Current ? $month : $month->subMonthsNoOverflow($months);

        return [$from, $from->addMonthsNoOverflow($months)->subDay()];
    }
}
