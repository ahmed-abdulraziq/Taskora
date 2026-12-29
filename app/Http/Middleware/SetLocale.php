<?php

namespace App\Http\Middleware;

use App\Domain\Shared\Enums\Locale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the interface language for the request.
 *
 * Order: a ?lang= in the address (the public pages link each language
 * that way, for search engines), the signed-in user's saved choice, then
 * the "locale" cookie (set before sign-in), then the browser's or app's
 * Accept-Language header, then the default from config/app.php.
 */
class SetLocale
{
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolve($request);

        app()->setLocale($locale->value);
        View::share('direction', $locale->direction());

        return $next($request);
    }

    public function resolve(Request $request): Locale
    {
        $candidates = [
            $request->query('lang'),
            $request->user()?->locale,
            $request->cookie(self::COOKIE),
            $request->getPreferredLanguage(Locale::codes()),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && ($locale = Locale::tryFrom($candidate))) {
                return $locale;
            }
        }

        return Locale::default();
    }
}
