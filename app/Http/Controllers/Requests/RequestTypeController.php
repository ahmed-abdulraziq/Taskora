<?php

namespace App\Http\Controllers\Requests;

use App\Domain\Companies\Models\Company;
use App\Domain\Requests\Actions\ManageRequestType;
use App\Domain\Requests\Models\RequestType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Requests\StaffRequestRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * What people can ask for, and who approves each.
 */
class RequestTypeController extends Controller
{
    public function __construct(private ManageRequestType $manage) {}

    public function store(Request $request, Company $company): RedirectResponse
    {
        Gate::authorize('manageRequests', $company);
        $this->manage->create($company, $request->validate(StaffRequestRules::type($company->id)));

        return back();
    }

    public function start(Company $company): RedirectResponse
    {
        Gate::authorize('manageRequests', $company);
        $this->manage->start($company);

        return back();
    }

    public function update(Request $request, Company $company, RequestType $requestType): RedirectResponse
    {
        Gate::authorize('manageRequests', $company);
        $this->manage->update($requestType, $request->validate(StaffRequestRules::type($company->id, $requestType->id)));

        return back();
    }

    public function destroy(Company $company, RequestType $requestType): RedirectResponse
    {
        Gate::authorize('manageRequests', $company);
        $this->manage->delete($requestType);

        return back();
    }
}
