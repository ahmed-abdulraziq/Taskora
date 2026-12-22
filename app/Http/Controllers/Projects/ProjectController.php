<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Team;
use App\Domain\Projects\Actions\ArchiveProject;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Actions\DeleteProject;
use App\Domain\Projects\Actions\UpdateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProjectList;
use App\Http\Presenters\TaskDrawer;
use App\Http\Requests\Projects\ProjectRules;
use App\Http\Resources\V1\ProjectResource;
use App\Http\Resources\V1\TaskResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function __construct(private ProjectAccess $access) {}

    /**
     * The project list: every project the user can see, each with its
     * top-level tasks (T-112). ?archived=1 shows the archive instead.
     */
    public function index(Request $request, Company $company, TaskDrawer $drawer, ProjectList $list): Response
    {
        $archived = $request->boolean('archived');

        return Inertia::render('projects/index', [
            ...$list->for($request->user(), $archived),
            'archived' => $archived,
            'archivedCount' => $this->access->visibleProjects($request->user())->whereNotNull('archived_at')->count(),
            'teams' => Team::query()->orderBy('name')->get(['id', 'name', 'color']),
            'canCreate' => Gate::allows('create', Project::class),
            'drawer' => fn () => $drawer->forRequest($request),
        ]);
    }

    public function store(Request $request, Company $company, CreateProject $create): RedirectResponse
    {
        Gate::authorize('create', Project::class);

        /** @var array{name: string, key: string} $data */
        $data = $request->validate(ProjectRules::project($company->id));
        $project = $create->handle($company, $request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.created')]);

        return redirect()->route('projects.show', $project);
    }

    /**
     * One project's tasks, as a list or a board (T-113).
     */
    public function show(Request $request, Company $company, Project $project, TaskDrawer $drawer): Response
    {
        Gate::authorize('view', $project);

        $view = $request->routeIs('projects.board') ? 'board' : 'list';
        $project->load(['statuses', 'labels', 'members', 'teams']);

        $tasks = $project->tasks()->topLevel()->withListData()->orderBy('position')->orderBy('id')->get();

        return Inertia::render('projects/show', [
            'project' => (new ProjectResource($project))->resolve(),
            'tasks' => TaskResource::collection($tasks)->resolve(),
            'view' => $view,
            'can' => $this->abilities($request, $project),
            'drawer' => fn () => $drawer->forRequest($request),
        ]);
    }

    public function update(Request $request, Company $company, Project $project, UpdateProject $update): RedirectResponse
    {
        Gate::authorize('update', $project);

        $update->handle($project, $request->validate(ProjectRules::project($company->id, $project->id, partial: true)));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.saved')]);

        return back();
    }

    public function archive(Company $company, Project $project, ArchiveProject $archive): RedirectResponse
    {
        Gate::authorize('update', $project);

        $archive->handle($project);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.archived')]);

        return redirect()->route('projects.index');
    }

    public function restore(Company $company, Project $project, ArchiveProject $archive): RedirectResponse
    {
        Gate::authorize('update', $project);

        $archive->handle($project, false);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.restored')]);

        return redirect()->route('projects.show', $project);
    }

    public function destroy(Request $request, Company $company, Project $project, DeleteProject $delete): RedirectResponse
    {
        Gate::authorize('delete', $project);

        $delete->handle($project, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.deleted')]);

        return redirect()->route('projects.index');
    }

    /**
     * @return array{edit: bool, manage: bool, delete: bool}
     */
    private function abilities(Request $request, Project $project): array
    {
        return [
            'edit' => Gate::allows('editTasks', $project),
            'manage' => Gate::allows('update', $project),
            'delete' => Gate::allows('delete', $project),
        ];
    }
}
