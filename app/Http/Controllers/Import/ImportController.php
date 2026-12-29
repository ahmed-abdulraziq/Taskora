<?php

namespace App\Http\Controllers\Import;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Support\Erp;
use App\Domain\Import\Imports\CatalogImport;
use App\Domain\Import\Imports\ClientImport;
use App\Domain\Import\Imports\TaskImport;
use App\Domain\Import\Support\SheetImport;
use App\Domain\Projects\Models\Project;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Clients, catalogue items and a project's tasks from an Excel file or a
 * CSV: a template to fill in, a check of every row, then the adding.
 */
class ImportController extends Controller
{
    public function __construct(private Erp $erp, private CurrentCompany $current) {}

    public function template(Company $company, string $target, ?Project $project = null): Response
    {
        $import = $this->import($company, $target, $project);

        return response($import->template(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="taskora-'.$import->key().'.xlsx"',
        ]);
    }

    /**
     * Checks a file and flashes its rows, each with what's wrong, if anything.
     */
    public function preview(Request $request, Company $company, string $target, ?Project $project = null): RedirectResponse
    {
        $import = $this->import($company, $target, $project);
        $request->validate(['file' => ['required', 'file', 'max:2048', 'extensions:xlsx,csv,txt']]);

        Inertia::flash('sheetPreview', $import->preview($request->file('file')));

        return back();
    }

    /**
     * Adds the rows that pass the check again.
     */
    public function store(Request $request, Company $company, string $target, ?Project $project = null): RedirectResponse
    {
        $import = $this->import($company, $target, $project);
        $data = $request->validate([
            'rows' => ['required', 'array', 'max:'.SheetImport::MAX_ROWS],
            'rows.*' => ['required', 'array', 'max:30'],
        ]);

        $result = $import->run(array_values($data['rows']), $request->user());

        Inertia::flash('toast', [
            'type' => $result['added'] > 0 ? 'success' : 'error',
            'message' => __($result['skipped'] > 0 ? 'imports.added_skipped' : 'imports.added', $result),
        ]);

        return back();
    }

    private function import(Company $company, string $target, ?Project $project): SheetImport
    {
        abort_if(($target === 'tasks') !== ($project !== null), 404);

        if ($project !== null) {
            Gate::authorize('editTasks', $project);

            return new TaskImport($project);
        }

        $erpOn = $this->erp->visibleTo($this->current->membership()) && $this->erp->enabled();

        if ($target === 'items') {
            abort_unless($erpOn, 404);
            Gate::authorize('erpSales', $company);

            return new CatalogImport($company, $this->erp->settings()->uses_stock, $this->erp->stock());
        }

        Gate::authorize('manageClients', $company);

        return new ClientImport($company, $erpOn && Gate::allows('erpSales', $company));
    }
}
