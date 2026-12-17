<?php

namespace App\Domain\Identity\Data;

use App\Domain\Identity\Enums\SocialProvider;

/**
 * What Taskora needs from a Google or Microsoft account, whichever way it
 * arrived (web redirect, or later a mobile ID token).
 */
final readonly class SocialProfile
{
    public function __construct(
        public SocialProvider $provider,
        public string $id,
        public ?string $email,
        public ?string $name,
        public ?string $avatarUrl,
        public bool $emailVerified,
    ) {}
}
