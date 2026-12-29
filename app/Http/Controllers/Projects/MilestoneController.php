<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Actions\ManageMilestones;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\Project;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * A project's milestones (T-304): anyone who edits its tasks plans them.
 */
class MilestoneController extends Controller
{
    public function store(Request $request, Company $company, Project $project, ManageMilestones $milestones): RedirectResponse
    {
        Gate::authorize('editTasks', $project);

        /** @var array{name: string, description?: string|null, due_on: string} $data */
        $data = $request->validate(ProjectRules::milestone());
        $milestones->create($project, $request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.milestones.created')]);

        return back();
    }

    public function update(Request $request, Company $company, Project $project, Milestone $milestone, ManageMilestones $milestones): RedirectResponse
    {
        Gate::authorize('editTasks', $project);

        /** @var array{name?: string, description?: string|null, due_on?: string} $data */
        $data = $request->validate(ProjectRules::milestone(partial: true));
        $milestones->update($milestone, $data);

        return back();
    }

    public function destroy(Company $company, Project $project, Milestone $milestone, ManageMilestones $milestones): RedirectResponse
    {
        Gate::authorize('editTasks', $project);

        $milestones->delete($milestone);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.milestones.deleted')]);

        return back();
    }
}
