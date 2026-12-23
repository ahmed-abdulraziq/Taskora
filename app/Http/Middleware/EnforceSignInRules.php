<?php

namespace App\Http\Middleware;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\SignInRules;
use App\Domain\Identity\Support\SignInMethod;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps people out of a company until they sign in the way it requires
 * (T-121): with its provider, or with two-factor turned on. The web shows
 * a page that explains what to do; the API answers 403 with a code.
 * Runs after SetCurrentCompany.
 */
class EnforceSignInRules
{
    public function __construct(private CurrentCompany $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $company = $this->current->get();
        $member = $this->current->membership();
        $user = $request->user();

        if (! $company || ! $member || ! $user instanceof User || $request->routeIs('company.sign-in-rules*')) {
            return $next($request);
        }

        $unmet = SignInRules::unmet($company, $member, $user, SignInMethod::current($request));

        if ($unmet === null) {
            return $next($request);
        }

        if (str_starts_with($request->path(), 'api/') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
            return response()->json([
                'message' => __('companies.security.blocked.'.$unmet, ['company' => $company->name]),
                'code' => $unmet === SignInRules::SSO ? 'sso_required' : 'two_factor_required',
            ], Response::HTTP_FORBIDDEN);
        }

        return redirect()->route('company.sign-in-rules', $company);
    }
}
