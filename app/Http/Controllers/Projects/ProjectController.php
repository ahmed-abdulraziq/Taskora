<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Calendar\Queries\TimelineData;
use App\Domain\Collaboration\Queries\ActivityFeed;
use App\Domain\Collaboration\Queries\CommentThread;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Team;
use App\Domain\Files\Queries\ProjectFiles;
use App\Domain\GitHub\Queries\RepositoryFeed;
use App\Domain\Meetings\Queries\MeetingFormOptions;
use App\Domain\Projects\Actions\ArchiveProject;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Actions\DeleteProject;
use App\Domain\Projects\Actions\UpdateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Domain\Projects\Queries\BudgetUse;
use App\Domain\Projects\Queries\MilestoneList;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Sprints\Queries\SprintPlan;
use App\Domain\Sprints\Queries\SprintReport;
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
            // For the New project window.
            'templates' => fn () => Gate::allows('create', Project::class) ? ProjectTemplate::query()->orderBy('name')->get()->map(fn (ProjectTemplate $t) => $t->present()) : [],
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
     * The project page and its tabs (T-405): List, Board, Backlog,
     * Timeline, Files, Members, Activity and GitHub, each at its own address. The
     * Board shows the running sprint's tasks unless ?sprint=all (T-501).
     */
    public function show(Request $request, Company $company, Project $project, TaskDrawer $drawer): Response
    {
        Gate::authorize('view', $project);

        $view = match (true) {
            $request->routeIs('projects.board') => 'board',
            $request->routeIs('projects.files') => 'files',
            $request->routeIs('projects.members') => 'members',
            $request->routeIs('projects.activity') => 'activity',
            $request->routeIs('projects.github') => 'github',
            $request->routeIs('projects.timeline') => 'timeline',
            $request->routeIs('projects.backlog') => 'backlog',
            default => 'list',
        };
        $project->load(['statuses', 'labels', 'members', 'teams', 'taskFields']);
        $user = $request->user();
        // Guests don't see what happens in the code.
        $guest = $this->access->isGuest($user, $company->id);
        abort_if($view === 'github' && $guest, 403);
        $before = $request->integer('before') ?: null;
        $sprint = $view === 'board' ? $project->activeSprint() : null;
        $sprintOnly = $sprint !== null && $request->query('sprint') !== 'all';

        return Inertia::render('projects/show', [
            'project' => (new ProjectResource($project))->resolve(),
            'tasks' => fn () => in_array($view, ['list', 'board'], true)
                ? TaskResource::collection($project->tasks()->topLevel()
                    ->when($sprintOnly, fn ($q) => $q->where('sprint_id', $sprint?->id))
                    ->withListData()->orderBy('position')->orderBy('id')->get())->resolve()
                : [],
            'view' => $view,
            // The Board's running sprint, and whether it shows only it.
            'sprint' => fn () => $sprint ? [...app(SprintPlan::class)->present($sprint), 'only' => $sprintOnly] : null,
            'can' => $this->abilities($request, $project),
            // For whoever runs the project, and money only for whoever sees costs.
            'budget' => fn () => app(BudgetUse::class)->for($user, $project),
            'drawer' => fn () => $drawer->forRequest($request),
            'files' => fn () => $view === 'files' ? app(ProjectFiles::class)->for($project, $user) : null,
            'discussion' => fn () => $view === 'activity' ? app(CommentThread::class)->forProject($project, $user) : null,
            'activity' => fn () => $view === 'activity' ? app(ActivityFeed::class)->forProject($project, $before, ! $guest) : null,
            // The GitHub tab shows once a repository is linked, and to whoever can link one.
            'showGithub' => ! $guest && ($view === 'github' || Gate::allows('update', $project) || $project->repositories()->exists()),
            'github' => fn () => $view === 'github' ? app(RepositoryFeed::class)->for($project, $before) : null,
            // The Timeline tab (T-302) and the project's milestones (T-304).
            'timeline' => fn () => $view === 'timeline'
                ? app(TimelineData::class)->for($user, $company, $project, (string) $request->query('mode', 'week'), $request->string('date')->toString() ?: null)
                : null,
            'milestones' => fn () => $view === 'timeline' ? app(MilestoneList::class)->for($project) : null,
            'meetingForm' => fn () => $view === 'timeline' ? app(MeetingFormOptions::class)->for($company, $user) : null,
            // The Backlog tab: sprints, the backlog, velocity and burndown (T-501, T-502).
            'plan' => fn () => $view === 'backlog' ? app(SprintPlan::class)->for($project) : null,
            'report' => fn () => $view === 'backlog' ? app(SprintReport::class)->for($project) : null,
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
     * @return array{edit: bool, plan: bool, manage: bool, delete: bool}
     */
    private function abilities(Request $request, Project $project): array
    {
        return [
            'edit' => Gate::allows('editTasks', $project),
            'plan' => Gate::allows('plan', $project),
            'manage' => Gate::allows('update', $project),
            'delete' => Gate::allows('delete', $project),
            'comment' => Gate::allows('comment', $project),
            // Comments kept from Guests (T-508); Guests can't post them.
            'postInternal' => ! $this->access->isGuest($request->user(), $project->company_id),
        ];
    }
}
