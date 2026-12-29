<?php

namespace App\Domain\Meetings\Providers;

use Carbon\CarbonImmutable;

/**
 * What the service needs to make or move an online meeting.
 */
final readonly class MeetingDetails
{
    public function __construct(
        public string $title,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}
}
