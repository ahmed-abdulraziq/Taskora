<?php

namespace App\Domain\Meetings\Providers;

use Carbon\CarbonImmutable;

/**
 * An online meeting on the service: its id there and its join link.
 */
final readonly class OnlineMeeting
{
    public function __construct(
        public ?string $externalId,
        public string $joinUrl,
        public ?string $title = null,
        public ?CarbonImmutable $startsAt = null,
        public ?CarbonImmutable $endsAt = null,
    ) {}
}
