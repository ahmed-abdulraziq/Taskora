<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Actions\LinkSocialAccount;
use App\Domain\Identity\Actions\SignInWithSocialAccount;
use App\Domain\Identity\Data\SocialProfile;
use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Exceptions\SocialSignInException;
use App\Domain\Identity\Support\SignInMethod;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * "Sign in with Google / Microsoft" on the web.
 *
 * Signed out: signs in, or creates the account (SignInWithSocialAccount).
 * Signed in: links the account to the current user (LinkSocialAccount),
 * from Settings > Connected accounts.
 */
class SocialAuthController extends Controller
{
    public function redirect(SocialProvider $provider): SymfonyRedirect
    {
        abort_unless($provider->isEnabled(), 404);

        $driver = Socialite::driver($provider->value);

        if ($provider === SocialProvider::Google) {
            /** @var GoogleProvider $driver */
            $driver->scopes(['openid', 'email', 'profile'])->with(['prompt' => 'select_account']);
        }

        return $driver->redirect();
    }

    public function callback(
        Request $request,
        SocialProvider $provider,
        SignInWithSocialAccount $signIn,
        LinkSocialAccount $link,
    ): RedirectResponse {
        abort_unless($provider->isEnabled(), 404);

        $linking = Auth::check();
        $failRoute = $linking ? 'connected-accounts.edit' : 'login';

        try {
            /** @var SocialiteUser $remote */
            $remote = Socialite::driver($provider->value)->user();
        } catch (Throwable $e) {
            report($e);

            return $this->fail($failRoute, __('identity.provider_error', ['provider' => $provider->label()]));
        }

        $profile = new SocialProfile(
            provider: $provider,
            id: (string) $remote->getId(),
            email: $remote->getEmail(),
            name: $remote->getName(),
            avatarUrl: $remote->getAvatar(),
            emailVerified: (bool) ($remote->getRaw()['email_verified'] ?? $remote->getRaw()['verified_email'] ?? false),
        );

        try {
            if ($linking) {
                $link->handle($request->user(), $profile);

                Inertia::flash('toast', ['type' => 'success', 'message' => __('identity.linked', ['provider' => $provider->label()])]);

                return redirect()->route('connected-accounts.edit');
            }

            $user = $signIn->handle($profile);
        } catch (SocialSignInException $e) {
            return $this->fail($failRoute, $e->getMessage());
        }

        // Remembered for the Login event, after two-factor if they use it.
        SignInMethod::expect($request, $user, $provider);

        // Two-factor still applies to Google and Microsoft sign-ins.
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => true]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function fail(string $route, string $message): RedirectResponse
    {
        return redirect()->route($route)->with('status', null)->withErrors(['social' => $message]);
    }
}
