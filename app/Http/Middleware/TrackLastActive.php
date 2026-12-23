<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Notes when each person was last active, to the hour, for the platform's
 * active-people count (T-605). One write an hour at most.
 */
class TrackLastActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();

        if ($user !== null && ($user->last_active_at === null || $user->last_active_at->lt(now()->subHour()))) {
            DB::table('users')->where('id', $user->id)->update(['last_active_at' => now()]);
        }

        return $response;
    }
}
