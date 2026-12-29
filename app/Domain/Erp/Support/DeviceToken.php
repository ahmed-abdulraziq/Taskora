<?php

namespace App\Domain\Erp\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * The secret that tells one browser or phone from another when clocking
 * in. A browser keeps it in an encrypted cookie its scripts can't read;
 * the phone app sends it in a header.
 */
class DeviceToken
{
    public const COOKIE = 'attendance_device';

    public const HEADER = 'X-Attendance-Device';

    /** As long as browsers keep a cookie; each clock-in starts it again. */
    private const MINUTES = 400 * 24 * 60;

    public static function of(Request $request): ?string
    {
        $token = $request->is('api/*') ? $request->header(self::HEADER) : $request->cookie(self::COOKIE);

        return is_string($token) && preg_match('/^[A-Za-z0-9]{64}$/', $token) === 1 ? $token : null;
    }

    public static function make(): string
    {
        return Str::random(64);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function keep(string $token): void
    {
        Cookie::queue(self::COOKIE, $token, self::MINUTES);
    }
}
