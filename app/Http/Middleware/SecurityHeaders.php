<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every response (H3). Pages also get a Content
 * Security Policy: scripts only from this site (Vite's tags and the
 * inline theme script carry a per-request nonce) and Cloudflare
 * Turnstile. Responses that set their own policy, such as file previews,
 * keep theirs. While the Vite dev server runs, the policy is left off so
 * hot reload works.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $csp = (bool) config('taskora.security.csp') && ! Vite::isRunningHot();

        if ($csp) {
            Vite::useCspNonce();
        }

        /** @var Response $response */
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age='.(int) config('taskora.security.hsts_seconds').'; includeSubDomains');
        }

        if ($csp && ! $headers->has('Content-Security-Policy') && $this->isHtml($response)) {
            $headers->set('Content-Security-Policy', $this->policy(Vite::cspNonce()));
        }

        return $response;
    }

    private function policy(?string $nonce): string
    {
        $turnstile = 'https://challenges.cloudflare.com';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' {$turnstile}",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:",
            "font-src 'self' data:",
            trim("connect-src 'self' ".$this->socket()),
            "frame-src 'self' {$turnstile}",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
    }

    /**
     * The live updates server (Reverb), when chat updates are switched on.
     */
    private function socket(): string
    {
        if (config('broadcasting.default') !== 'reverb') {
            return '';
        }

        $host = config('broadcasting.connections.reverb.options.host');

        if (! is_string($host) || $host === '') {
            return '';
        }

        $secure = config('broadcasting.connections.reverb.options.scheme') === 'https';
        $port = (int) config('broadcasting.connections.reverb.options.port');
        $default = $secure ? 443 : 80;

        return ($secure ? 'wss://' : 'ws://').$host.($port > 0 && $port !== $default ? ':'.$port : '');
    }

    private function isHtml(Response $response): bool
    {
        return str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }
}
