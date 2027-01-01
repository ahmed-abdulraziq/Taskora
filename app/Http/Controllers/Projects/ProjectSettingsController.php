<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Team;
use App\Domain\Erp\Support\Erp;
use App\Domain\GitHub\Models\GitHubConnection;
use App\Domain\GitHub\Queries\RepositoryFeed;
use App\Domain\Projects\Actions\DeleteTaskStatus;
use App\Domain\Projects\Actions\ManageTaskField;
use App\Domain\Projects\Actions\SaveLabel;
use App\Domain\Projects\Actions\SaveTaskStatus;
use App\Domain\Projects\Actions\SetProjectMember;
use App\Domain\Projects\Models\Label;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectBudget;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Domain\Projects\Models\TaskField;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Projects\Queries\BudgetUse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use App\Http\Resources\V1\ProjectResource;
use App\Http\Resources\V1\TaskStatusResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A project's settings page: details, members, teams, statuses and labels.
 */
class ProjectSettingsController extends Controller
{
    public function edit(Request $request, Company $company, Project $project, BudgetUse $budgets): Response
    {
        Gate::authorize('update', $project);

        $project->load(['members', 'teams', 'labels', 'client', 'channel', 'taskFields']);
        $statuses = $project->statuses()->withCount('tasks')->get();

        $budgetKinds = $budgets->kinds($request->user(), $project);

        return Inertia::render('projects/settings', [
            'budget' => $budgets->for($request->user(), $project),
            'budgetKinds' => $budgetKinds,
            // Set in money, by someone who sees costs.
            'budgetHidden' => ProjectBudget::query()->where('project_id', $project->id)->whereNotIn('kind', $budgetKinds)->exists(),
            'currency' => in_array('amount', $budgetKinds, true) ? app(Erp::class)->settings()->currency : null,
            'project' => (new ProjectResource($project))->resolve(),
            'statuses' => TaskStatusResource::collection($statuses)->resolve(),
            'companyMembers' => $company->users()
                ->wherePivot('status', 'active')
                ->orderBy('name')
                ->get(['users.id', 'users.name', 'users.avatar_url'])
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'avatar_url' => $u->avatar_url,
                    'company_role' => $u->getRelationValue('membership')->role->value,
                ]),
            'teams' => Team::query()->orderBy('name')->get(['id', 'name', 'color']),
            // Clients to pick from (T-508): the current ones, and the one
            // the project already has even if it was archived.
            'clients' => Client::query()
                ->where(fn ($q) => $q->whereNull('archived_at')->orWhere('id', $project->client_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'canManageClients' => Gate::allows('manageClients', $company),
            // T-505: the merge status is offered once the company has GitHub.
            'githubConnected' => GitHubConnection::query()->exists(),
            'repositories' => app(RepositoryFeed::class)->repositories($project),
            'canLinkRepositories' => Gate::allows('update', $company),
            // T-506: the address itself never leaves the server.
            'channel' => $project->channel ? [
                'host' => $project->channel->host(),
                'events' => $project->channel->events,
                'failures' => $project->channel->failures,
                'last_error' => $project->channel->last_error ? ProjectChannelController::problem($project->channel->last_error) : null,
                'last_sent_at' => $project->channel->last_sent_at?->toIso8601String(),
                'disabled_at' => $project->channel->disabled_at?->toIso8601String(),
            ] : null,
            // Projects kept to start new ones from, for whoever makes projects.
            'templates' => Gate::allows('create', Project::class)
                ? ProjectTemplate::query()->orderBy('name')->get()->map(fn (ProjectTemplate $t) => [...$t->present(), 'can_delete' => Gate::allows('delete', $t)])
                : null,
            'canDelete' => Gate::allows('delete', $project),
        ]);
    }

    public function addMember(Request $request, Company $company, Project $project, SetProjectMember $set): RedirectResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validate(ProjectRules::member());
        $set->handle($project, (int) $data['user_id'], ProjectRole::from((string) $data['role']));

        return back();
    }

    public function updateMember(Request $request, Company $company, Project $project, User $user, SetProjectMember $set): RedirectResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validate(['role' => ProjectRules::member()['role']]);
        $set->handle($project, $user->id, ProjectRole::from((string) $data['role']));

        return back();
    }

    public function removeMember(Company $company, Project $project, User $user, SetProjectMember $set): RedirectResponse
    {
        Gate::authorize('update', $project);

        $set->remove($project, $user->id);

        return back();
    }

    public function storeStatus(Request $request, Company $company, Project $project, SaveTaskStatus $save): RedirectResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, color: string, category: string} $data */
        $data = $request->validate(ProjectRules::status());
        $save->handle($project, $data);

        return back();
    }

    public function updateStatus(Request $request, Company $company, Project $project, TaskStatus $status, SaveTaskStatus $save): RedirectResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, color: string, category: string} $data */
        $data = $request->validate(ProjectRules::status());
        $save->handle($project, $data, $status);

        return back();
    }

    public function reorderStatuses(Request $request, Company $company, Project $project, SaveTaskStatus $save): RedirectResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validate(['ids' => ['required', 'array', 'max:50'], 'ids.*' => ['integer']]);
        $save->reorder($project, array_map('intval', $data['ids']));

        return back();
    }

    public function destroyStatus(Request $request, Company $company, Project $project, TaskStatus $status, DeleteTaskStatus $delete): RedirectResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validate(['move_to' => ['nullable', 'integer']]);
        $delete->handle($status, isset($data['move_to']) ? (int) $data['move_to'] : null);

        return back();
    }

    public function storeLabel(Request $request, Company $company, Project $project, SaveLabel $save): RedirectResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, color: string} $data */
        $data = $request->validate(ProjectRules::label($project->id));
        $save->handle($project, $data);

        return back();
    }

    public function updateLabel(Request $request, Company $company, Project $project, Label $label, SaveLabel $save): RedirectResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, color: string} $data */
        $data = $request->validate(ProjectRules::label($project->id, $label->id));
        $save->handle($project, $data, $label);

        return back();
    }

    public function destroyLabel(Company $company, Project $project, Label $label): RedirectResponse
    {
        Gate::authorize('update', $project);

        $label->delete();

        return back();
    }

    public function storeTaskField(Request $request, Company $company, Project $project, ManageTaskField $manage): RedirectResponse
    {
        Gate::authorize('update', $project);
        $manage->create($project, $request->validate(ProjectRules::taskField($project->id)));

        return back();
    }

    public function updateTaskField(Request $request, Company $company, Project $project, TaskField $taskField, ManageTaskField $manage): RedirectResponse
    {
        Gate::authorize('update', $project);
        $manage->update($taskField, $request->validate(ProjectRules::taskField($project->id, $taskField->id)));

        return back();
    }

    public function reorderTaskFields(Request $request, Company $company, Project $project, ManageTaskField $manage): RedirectResponse
    {
        Gate::authorize('update', $project);
        $data = $request->validate(['ids' => ['required', 'array', 'max:50'], 'ids.*' => ['integer']]);
        $manage->reorder($project, array_values(array_map('intval', $data['ids'])));

        return back();
    }

    public function destroyTaskField(Company $company, Project $project, TaskField $taskField, ManageTaskField $manage): RedirectResponse
    {
        Gate::authorize('update', $project);
        $manage->delete($taskField);

        return back();
    }
}
