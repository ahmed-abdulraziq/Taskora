<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Models\Project;
use App\Domain\Sprints\Actions\ManageSprints;
use App\Domain\Sprints\Models\Sprint;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * A project's sprints (T-501). Its Leads (and those who manage every
 * project) plan, start and complete them; anyone who edits its tasks
 * moves tasks between the backlog and sprints.
 */
class SprintController extends Controller
{
    public function __construct(private ManageSprints $sprints) {}

    public function store(Request $request, Company $company, Project $project): RedirectResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, goal?: string|null, starts_on: string, ends_on: string} $data */
        $data = $request->validate(ProjectRules::sprint());
        $this->sprints->create($project, $request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('sprints.created')]);

        return back();
    }

    public function update(Request $request, Company $company, Project $project, Sprint $sprint): RedirectResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name?: string, goal?: string|null, starts_on?: string, ends_on?: string} $data */
        $data = $request->validate(ProjectRules::sprint(partial: true));
        $this->sprints->update($sprint, $data);

        return back();
    }

    public function destroy(Company $company, Project $project, Sprint $sprint): RedirectResponse
    {
        Gate::authorize('update', $project);

        $this->sprints->delete($sprint);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('sprints.deleted')]);

        return back();
    }

    public function start(Request $request, Company $company, Project $project, Sprint $sprint): RedirectResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validate(['ends_on' => ['nullable', 'date_format:Y-m-d']]);
        $this->sprints->start($sprint, $data['ends_on'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('sprints.started', ['name' => $sprint->name])]);

        return back();
    }

    public function complete(Request $request, Company $company, Project $project, Sprint $sprint): RedirectResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validate(['move_to' => ['nullable', 'integer']]);
        $next = isset($data['move_to']) ? $project->sprints()->find((int) $data['move_to']) : null;

        if (isset($data['move_to']) && ! $next) {
            return back()->withErrors(['move_to' => __('sprints.errors.move_to')]);
        }

        $moved = $this->sprints->complete($sprint, $next);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('sprints.completed', $moved, ['name' => $sprint->name, 'count' => $moved])]);

        return back();
    }

    /**
     * Puts tasks in a sprint, or back in the backlog with sprint_id null.
     */
    public function moveTasks(Request $request, Company $company, Project $project): RedirectResponse
    {
        Gate::authorize('editTasks', $project);

        $data = $request->validate([
            'task_ids' => ['required', 'array', 'max:500'],
            'task_ids.*' => ['integer'],
            'sprint_id' => ['present', 'nullable', 'integer'],
        ]);
        $sprint = $data['sprint_id'] !== null ? $project->sprints()->find((int) $data['sprint_id']) : null;

        if ($data['sprint_id'] !== null && ! $sprint) {
            return back()->withErrors(['sprint_id' => __('tasks.errors.unknown_sprint')]);
        }

        $this->sprints->moveTasks($project, array_values(array_map('intval', $data['task_ids'])), $sprint);

        return back();
    }
}
