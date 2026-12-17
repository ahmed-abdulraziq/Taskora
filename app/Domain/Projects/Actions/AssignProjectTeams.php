<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Models\Team;
use App\Domain\Projects\Models\Project;

/**
 * Puts whole teams on a project. Their members join the project (Guests
 * as Viewers, everyone else as Member); people already in it keep their
 * role. Taking a team off doesn't remove anyone.
 */
class AssignProjectTeams
{
    /**
     * @param  list<int>  $teamIds
     */
    public function handle(Project $project, array $teamIds): void
    {
        $teams = Team::withoutGlobalScopes()
            ->where('company_id', $project->company_id)
            ->whereIn('id', $teamIds)
            ->with('users:id')
            ->get();

        $project->teams()->sync($teams->modelKeys());

        $existing = $project->members()->pluck('users.id')->all();
        $userIds = $teams->flatMap(fn (Team $t) => $t->users->modelKeys())->unique()->diff($existing);

        if ($userIds->isEmpty()) {
            return;
        }

        $roles = Membership::query()
            ->where('company_id', $project->company_id)
            ->where('status', 'active')
            ->whereIn('user_id', $userIds)
            ->pluck('role', 'user_id');

        foreach ($roles as $userId => $role) {
            $project->members()->attach($userId, [
                'role' => ($role === CompanyRole::Guest ? ProjectRole::Viewer : ProjectRole::Member)->value,
            ]);
        }
    }
}
