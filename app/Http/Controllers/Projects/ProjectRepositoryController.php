<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Companies\Models\Company;
use App\Domain\GitHub\Actions\ManageProjectRepositories;
use App\Domain\GitHub\Models\ProjectRepository;
use App\Domain\Projects\Models\Project;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Project settings → GitHub: the repositories linked to the project.
 */
class ProjectRepositoryController extends Controller
{
    /**
     * Only an Owner or Admin links one: the company's webhook may cover
     * repositories that a project's Lead isn't let into on GitHub.
     */
    public function store(Request $request, Company $company, Project $project, ManageProjectRepositories $repositories): RedirectResponse
    {
        Gate::authorize('update', $project);
        Gate::authorize('update', $company);

        $data = $request->validate(['repository' => ['required', 'string', 'max:500']]);
        $repositories->link($project, $request->user(), (string) $data['repository']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.repositories.linked')]);

        return back();
    }

    public function destroy(Request $request, Company $company, Project $project, ProjectRepository $repository, ManageProjectRepositories $repositories): RedirectResponse
    {
        Gate::authorize('update', $project);

        $repositories->unlink($repository, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.repositories.unlinked')]);

        return back();
    }
}
