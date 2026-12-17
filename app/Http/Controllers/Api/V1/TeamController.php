<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Actions\SaveTeam;
use App\Domain\Companies\Models\Team;
use App\Domain\Companies\Support\CurrentCompany;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\ProjectRules;
use App\Http\Resources\V1\TeamResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TeamController extends Controller
{
    public function __construct(private CurrentCompany $current) {}

    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewMembers', $this->current->get());

        return TeamResource::collection(Team::query()->with(['users', 'projects'])->orderBy('name')->get());
    }

    public function store(Request $request, SaveTeam $save): JsonResponse
    {
        $company = $this->current->get();
        Gate::authorize('manageTeams', $company);

        /** @var array{name: string} $data */
        $data = $request->validate(ProjectRules::team($company->id));

        return (new TeamResource($save->handle($company, $data)->load('users')))->response()->setStatusCode(201);
    }

    public function update(Request $request, Team $team, SaveTeam $save): TeamResource
    {
        $company = $this->current->get();
        Gate::authorize('manageTeams', $company);

        /** @var array{name: string} $data */
        $data = $request->validate(ProjectRules::team($company->id, $team->id));

        return new TeamResource($save->handle($company, $data, $team)->load('users'));
    }

    public function destroy(Team $team): Response
    {
        Gate::authorize('manageTeams', $this->current->get());

        $team->delete();

        return response()->noContent();
    }
}
