<?php

namespace App\Domain\Identity\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Hands a sign-in made on the web over to the phone app (T-702), so Google,
 * Microsoft and passkeys work there with nothing to set up: the app opens
 * the web's own sign-in, and gets back a code that it swaps for a token.
 *
 * The code goes through a link any app on the phone could catch, so it is
 * worth nothing alone: it is good once, for two minutes, and only with the
 * secret whose SHA-256 the app sent at the start (PKCE, RFC 7636).
 */
final class AppSignIn
{
    /** Where the app waits for the answer (its scheme is in app.config.ts). */
    public const REDIRECT = 'taskora://signed-in';

    private const SECONDS = 120;

    public static function allows(string $redirect): bool
    {
        return $redirect === self::REDIRECT
            // Expo Go, while developing, has an address of its own.
            || (app()->environment('local', 'testing') && str_starts_with($redirect, 'exp://'));
    }

    public static function code(User $user, string $via, string $challenge): string
    {
        $code = Str::random(64);
        Cache::put(self::key($code), ['user' => $user->id, 'via' => $via, 'challenge' => $challenge], self::SECONDS);

        return $code;
    }

    /**
     * @return array{user: User, via: string}|null
     */
    public static function redeem(string $code, string $verifier): ?array
    {
        // Gone at the first try, right or wrong.
        $kept = Cache::pull(self::key($code));

        if (! is_array($kept) || ! hash_equals((string) $kept['challenge'], self::challenge($verifier))) {
            return null;
        }

        $user = User::query()->whereKey($kept['user'])->first();

        return $user ? ['user' => $user, 'via' => (string) $kept['via']] : null;
    }

    public static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private static function key(string $code): string
    {
        return 'app-sign-in:'.hash('sha256', $code);
    }
}
