<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Checks a Cloudflare Turnstile token (the CAPTCHA on the sign-up page).
 *
 * Turnstile is on only when TURNSTILE_SECRET_KEY is set; until then this
 * rule always passes, so local development and tests need no keys.
 */
class Turnstile implements ValidationRule
{
    /** Runs even when the field is missing from the request. */
    public bool $implicit = true;

    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public static function enabled(): bool
    {
        return filled(config('services.turnstile.secret_key')) && filled(config('services.turnstile.site_key'));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! is_string($value) || $value === '') {
            $fail(__('identity.captcha_failed'));

            return;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::VERIFY_URL, [
                'secret' => config('services.turnstile.secret_key'),
                'response' => $value,
                'remoteip' => request()->ip(),
            ]);

            $ok = $response->successful() && $response->json('success') === true;
        } catch (Throwable) {
            $ok = false;
        }

        if (! $ok) {
            $fail(__('identity.captcha_failed'));
        }
    }
}
