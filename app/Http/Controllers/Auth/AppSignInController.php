<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Support\AppSignIn;
use App\Domain\Identity\Support\SignInMethod;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The page the phone app opens to sign in (T-702). Guests go through the
 * usual sign-in first. It always asks before going back to the app, so a
 * link alone can't sign an app in to someone's account.
 */
class AppSignInController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('auth/app-sign-in', [
            'ask' => $this->ask($request),
            'account' => $request->user()->only(['name', 'email']),
        ]);
    }

    public function store(Request $request): HttpResponse
    {
        $ask = $this->ask($request);
        $code = AppSignIn::code($request->user(), SignInMethod::current($request), $ask['challenge']);

        return Inertia::location($ask['redirect'].'?'.http_build_query(['code' => $code, 'state' => $ask['state']]));
    }

    /**
     * Signs the browser out, to come back as someone else.
     */
    public function change(Request $request): RedirectResponse
    {
        $ask = $this->ask($request);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('app-sign-in.show', $ask);
    }

    /**
     * @return array{challenge: string, redirect: string, state: string}
     */
    private function ask(Request $request): array
    {
        $ask = $request->only(['challenge', 'redirect', 'state']);

        // Made by the app, never by hand: anything off is just refused.
        abort_unless(
            is_string($ask['challenge'] ?? null) && preg_match('/^[\w-]{43}$/', $ask['challenge']) === 1
            && is_string($ask['state'] ?? null) && preg_match('/^[\w-]{16,128}$/', $ask['state']) === 1
            && is_string($ask['redirect'] ?? null) && AppSignIn::allows($ask['redirect']),
            400,
        );

        return ['challenge' => $ask['challenge'], 'redirect' => $ask['redirect'], 'state' => $ask['state']];
    }
}
