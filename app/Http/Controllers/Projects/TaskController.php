<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Actions\CompleteTask;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Actions\DeleteTask;
use App\Domain\Tasks\Actions\ManageDependency;
use App\Domain\Tasks\Actions\MoveTask;
use App\Domain\Tasks\Actions\RepeatTask;
use App\Domain\Tasks\Actions\UpdateTask;
use App\Domain\Tasks\Models\Task;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Task changes from the web app. Each one goes back to the page it came
 * from, which reloads only what changed.
 */
class TaskController extends Controller
{
    public function store(Request $request, Company $company, Project $project, CreateTask $create): RedirectResponse
    {
        Gate::authorize('editTasks', $project);

        $task = $create->handle($project, $request->user(), $request->validate(ProjectRules::task()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('tasks.created', ['ref' => $task->ref])]);

        return back();
    }

    public function update(Request $request, Company $company, Task $task, UpdateTask $update): RedirectResponse
    {
        Gate::authorize('update', $task);

        $update->handle($task, $request->validate(ProjectRules::task(partial: true)));

        return back();
    }

    public function move(Request $request, Company $company, Task $task, MoveTask $move): RedirectResponse
    {
        Gate::authorize('update', $task);

        $data = $request->validate([
            'status_id' => ['required', 'integer'],
            'index' => ['nullable', 'integer', 'min:0'],
            // The sprint the board shows, when it shows one.
            'sprint_id' => ['nullable', 'integer'],
        ]);
        $move->handle(
            $task,
            (int) $data['status_id'],
            isset($data['index']) ? (int) $data['index'] : null,
            isset($data['sprint_id']) ? (int) $data['sprint_id'] : null,
        );

        return back();
    }

    public function complete(Request $request, Company $company, Task $task, CompleteTask $complete): RedirectResponse
    {
        Gate::authorize('update', $task);

        $complete->handle($task, $request->boolean('done', true));

        return back();
    }

    public function reorder(Request $request, Company $company, Project $project, MoveTask $move): RedirectResponse
    {
        Gate::authorize('editTasks', $project);

        $data = $request->validate(['ids' => ['required', 'array', 'max:2000'], 'ids.*' => ['integer']]);
        $move->reorder($project->id, array_map('intval', $data['ids']));

        return back();
    }

    public function destroy(Company $company, Task $task, DeleteTask $delete): RedirectResponse
    {
        Gate::authorize('delete', $task);

        $delete->handle($task);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('tasks.deleted')]);

        return back();
    }

    public function addDependency(Request $request, Company $company, Task $task, ManageDependency $dependencies): RedirectResponse
    {
        Gate::authorize('update', $task);

        $data = $request->validate(['depends_on_id' => ['required', 'integer']]);
        $blocker = Task::query()->findOrFail((int) $data['depends_on_id']);
        Gate::authorize('view', $blocker);
        $dependencies->add($task, $blocker);

        return back();
    }

    public function removeDependency(Company $company, Task $task, Task $blocker, ManageDependency $dependencies): RedirectResponse
    {
        Gate::authorize('update', $task);

        $dependencies->remove($task, $blocker);

        return back();
    }

    /**
     * Makes the task come back, or changes how.
     */
    public function repeat(Request $request, Company $company, Task $task, RepeatTask $repeat): RedirectResponse
    {
        Gate::authorize('update', $task);

        /** @var array{frequency: string, ends_on?: string|null} $data */
        $data = $request->validate(ProjectRules::repeat());
        $repeat->set($task, $request->user(), $data);

        return back();
    }

    public function stopRepeating(Company $company, Task $task, RepeatTask $repeat): RedirectResponse
    {
        Gate::authorize('update', $task);
        $repeat->stop($task);

        return back();
    }
}
