<?php

namespace App\Domain\Meetings\Providers;

use Carbon\CarbonImmutable;

/**
 * One run of an online meeting and who was there.
 */
final readonly class AttendanceReport
{
    /**
     * @param  list<AttendanceRecord>  $records
     */
    public function __construct(
        public CarbonImmutable $startedAt,
        public CarbonImmutable $endedAt,
        public array $records,
    ) {}
}
