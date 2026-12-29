<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The platform admin panel (T-605) is for super admins only, and only with
 * two-factor sign-in on. Anyone else gets a 404, so it can't be found.
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isSuperAdmin()) {
            abort(404);
        }

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('platform.errors.two_factor')]);

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}
