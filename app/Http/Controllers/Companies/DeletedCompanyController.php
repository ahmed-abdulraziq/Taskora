<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\DeleteCompany;
use App\Domain\Companies\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Companies an Owner deleted and can still bring back (T-603).
 */
class DeletedCompanyController extends Controller
{
    public function index(Request $request, DeleteCompany $delete): Response
    {
        return Inertia::render('companies/deleted', [
            'companies' => $delete->restorable($request->user())->map(fn (Company $company) => [
                ...$company->only(['id', 'name', 'slug', 'logo_url']),
                'deleted_at' => $company->deleted_at?->toIso8601String(),
                'purge_at' => $company->purge_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function restore(Request $request, int $deletedCompany, DeleteCompany $delete): RedirectResponse
    {
        $company = $delete->restorable($request->user())->firstWhere('id', $deletedCompany);
        abort_if($company === null, 404);

        $delete->restore($company, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.delete.restored', ['company' => $company->name])]);

        return redirect()->route('company.dashboard', $company);
    }
}
