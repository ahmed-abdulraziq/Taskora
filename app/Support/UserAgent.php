<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * A short, readable name for a browser's user agent, such as
 * "Chrome · Windows", for lists of sign-ins.
 */
final class UserAgent
{
    public static function summary(?string $agent): ?string
    {
        if ($agent === null || $agent === '') {
            return null;
        }

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };

        // Order matters: Android says Linux, and iPhones say Mac OS X.
        $system = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'CrOS') => 'ChromeOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        $parts = array_filter([$browser, $system]);

        return $parts === [] ? Str::limit($agent, 60) : implode(' · ', $parts);
    }
}
