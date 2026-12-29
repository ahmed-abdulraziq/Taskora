<?php

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Data\SocialProfile;
use App\Domain\Identity\Enums\SocialProvider;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use stdClass;
use Throwable;
use UnexpectedValueException;

/**
 * Checks an ID token that the mobile app got from Google or Microsoft's
 * own sign-in (T-106, T-702): signed by the provider (its published
 * keys), not expired, issued by it, and meant for one of Taskora's
 * client IDs. Gives back the same profile as the web sign-in.
 */
class IdTokens
{
    public const KEYS = [
        'google' => 'https://www.googleapis.com/oauth2/v3/certs',
        'microsoft' => 'https://login.microsoftonline.com/common/discovery/v2.0/keys',
    ];

    /** Seconds of clock difference allowed. */
    private const LEEWAY = 60;

    /**
     * @throws InvalidIdToken
     */
    public function profile(SocialProvider $provider, string $idToken): SocialProfile
    {
        $claims = $this->decode($provider, $idToken);

        $audience = is_string($claims->aud ?? null) ? $claims->aud : '';

        if (! in_array($audience, $this->clientIds($provider), true)) {
            throw new InvalidIdToken('audience');
        }

        return match ($provider) {
            SocialProvider::Google => $this->google($claims),
            SocialProvider::Microsoft => $this->microsoft($claims),
        };
    }

    /**
     * The web client ID and the mobile ones (iOS, Android), any of which
     * a token may be for.
     *
     * @return list<string>
     */
    public function clientIds(SocialProvider $provider): array
    {
        $ids = [config("services.{$provider->value}.client_id"), ...explode(',', (string) config("services.{$provider->value}.mobile_client_ids"))];

        return array_values(array_filter(array_map(fn ($id) => is_string($id) ? trim($id) : '', $ids)));
    }

    private function decode(SocialProvider $provider, string $idToken): stdClass
    {
        $previous = [JWT::$leeway, JWT::$timestamp];
        JWT::$leeway = self::LEEWAY;
        JWT::$timestamp = now()->getTimestamp();

        try {
            try {
                return JWT::decode($idToken, JWK::parseKeySet($this->keys($provider), 'RS256'));
            } catch (UnexpectedValueException $e) {
                // Signed with a key newer than the cached ones: fetch once more.
                if (! str_contains($e->getMessage(), '"kid"')) {
                    throw $e;
                }

                Cache::forget($this->cacheKey($provider));

                return JWT::decode($idToken, JWK::parseKeySet($this->keys($provider), 'RS256'));
            }
        } catch (InvalidIdToken $e) {
            throw $e;
        } catch (Throwable) {
            throw new InvalidIdToken('signature');
        } finally {
            [JWT::$leeway, JWT::$timestamp] = $previous;
        }
    }

    /**
     * The provider's published signing keys, kept for an hour.
     *
     * @return array<string, mixed>
     */
    private function keys(SocialProvider $provider): array
    {
        /** @var array<string, mixed> $keys */
        $keys = Cache::remember($this->cacheKey($provider), 3600, function () use ($provider) {
            $response = Http::timeout(10)->acceptJson()->get(self::KEYS[$provider->value]);
            $json = $response->successful() ? $response->json() : null;

            if (! is_array($json) || ! isset($json['keys'])) {
                throw new InvalidIdToken('keys');
            }

            return $json;
        });

        return $keys;
    }

    private function cacheKey(SocialProvider $provider): string
    {
        return 'id-token-keys:'.$provider->value;
    }

    private function google(stdClass $claims): SocialProfile
    {
        $issuer = $claims->iss ?? null;

        if (! in_array($issuer, ['accounts.google.com', 'https://accounts.google.com'], true) || ! is_string($claims->sub ?? null)) {
            throw new InvalidIdToken('issuer');
        }

        $verified = $claims->email_verified ?? false;

        return new SocialProfile(
            provider: SocialProvider::Google,
            id: $claims->sub,
            email: is_string($claims->email ?? null) ? $claims->email : null,
            name: is_string($claims->name ?? null) ? $claims->name : null,
            avatarUrl: is_string($claims->picture ?? null) ? $claims->picture : null,
            emailVerified: $verified === true || $verified === 'true',
        );
    }

    /**
     * Work, school and personal accounts: the issuer names the account's
     * tenant. The account's object ID is what the web sign-in keeps.
     */
    private function microsoft(stdClass $claims): SocialProfile
    {
        $tenant = is_string($claims->tid ?? null) ? $claims->tid : '';
        $configured = (string) config('services.microsoft.tenant', 'common');
        $id = $claims->oid ?? null;

        if (($claims->iss ?? null) !== "https://login.microsoftonline.com/{$tenant}/v2.0"
            || ! in_array($configured, ['common', 'organizations', 'consumers', $tenant], true)
            || ! is_string($id)) {
            throw new InvalidIdToken('issuer');
        }

        $email = $claims->email ?? $claims->preferred_username ?? null;

        return new SocialProfile(
            provider: SocialProvider::Microsoft,
            id: $id,
            email: is_string($email) && str_contains($email, '@') ? $email : null,
            name: is_string($claims->name ?? null) ? $claims->name : null,
            avatarUrl: null,
            emailVerified: false,
        );
    }
}
