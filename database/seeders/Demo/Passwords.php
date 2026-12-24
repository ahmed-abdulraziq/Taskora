<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Facades\Hash;

/**
 * Every seeded person signs in with SEED_PASSWORD, or "password" when it
 * isn't set. Hashing it once keeps thousands of people quick to create.
 */
class Passwords
{
    private const PUBLIC = 'password';

    /** @var array<string, string> */
    private static array $hashes = [];

    public static function hash(): string
    {
        return self::$hashes[self::plain()] ??= Hash::make(self::plain());
    }

    /** Whether the password is the server's own, not the one everyone can read here. */
    public static function isPrivate(): bool
    {
        return self::plain() !== self::PUBLIC;
    }

    private static function plain(): string
    {
        $password = config('taskora.seed_password');

        return is_string($password) && $password !== '' ? $password : self::PUBLIC;
    }
}
