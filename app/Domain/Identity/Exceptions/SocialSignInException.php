<?php

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

/**
 * A Google or Microsoft sign-in or link that can't go ahead. The reason is
 * a key in lang/{ar,en}/identity.php, shown to the user as is.
 */
class SocialSignInException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $provider = '')
    {
        parent::__construct(__('identity.'.$reason, ['provider' => $provider]));
    }
}
