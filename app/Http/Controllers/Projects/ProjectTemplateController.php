<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Actions\ManageProjectTemplate;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Projects kept as templates, from a project's settings page.
 */
class ProjectTemplateController extends Controller
{
    public function store(Request $request, Company $company, Project $project, ManageProjectTemplate $templates): RedirectResponse
    {
        Gate::authorize('update', $project);
        Gate::authorize('create', Project::class);

        $templates->save($project, $request->user(), $request->validate(ProjectRules::template())['name']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.templates.saved')]);

        return back();
    }

    public function destroy(Company $company, ProjectTemplate $projectTemplate, ManageProjectTemplate $templates): RedirectResponse
    {
        Gate::authorize('delete', $projectTemplate);

        $templates->delete($projectTemplate);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.templates.deleted')]);

        return back();
    }
}
