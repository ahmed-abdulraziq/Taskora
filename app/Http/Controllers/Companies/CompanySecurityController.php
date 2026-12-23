<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\UpdateSignInRules;
use App\Domain\Companies\Actions\VerifyCompanyDomain;
use App\Domain\Companies\Enums\JoinPolicy;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\JoinRequest;
use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Support\SignInMethod;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Company settings → Security (T-119, T-121): verify the email domain,
 * choose who may join by it, and require a sign-in provider or two-factor.
 */
class CompanySecurityController extends Controller
{
    public function edit(Request $request, Company $company, VerifyCompanyDomain $verify): Response
    {
        Gate::authorize('update', $company);

        $user = $request->user();
        $linked = $user->socialAccounts()->pluck('provider')->map(fn ($p) => $p instanceof SocialProvider ? $p->value : (string) $p)->all();

        return Inertia::render('companies/security', [
            'security' => [
                'domain' => $company->domain,
                'verified_domain' => $company->verified_domain,
                'verified_at' => $company->verified_domain ? $company->domain_verified_at?->toIso8601String() : null,
                'public_domain' => $company->domain ? VerifyCompanyDomain::isPublic($company->domain) : false,
                'record' => $company->domain && ! $company->verified_domain && ! VerifyCompanyDomain::isPublic($company->domain)
                    ? $verify->record($company)
                    : null,
                'join_policy' => $company->join_policy,
                'sso_provider' => $company->sso_provider,
                'two_factor_required' => $company->two_factor_required,
                'pending_requests' => JoinRequest::query()->where('status', 'pending')->count(),
            ],
            'providers' => array_map(fn (SocialProvider $p) => [
                'value' => $p->value,
                'label' => $p->label(),
                'enabled' => $p->isEnabled(),
                'linked' => in_array($p->value, $linked, true),
            ], SocialProvider::cases()),
            'hasTwoFactor' => $user->hasEnabledTwoFactorAuthentication(),
        ]);
    }

    public function update(Request $request, Company $company, UpdateSignInRules $rules): RedirectResponse
    {
        Gate::authorize('update', $company);

        /** @var array{join_policy: string, sso_provider?: string|null, two_factor_required: bool} $data */
        $data = $request->validate([
            'join_policy' => ['required', Rule::in(JoinPolicy::values())],
            'sso_provider' => ['nullable', Rule::in(SocialProvider::values())],
            'two_factor_required' => ['required', 'boolean'],
        ]);

        $rules->handle($company, $request->user(), $data, SignInMethod::current($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.security.saved')]);

        return back();
    }

    /**
     * Looks up the domain's TXT records now.
     */
    public function verify(Request $request, Company $company, VerifyCompanyDomain $verify): RedirectResponse
    {
        Gate::authorize('update', $company);

        $verify->verify($company, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.security.verified', ['domain' => $company->verified_domain])]);

        return back();
    }
}
