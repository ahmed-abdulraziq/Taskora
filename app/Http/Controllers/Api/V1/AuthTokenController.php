<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Actions\SignInWithSocialAccount;
use App\Domain\Identity\Enums\SecurityEventType;
use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Exceptions\SocialSignInException;
use App\Domain\Identity\Models\SecurityEvent;
use App\Domain\Identity\Support\AppSignIn;
use App\Domain\Identity\Support\IdTokens;
use App\Domain\Identity\Support\InvalidIdToken;
use App\Domain\Identity\Support\SignInMethod;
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
            SecurityEvent::record(SecurityEventType::SignInFailed, $user, ['via' => 'api'], $validated['email']);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        return $this->issue($user, $validated, $twoFactor, 'email');
    }

    /**
     * Signing in with the ID token the app got from Google's or
     * Microsoft's own sign-in (T-106, T-702). The account is found or
     * made the same way as on the web; two-factor sign-in still applies.
     */
    public function social(Request $request, SocialProvider $provider, IdTokens $idTokens, SignInWithSocialAccount $signIn, TwoFactorAuthenticationProvider $twoFactor): JsonResponse
    {
        abort_if($idTokens->clientIds($provider) === [], 404);

        /** @var array{id_token: string, device_name: string, code?: string|null, recovery_code?: string|null} $validated */
        $validated = $request->validate([
            'id_token' => ['required', 'string', 'max:8192'],
            'device_name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:10'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $user = $signIn->handle($idTokens->profile($provider, $validated['id_token']));
        } catch (InvalidIdToken) {
            SecurityEvent::record(SecurityEventType::SignInFailed, null, ['via' => 'api', 'provider' => $provider->value]);

            throw ValidationException::withMessages(['id_token' => __('identity.id_token_invalid', ['provider' => $provider->label()])]);
        } catch (SocialSignInException $e) {
            throw ValidationException::withMessages(['id_token' => $e->getMessage()]);
        }

        return $this->issue($user, $validated, $twoFactor, 'id_token', $provider);
    }

    /**
     * Signing in through the browser (T-702): the app opens
     * `/app/sign-in?challenge=…&state=…&redirect=taskora://signed-in`,
     * where any way of signing in works, and sends back the `code` it is
     * given with the `verifier` whose SHA-256 (base64url) was the challenge.
     */
    public function browser(Request $request): JsonResponse
    {
        /** @var array{code: string, verifier: string, device_name: string} $validated */
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:128'],
            'verifier' => ['required', 'string', 'min:43', 'max:128'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);
        $signedIn = AppSignIn::redeem($validated['code'], $validated['verifier']);

        if ($signedIn === null) {
            throw ValidationException::withMessages(['code' => __('identity.app_sign_in_expired')]);
        }

        // Two-factor was asked for on the web, where it applies.
        return $this->issue($signedIn['user'], ['device_name' => $validated['device_name']], null, 'code', SocialProvider::tryFrom($signedIn['via']));
    }

    /**
     * The checks every sign-in passes, then the token. No $twoFactor when
     * the second step is already behind them.
     *
     * @param  array{device_name: string, code?: string|null, recovery_code?: string|null}  $validated
     */
    private function issue(User $user, array $validated, ?TwoFactorAuthenticationProvider $twoFactor, string $field, ?SocialProvider $via = null): JsonResponse
    {
        if ($user->suspended_at !== null) {
            throw ValidationException::withMessages([
                $field => __('platform.suspended_account'),
            ]);
        }

        // Keeping an account its person asked to delete happens on the web (T-603).
        if ($user->isLeaving()) {
            throw ValidationException::withMessages([
                $field => __('identity.leaving.blocked'),
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                $field => __('auth.unverified'),
            ]);
        }

        if ($twoFactor && $user->hasEnabledTwoFactorAuthentication()) {
            $this->checkSecondFactor($user, $validated, $twoFactor);
        }

        $device = $validated['device_name'];
        $minutes = config('sanctum.expiration');
        // How the token was won, for companies that require a provider.
        $abilities = $via ? ['*', SignInMethod::TOKEN_PREFIX.$via->value] : ['*'];
        $token = $user->createToken($device, $abilities, $minutes ? now()->addMinutes((int) $minutes) : null);
        SecurityEvent::record(SecurityEventType::TokenCreated, $user, ['device' => $device, ...($via ? ['provider' => $via->value] : [])]);

        if ($via && $user->last_sign_in_via !== $via->value) {
            $user->forceFill(['last_sign_in_via' => $via->value])->saveQuietly();
        }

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
            'data' => DevicesController::list($request->user(), (int) $current->getKey()),
        ]);
    }

    /**
     * Sign one device out.
     */
    public function revoke(Request $request, int $token): Response
    {
        $found = $request->user()->tokens()->whereKey($token)->firstOrFail();
        $found->delete();
        SecurityEvent::record(SecurityEventType::TokenRevoked, $request->user(), ['device' => $found->name]);

        return response()->noContent();
    }

    /**
     * Revoke the token used for this request (mobile sign-out).
     */
    public function destroy(Request $request): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
            SecurityEvent::record(SecurityEventType::TokenRevoked, $request->user(), ['device' => $token->name]);
        }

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

            SecurityEvent::record(SecurityEventType::SignInFailed, $user, ['via' => 'api', 'step' => 'two_factor']);

            throw ValidationException::withMessages(['code' => __('auth.two_factor_failed')]);
        }

        $match = collect($user->recoveryCodes())->first(fn (string $known) => hash_equals($known, (string) $recovery));

        if (! is_string($match)) {
            SecurityEvent::record(SecurityEventType::SignInFailed, $user, ['via' => 'api', 'step' => 'two_factor']);

            throw ValidationException::withMessages(['recovery_code' => __('auth.two_factor_failed')]);
        }

        $user->replaceRecoveryCode($match);
    }
}
