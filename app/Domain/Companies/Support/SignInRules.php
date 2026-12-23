<?php

namespace App\Domain\Companies\Support;

use App\Domain\Companies\Actions\VerifyCompanyDomain;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Support\SignInMethod;
use App\Models\User;

/**
 * A company's sign-in rules (T-121): everyone signs in with Google or
 * Microsoft, and/or everyone who signs in with a password uses two-factor.
 * Guests from outside the company's domain are spared the provider rule.
 */
final class SignInRules
{
    public const SSO = 'sso';

    public const TWO_FACTOR = 'two_factor';

    /**
     * The rule this session breaks in this company, if any.
     *
     * @return self::SSO|self::TWO_FACTOR|null
     */
    public static function unmet(Company $company, Membership $member, User $user, string $via): ?string
    {
        $provider = self::provider($company);

        if ($provider && $via !== $provider->value && ! self::spared($company, $member, $user)) {
            return self::SSO;
        }

        if ($company->two_factor_required && $via === SignInMethod::PASSWORD && ! $user->hasEnabledTwoFactorAuthentication()) {
            return self::TWO_FACTOR;
        }

        return null;
    }

    /**
     * The required provider, while the app can still sign people in with it:
     * if its keys are taken away, nobody is locked out.
     */
    public static function provider(Company $company): ?SocialProvider
    {
        $provider = SocialProvider::tryFrom((string) $company->sso_provider);

        return $provider?->isEnabled() ? $provider : null;
    }

    public static function spared(Company $company, Membership $member, User $user): bool
    {
        return $member->role === CompanyRole::Guest
            && ($company->verified_domain === null || VerifyCompanyDomain::domainOf($user->email) !== $company->verified_domain);
    }
}
