<?php

namespace App\Domain\Meetings\Summaries;

use RuntimeException;

/**
 * No draft came back; the reason is a key of meetings.summary.errors.
 */
class SummaryException extends RuntimeException
{
    public const UNAVAILABLE = 'unavailable';

    public const REFUSED = 'refused';

    public const UNUSABLE = 'unusable';

    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
