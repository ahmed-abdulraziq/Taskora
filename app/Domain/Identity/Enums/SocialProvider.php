<?php

namespace App\Domain\Identity\Enums;

/**
 * Sign-in providers. Each one is switched on only when its OAuth client is
 * set in .env (see config/services.php), so nothing breaks before the
 * Google and Microsoft apps exist.
 */
enum SocialProvider: string
{
    case Google = 'google';
    case Microsoft = 'microsoft';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::Microsoft => 'Microsoft',
        };
    }

    public function isEnabled(): bool
    {
        return filled(config("services.{$this->value}.client_id"))
            && filled(config("services.{$this->value}.client_secret"));
    }

    /**
     * Whether this provider proves the user owns the email address, so an
     * existing Taskora account with that email can be linked automatically.
     *
     * Google says so per user (email_verified). Microsoft does not reliably
     * verify emails across tenants, so by default a Microsoft sign-in never
     * takes over an existing account; the user links it from their settings.
     */
    public function trustsEmailFor(bool $emailVerifiedClaim): bool
    {
        return match ($this) {
            self::Google => $emailVerifiedClaim,
            self::Microsoft => (bool) config('services.microsoft.trust_email', false),
        };
    }

    /**
     * @return list<self>
     */
    public static function enabled(): array
    {
        return array_values(array_filter(self::cases(), fn (self $p) => $p->isEnabled()));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
