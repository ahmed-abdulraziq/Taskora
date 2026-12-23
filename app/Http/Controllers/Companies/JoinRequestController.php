<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\JoinByDomain;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\JoinRequest;
use App\Domain\Companies\Support\CurrentCompany;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Owners and Admins approve or reject requests to join by the company's
 * verified domain (T-119). They're listed on the Members page.
 */
class JoinRequestController extends Controller
{
    public function approve(Company $company, JoinRequest $joinRequest, JoinByDomain $join, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $join->approve($joinRequest, $current->membership() ?? abort(403));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.join.approved', ['name' => $joinRequest->user->name])]);

        return back();
    }

    public function reject(Company $company, JoinRequest $joinRequest, JoinByDomain $join, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('manageMembers', $company);

        $join->reject($joinRequest, $current->membership() ?? abort(403));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.join.rejected', ['name' => $joinRequest->user->name])]);

        return back();
    }
}
