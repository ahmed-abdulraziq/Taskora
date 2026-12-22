<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Facades\Hash;

/**
 * Every seeded person signs in with "password". Hashing it once keeps
 * thousands of people quick to create.
 */
class Passwords
{
    private static ?string $hash = null;

    public static function hash(): string
    {
        return self::$hash ??= Hash::make('password');
    }
}
