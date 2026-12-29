<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Someone who signs in to an account they asked to delete sees only the
 * page that lets them keep it, until they do (T-603).
 */
class HoldLeavingAccount
{
    /** Routes open to them meanwhile. */
    private const OPEN = ['account.leaving', 'account.keep', 'logout', 'locale.update', 'terms', 'privacy', 'sitemap'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->isLeaving() && ! $request->routeIs(...self::OPEN)) {
            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => __('identity.leaving.blocked')], Response::HTTP_FORBIDDEN)
                : redirect()->route('account.leaving');
        }

        return $next($request);
    }
}
