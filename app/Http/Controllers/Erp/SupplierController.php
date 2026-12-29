<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageSupplier;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Queries\StockLists;
use App\Domain\Erp\Support\Erp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\StockRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who the company buys from, and what each is owed.
 */
class SupplierController extends Controller
{
    public function index(Company $company, StockLists $lists, Erp $erp): Response
    {
        return Inertia::render('erp/suppliers', [
            'suppliers' => $lists->suppliers(),
            'currency' => $erp->settings($company)->currency,
        ]);
    }

    public function store(Request $request, Company $company, ManageSupplier $manage): RedirectResponse
    {
        $manage->create($company, $request->validate(StockRules::supplier()));

        return $this->done('supplier_saved');
    }

    public function update(Request $request, Company $company, Supplier $supplier, ManageSupplier $manage): RedirectResponse
    {
        $manage->update($supplier, $request->validate(StockRules::supplier()));

        return $this->done('supplier_saved');
    }

    public function archive(Request $request, Company $company, Supplier $supplier, ManageSupplier $manage): RedirectResponse
    {
        $manage->archive($supplier, $request->boolean('archived', true));

        return back();
    }

    public function destroy(Company $company, Supplier $supplier, ManageSupplier $manage): RedirectResponse
    {
        $manage->delete($supplier);

        return $this->done('supplier_deleted');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.stock.'.$message)]);

        return back();
    }
}
