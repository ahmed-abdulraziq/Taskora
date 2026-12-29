<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Actions\ArchiveProject;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Actions\DeleteProject;
use App\Domain\Projects\Actions\SetProjectMember;
use App\Domain\Projects\Actions\UpdateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use App\Http\Resources\V1\ProjectResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Projects for the mobile app. Projects are addressed by their key
 * (/api/v1/projects/VTX), inside the company named in X-Company.
 */
class ProjectController extends Controller
{
    public function __construct(private CurrentCompany $current, private ProjectAccess $access) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $projects = $this->access->visibleProjects($request->user())
            ->when($request->boolean('archived'), fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->with('teams')
            ->withCount(['tasks', 'tasks as open_tasks_count' => fn ($q) => $q->whereNull('completed_at')])
            ->orderBy('position')
            ->orderBy('id')
            ->cursorPaginate(50);

        return ProjectResource::collection($projects);
    }

    public function store(Request $request, CreateProject $create): JsonResponse
    {
        Gate::authorize('create', Project::class);

        $company = $this->current->get();
        /** @var array{name: string, key: string} $data */
        $data = $request->validate(ProjectRules::project($company->id));
        $project = $create->handle($company, $request->user(), $data);

        return (new ProjectResource($project->load(['statuses', 'labels', 'members', 'teams'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Project $project): ProjectResource
    {
        Gate::authorize('view', $project);

        return new ProjectResource($project->load(['statuses', 'labels', 'members', 'teams']));
    }

    public function update(Request $request, Project $project, UpdateProject $update): ProjectResource
    {
        Gate::authorize('update', $project);

        $update->handle($project, $request->validate(ProjectRules::project($project->company_id, $project->id, partial: true)));

        return new ProjectResource($project->load(['statuses', 'labels', 'members', 'teams']));
    }

    public function archive(Project $project, ArchiveProject $archive): ProjectResource
    {
        Gate::authorize('update', $project);

        return new ProjectResource($archive->handle($project));
    }

    public function restore(Project $project, ArchiveProject $archive): ProjectResource
    {
        Gate::authorize('update', $project);

        return new ProjectResource($archive->handle($project, false));
    }

    public function destroy(Request $request, Project $project, DeleteProject $delete): Response
    {
        Gate::authorize('delete', $project);

        $delete->handle($project, $request->user());

        return response()->noContent();
    }

    public function setMember(Request $request, Project $project, User $user, SetProjectMember $set): ProjectResource
    {
        Gate::authorize('update', $project);

        $data = $request->validate(['role' => ProjectRules::member()['role']]);
        $set->handle($project, $user->id, ProjectRole::from((string) $data['role']));

        return new ProjectResource($project->load('members'));
    }

    public function removeMember(Project $project, User $user, SetProjectMember $set): Response
    {
        Gate::authorize('update', $project);

        $set->remove($project, $user->id);

        return response()->noContent();
    }
}
