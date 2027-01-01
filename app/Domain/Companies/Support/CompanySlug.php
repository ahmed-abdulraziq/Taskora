<?php

namespace App\Domain\Companies\Support;

use App\Domain\Companies\Models\Company;
use Illuminate\Support\Str;

/**
 * Company slugs are the first part of every company URL (/acme/dashboard),
 * so they must not clash with the app's own top-level paths.
 */
class CompanySlug
{
    public const PATTERN = '[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?';

    /** @var list<string> */
    public const RESERVED = [
        'account', 'admin', 'api', 'app', 'auth', 'assets', 'build', 'companies', 'confirm-password',
        'dashboard', 'docs', 'email', 'forgot-password', 'forms', 'freelance', 'help', 'home', 'integrations', 'invitations',
        'jobs', 'locale', 'login', 'logout', 'new', 'onboarding', 'passkeys', 'privacy', 'register',
        'reset-password', 'settings', 'storage', 'support', 'taskora', 'terms', 'two-factor-challenge',
        'up', 'user', 'verify-email', 'www', 'sanctum', 'livewire', 'well-known',
    ];

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    public static function isValid(string $slug): bool
    {
        return (bool) preg_match('/^'.self::PATTERN.'$/', $slug) && ! self::isReserved($slug);
    }

    /**
     * A free slug based on the name. Arabic-only names fall back to
     * "company", then get a number if taken.
     */
    public static function generate(string $name): string
    {
        $base = Str::of(Str::slug(Str::ascii($name)))->limit(32, '')->trim('-')->toString();

        if ($base === '' || ! self::isValid($base)) {
            $base = 'company';
        }

        $slug = $base;
        $n = 2;

        while (self::isReserved($slug) || Company::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
