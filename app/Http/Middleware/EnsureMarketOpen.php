<?php

namespace App\Http\Middleware;

use App\Domain\Market\Support\Market;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The marketplace isn't there while it's closed, except for platform
 * admins trying it.
 */
class EnsureMarketOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Market::openTo($request->user()), 404);

        return $next($request);
    }
}
