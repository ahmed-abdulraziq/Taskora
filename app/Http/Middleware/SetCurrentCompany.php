<?php

namespace App\Http\Middleware;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the company a request works in and checks the user belongs to it.
 *
 * Web: from the slug at the start of the URL (/acme/dashboard).
 * API: from the X-Company header (the company's slug).
 *
 * Someone who isn't an active member gets a 404, so company slugs can't be
 * probed.
 */
class SetCurrentCompany
{
    public const HEADER = 'X-Company';

    public function __construct(private CurrentCompany $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $company = $this->resolve($request);
        $user = $request->user();

        abort_if(! $company || ! $user, 404);

        $membership = $company->activeMembershipFor($user);

        abort_if(! $membership, 404);

        // Suspended by a platform admin (T-605): closed, with nothing deleted.
        if ($company->suspended_at !== null) {
            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => __('platform.suspended_company')], Response::HTTP_FORBIDDEN)
                : Inertia::render('companies/suspended', ['company' => $company->name])->toResponse($request)->setStatusCode(Response::HTTP_FORBIDDEN);
        }

        $membership->setRelation('company', $company);
        $this->current->set($company, $membership);

        URL::defaults(['company' => $company->slug]);

        if ($user->current_company_id !== $company->id) {
            $user->forceFill(['current_company_id' => $company->id])->saveQuietly();
        }

        try {
            return $next($request);
        } finally {
            // The response is fully built by now; don't let this company
            // leak into whatever runs next in the same process.
            $this->current->clear();
        }
    }

    private function resolve(Request $request): ?Company
    {
        $param = $request->route('company');

        if ($param instanceof Company) {
            return $param;
        }

        $slug = is_string($param) ? $param : $request->header(self::HEADER);

        return is_string($slug) && $slug !== ''
            ? Company::query()->where('slug', $slug)->first()
            : null;
    }
}
