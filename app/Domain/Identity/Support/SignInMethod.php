<?php

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Enums\SocialProvider;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * How the current session was signed in: with a password, or with Google
 * or Microsoft (T-121). Companies can require one of the providers, and
 * two-factor only matters for password sign-ins.
 *
 * The social callback says which provider is coming; the Login event then
 * writes it into the session. A "remember me" sign-in counts as the way
 * the user last signed in by typing something.
 */
final class SignInMethod
{
    public const PASSWORD = 'password';

    /** An API token won by signing in with a provider carries "via:google". */
    public const TOKEN_PREFIX = 'via:';

    private const SESSION = 'auth_via';

    private const PENDING = 'auth.pending_via';

    // The provider's answer must be used within this many seconds.
    private const PENDING_SECONDS = 600;

    public static function expect(Request $request, User $user, SocialProvider $provider): void
    {
        $request->session()->put(self::PENDING, ['user' => $user->id, 'via' => $provider->value, 'at' => now()->getTimestamp()]);
    }

    public static function signedIn(Request $request, User $user, bool $remembered): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $session = $request->session();

        if ($remembered) {
            $via = $user->last_sign_in_via ?? self::PASSWORD;
        } else {
            $pending = $session->pull(self::PENDING);
            $via = is_array($pending)
                && ($pending['user'] ?? null) === $user->id
                && is_string($pending['via'] ?? null)
                && now()->getTimestamp() - (int) ($pending['at'] ?? 0) <= self::PENDING_SECONDS
                    ? $pending['via']
                    : self::PASSWORD;

            if ($user->last_sign_in_via !== $via) {
                $user->forceFill(['last_sign_in_via' => $via])->saveQuietly();
            }
        }

        $session->put(self::SESSION, $via);
    }

    /**
     * Password unless the session says otherwise; API tokens are only ever
     * made with a password.
     */
    public static function current(Request $request): string
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            foreach ((array) $token->abilities as $ability) {
                if (is_string($ability) && str_starts_with($ability, self::TOKEN_PREFIX)) {
                    return substr($ability, strlen(self::TOKEN_PREFIX));
                }
            }

            return self::PASSWORD;
        }

        $via = $request->hasSession() ? $request->session()->get(self::SESSION) : null;

        return is_string($via) ? $via : self::PASSWORD;
    }
}
