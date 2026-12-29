<?php

namespace App\Domain\Files\Storage;

use RuntimeException;

/**
 * A company's own storage said no, or couldn't be reached. The reason is
 * one of a few words the screens translate; the message never holds a key
 * or a token.
 */
class StorageException extends RuntimeException
{
    /** The key is wrong, or the sign-in stopped working. */
    public const CREDENTIALS = 'credentials';

    /** The key or account may not do this. */
    public const PERMISSION = 'permission';

    /** The bucket, container or folder isn't there. */
    public const PLACE = 'place';

    /** The bucket is in another region. */
    public const REGION = 'region';

    public const FULL = 'full';

    public const TOO_BIG = 'too_big';

    public const THROTTLED = 'throttled';

    public const UNAVAILABLE = 'unavailable';

    /** The file isn't there (any more). */
    public const NOT_FOUND = 'not_found';

    /** Anything else it refused. */
    public const REJECTED = 'rejected';

    /** Reasons that stay until someone at the company does something. */
    public const NEEDS_ATTENTION = [self::CREDENTIALS, self::PERMISSION, self::PLACE, self::REGION, self::FULL];

    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct(trim('Company storage: '.$reason.' '.$detail));
    }

    public function needsAttention(): bool
    {
        return in_array($this->reason, self::NEEDS_ATTENTION, true);
    }
}
