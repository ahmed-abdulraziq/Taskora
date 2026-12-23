<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\SignInRules;
use App\Domain\Identity\Support\SignInMethod;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The page a member sees when the company requires a sign-in they haven't
 * done yet (T-121): Google or Microsoft, or two-factor for password
 * sign-ins. Once the rule is met, it sends them on to the company.
 */
class SignInRulesController extends Controller
{
    public function show(Request $request, Company $company, CurrentCompany $current): Response|RedirectResponse
    {
        $unmet = SignInRules::unmet($company, $current->membership() ?? abort(403), $request->user(), SignInMethod::current($request));

        if ($unmet === null) {
            return redirect()->route('company.dashboard', $company);
        }

        return Inertia::render('companies/sign-in-rules', [
            'rule' => $unmet,
            'provider' => SignInRules::provider($company)?->label(),
        ]);
    }

    /**
     * Signs out and starts the sign-in with the company's provider, coming
     * back to the company after.
     */
    public function provider(Request $request, Company $company): SymfonyResponse
    {
        $provider = SignInRules::provider($company) ?? abort(404);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('url.intended', route('company.dashboard', $company));

        return Inertia::location(route('social.redirect', $provider->value));
    }
}
