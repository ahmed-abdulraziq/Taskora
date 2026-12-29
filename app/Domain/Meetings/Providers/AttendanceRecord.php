<?php

namespace App\Domain\Meetings\Providers;

use Carbon\CarbonImmutable;

/**
 * Someone in an attendance report, with each time they joined and left.
 */
final readonly class AttendanceRecord
{
    /**
     * @param  list<array{joined_at: CarbonImmutable, left_at: CarbonImmutable, seconds: int}>  $intervals
     */
    public function __construct(
        public ?string $email,
        public string $name,
        public ?string $role,
        public array $intervals,
    ) {}
}
