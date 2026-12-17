<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Projects\Models\Project;

class UpdateProject
{
    public function __construct(private AssignProjectTeams $assignTeams) {}

    /**
     * @param  array<string, mixed>  $data  Validated fields to change: name, key, description, icon, color, status, starts_on, due_on, team_ids
     */
    public function handle(Project $project, array $data): Project
    {
        if (isset($data['key'])) {
            $data['key'] = strtoupper((string) $data['key']);
        }

        $project->fill(array_intersect_key($data, array_flip([
            'name', 'key', 'description', 'icon', 'color', 'status', 'starts_on', 'due_on',
        ])))->save();

        if (array_key_exists('team_ids', $data)) {
            /** @var list<int> $teamIds */
            $teamIds = array_map('intval', (array) $data['team_ids']);
            $this->assignTeams->handle($project, $teamIds);
        }

        return $project;
    }
}
