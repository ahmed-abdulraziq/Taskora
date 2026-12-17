<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\SaveTeam;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Team;
use App\Domain\Tasks\Support\Workload;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use App\Http\Resources\V1\TeamResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Teams inside a company, and each member's workload (T-117).
 */
class TeamController extends Controller
{
    public function index(Company $company, Workload $workload): Response
    {
        Gate::authorize('viewMembers', $company);

        $teams = Team::query()->with(['users', 'projects' => fn ($q) => $q->whereNull('archived_at')])->orderBy('name')->get();

        $members = $company->users()
            ->wherePivot('status', 'active')
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.avatar_url']);

        $load = $workload->forUsers($members->modelKeys());
        $departments = $company->departments()->pluck('name', 'id');

        return Inertia::render('teams/index', [
            'teams' => TeamResource::collection($teams)->resolve(),
            'members' => $members->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'avatar_url' => $u->avatar_url,
                'job_title' => $u->getRelationValue('membership')->job_title,
                'department' => $departments[$u->getRelationValue('membership')->department_id] ?? null,
                'open' => $load[$u->id]['open'],
                'overdue' => $load[$u->id]['overdue'],
            ])->values(),
            'canManage' => Gate::allows('manageTeams', $company),
        ]);
    }

    public function store(Request $request, Company $company, SaveTeam $save): RedirectResponse
    {
        Gate::authorize('manageTeams', $company);

        /** @var array{name: string} $data */
        $data = $request->validate(ProjectRules::team($company->id));
        $save->handle($company, $data);

        return back();
    }

    public function update(Request $request, Company $company, Team $team, SaveTeam $save): RedirectResponse
    {
        Gate::authorize('manageTeams', $company);

        /** @var array{name: string} $data */
        $data = $request->validate(ProjectRules::team($company->id, $team->id));
        $save->handle($company, $data, $team);

        return back();
    }

    public function destroy(Company $company, Team $team): RedirectResponse
    {
        Gate::authorize('manageTeams', $company);

        $team->delete();

        return back();
    }
}
