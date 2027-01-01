<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Actions\ManageProjectBudget;
use App\Domain\Projects\Enums\BudgetKind;
use App\Domain\Projects\Models\Project;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Project settings → Budget.
 */
class ProjectBudgetController extends Controller
{
    public function update(Request $request, Company $company, Project $project, ManageProjectBudget $budgets): RedirectResponse
    {
        Gate::authorize('update', $project);
        $data = $request->validate(ProjectRules::budget());
        $budgets->set($project, $request->user(), BudgetKind::from((string) $data['kind']), (float) $data['total']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.budget.saved')]);

        return back();
    }

    public function destroy(Request $request, Company $company, Project $project, ManageProjectBudget $budgets): RedirectResponse
    {
        Gate::authorize('update', $project);
        $budgets->remove($project, $request->user());

        return back();
    }
}
