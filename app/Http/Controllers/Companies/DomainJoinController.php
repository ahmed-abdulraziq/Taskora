<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\JoinByDomain;
use App\Domain\Companies\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Joining, or asking to join, a company by the email domain (T-119), from
 * the onboarding page. Only people whose verified email is on the
 * company's verified domain get anywhere: everyone else gets a 404.
 */
class DomainJoinController extends Controller
{
    public function store(Request $request, Company $joinable, JoinByDomain $join): RedirectResponse
    {
        $user = $request->user();

        abort_unless($join->companiesFor($user)->contains('id', $joinable->id), 404);

        $result = $join->join($user, $joinable);

        if ($result !== JoinByDomain::REQUESTED) {
            return redirect()->route('company.dashboard', $joinable);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.join.requested', ['company' => $joinable->name])]);

        return back();
    }
}
