<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\JoinPolicy;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Support\SignInMethod;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Who may join by the verified domain (T-119), the provider everyone signs
 * in with and whether password sign-ins need two-factor (T-121).
 *
 * Joining by domain needs the domain verified first. Requiring a provider
 * needs that provider set up in Taskora, and the admin's own account
 * linked to it; requiring two-factor needs it on the admin's own account
 * (unless they came in with a provider), so they don't lock themselves out.
 */
class UpdateSignInRules
{
    /**
     * @param  array{join_policy: string, sso_provider?: string|null, two_factor_required: bool}  $data
     * @param  string  $via  how the admin signed in (SignInMethod)
     */
    public function handle(Company $company, User $actor, array $data, string $via = SignInMethod::PASSWORD): Company
    {
        $policy = JoinPolicy::from($data['join_policy']);
        $provider = isset($data['sso_provider']) ? SocialProvider::from($data['sso_provider']) : null;

        if ($policy !== JoinPolicy::Off && $company->verified_domain === null) {
            throw ValidationException::withMessages(['join_policy' => __('companies.security.errors.verify_first')]);
        }

        if ($provider && $provider->value !== $company->sso_provider) {
            if (! $provider->isEnabled()) {
                throw ValidationException::withMessages(['sso_provider' => __('companies.security.errors.provider_off', ['provider' => $provider->label()])]);
            }

            if (! $actor->socialAccounts()->where('provider', $provider->value)->exists()) {
                throw ValidationException::withMessages(['sso_provider' => __('companies.security.errors.link_first', ['provider' => $provider->label()])]);
            }
        }

        if ($data['two_factor_required'] && ! $company->two_factor_required
            && $via === SignInMethod::PASSWORD && ! $actor->hasEnabledTwoFactorAuthentication()) {
            throw ValidationException::withMessages(['two_factor_required' => __('companies.security.errors.two_factor_first')]);
        }

        $company->forceFill([
            'join_policy' => $policy->value,
            'sso_provider' => $provider?->value,
            'two_factor_required' => $data['two_factor_required'],
        ]);

        if ($company->isDirty(['join_policy', 'sso_provider', 'two_factor_required'])) {
            $company->save();

            AuditLog::record($actor, 'company.sign_in_rules', $company, [
                'join' => $policy->value,
                'sso' => $provider?->value ?? 'none',
                'on' => $company->two_factor_required,
            ]);
        }

        return $company;
    }
}
