<?php

namespace App\Domain\Meetings\Providers;

/**
 * The account an admin signed in with to make meetings in.
 */
final readonly class OrganizerAccount
{
    public function __construct(
        public string $id,
        public string $email,
        public string $name,
        public string $refreshToken,
    ) {}
}
