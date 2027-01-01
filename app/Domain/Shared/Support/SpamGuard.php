<?php

namespace App\Domain\Shared\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Tells robots from people on the public forms, beside Turnstile and the
 * rate limits: a field people don't see, and the moment the page was
 * opened, which the page sends back. What a robot sends is dropped
 * without saying so.
 */
class SpamGuard
{
    /** The field people don't see. */
    public const TRAP = 'website';

    /** Nobody reads and fills in a form faster than this. */
    public const SECONDS = 3;

    public static function stamp(): string
    {
        return Crypt::encryptString((string) now()->getTimestamp());
    }

    public static function isRobot(Request $request): bool
    {
        if (filled($request->input(self::TRAP))) {
            return true;
        }

        try {
            $opened = (int) Crypt::decryptString($request->string('opened')->toString());
        } catch (DecryptException) {
            return true;
        }

        return now()->getTimestamp() - $opened < self::SECONDS;
    }
}
