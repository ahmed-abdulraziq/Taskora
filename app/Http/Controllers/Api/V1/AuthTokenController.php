<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\DevicesController;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Sanctum\PersonalAccessToken;

class AuthTokenController extends Controller
{
    /**
     * Exchange an email and password for an API token (mobile sign-in).
     * People with two-factor sign-in also send a code from their app
     * (`code`) or one of their recovery codes (`recovery_code`); without
     * one the answer is a 422 with an error on `code`, so the app can ask for it.
     * Unverified emails get no token. Tokens expire (config
     * sanctum.expiration) and can be revoked from Settings > Devices.
     */
    public function store(Request $request, TwoFactorAuthenticationProvider $twoFactor): JsonResponse
    {
        /** @var array{email: string, password: string, device_name: string, code?: string|null, recovery_code?: string|null} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:10'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! $user->password || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => __('auth.unverified'),
            ]);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $this->checkSecondFactor($user, $validated, $twoFactor);
        }

        $minutes = config('sanctum.expiration');
        $token = $user->createToken($validated['device_name'], ['*'], $minutes ? now()->addMinutes((int) $minutes) : null);

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => new UserResource($user),
        ], Response::HTTP_CREATED);
    }

    /**
     * The signed-in devices (tokens) of the user, the current one marked.
     */
    public function index(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken();

        return response()->json([
            'data' => DevicesController::list($request->user(), $current instanceof PersonalAccessToken ? (int) $current->getKey() : null),
        ]);
    }

    /**
     * Sign one device out.
     */
    public function revoke(Request $request, int $token): Response
    {
        $request->user()->tokens()->whereKey($token)->firstOrFail()->delete();

        return response()->noContent();
    }

    /**
     * Revoke the token used for this request (mobile sign-out).
     */
    public function destroy(Request $request): Response
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->noContent();
    }

    /**
     * @param  array{code?: string|null, recovery_code?: string|null}  $data
     */
    private function checkSecondFactor(User $user, array $data, TwoFactorAuthenticationProvider $twoFactor): void
    {
        $code = $data['code'] ?? null;
        $recovery = $data['recovery_code'] ?? null;

        if (! $code && ! $recovery) {
            throw ValidationException::withMessages([
                'code' => __('auth.two_factor_required'),
            ]);
        }

        if ($code) {
            $secret = Fortify::currentEncrypter()->decrypt((string) $user->two_factor_secret);

            if ($twoFactor->verify($secret, $code)) {
                return;
            }

            throw ValidationException::withMessages(['code' => __('auth.two_factor_failed')]);
        }

        $match = collect($user->recoveryCodes())->first(fn (string $known) => hash_equals($known, (string) $recovery));

        if (! is_string($match)) {
            throw ValidationException::withMessages(['recovery_code' => __('auth.two_factor_failed')]);
        }

        $user->replaceRecoveryCode($match);
    }
}
