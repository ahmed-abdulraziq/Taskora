<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Support\IdTokens;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * What the mobile app asks a server before anyone signs in: which ways to
 * sign in it offers, where live updates come from, and its public pages.
 */
class AppController extends Controller
{
    public function __invoke(IdTokens $idTokens): JsonResponse
    {
        /** @var array{key?: string|null, options?: array{host?: string|null, port?: int|string|null, scheme?: string|null}} $reverb */
        $reverb = config('broadcasting.connections.reverb');
        $live = config('broadcasting.default') === 'reverb' && ($reverb['key'] ?? null);

        return response()->json(['data' => [
            'name' => (string) config('app.name'),
            'sign_in' => [
                'google' => $idTokens->clientIds(SocialProvider::Google) !== [],
                'microsoft' => $idTokens->clientIds(SocialProvider::Microsoft) !== [],
                // The providers on the web's sign-in, which the app can
                // open in the browser (auth/browser).
                'browser' => collect(SocialProvider::cases())
                    ->filter(fn (SocialProvider $provider) => $provider->isEnabled())
                    ->map(fn (SocialProvider $provider) => $provider->value)
                    ->values()->all(),
            ],
            'push' => (bool) config('taskora.push.enabled'),
            'live' => $live ? [
                'key' => (string) $reverb['key'],
                'host' => (string) ($reverb['options']['host'] ?? ''),
                'port' => (int) ($reverb['options']['port'] ?? 443),
                'scheme' => (string) ($reverb['options']['scheme'] ?? 'https'),
            ] : null,
            'links' => [
                'register' => route('register'),
                'forgot_password' => route('password.request'),
                'terms' => route('terms'),
                'privacy' => route('privacy'),
            ],
        ]]);
    }
}
