<?php

namespace App\Domain\Meetings\Providers;

use RuntimeException;

/**
 * The online meeting service said no, or couldn't be reached. The reason
 * is one of a few words the screens translate; the message never holds
 * the company's secret or tokens.
 */
class ProviderException extends RuntimeException
{
    /** The app's details are wrong or its secret expired. */
    public const CREDENTIALS = 'credentials';

    /** The organizer's sign-in stopped working. */
    public const ORGANIZER = 'organizer';

    /** The account lacks a permission the call needs. */
    public const PERMISSION = 'permission';

    /** The service asked us to slow down and kept asking. */
    public const THROTTLED = 'throttled';

    /** The service couldn't be reached or failed. */
    public const UNAVAILABLE = 'unavailable';

    /** The meeting isn't there (any more). */
    public const NOT_FOUND = 'not_found';

    /** Anything else the service refused. */
    public const REJECTED = 'rejected';

    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct(trim('Online meetings: '.$reason.' '.$detail));
    }
}
