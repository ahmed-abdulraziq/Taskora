<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a project with the default statuses (To do, In progress, Under
 * review, Done, named in the company's language). Whoever creates it is its
 * Lead.
 */
class CreateProject
{
    public function __construct(
        private UsageLimits $limits,
        private SetProjectMember $setMember,
        private AssignProjectTeams $assignTeams,
    ) {}

    /**
     * @param  array{name: string, key: string, description?: string|null, icon?: string|null, color?: string|null, status?: string|null, starts_on?: string|null, due_on?: string|null, team_ids?: list<int>|null, client_id?: int|string|null, billable?: bool|null}  $data
     */
    public function handle(Company $company, User $creator, array $data): Project
    {
        $this->limits->ensureCanAddProject($company);

        return DB::transaction(function () use ($company, $creator, $data) {
            $project = Project::create([
                'company_id' => $company->id,
                'name' => $data['name'],
                'key' => strtoupper($data['key']),
                'description' => $data['description'] ?? null,
                'icon' => $data['icon'] ?? 'folder',
                'color' => $data['color'] ?? 'blue',
                'status' => $data['status'] ?? ProjectStatus::Active->value,
                'starts_on' => $data['starts_on'] ?? null,
                'due_on' => $data['due_on'] ?? null,
                'client_id' => UpdateProject::client($company->id, $data['client_id'] ?? null),
                'billable' => (bool) ($data['billable'] ?? false),
                'position' => (int) Project::withoutGlobalScopes()->where('company_id', $company->id)->max('position') + 1,
                'created_by' => $creator->id,
            ]);

            foreach (TaskStatus::DEFAULTS as $i => $status) {
                $project->statuses()->create([
                    'company_id' => $company->id,
                    'name' => __('projects.default_statuses.'.$status['key'], [], $company->locale),
                    'color' => $status['color'],
                    'category' => $status['category'],
                    'position' => $i + 1,
                ]);
            }

            $this->setMember->handle($project, $creator->id, ProjectRole::Lead);

            if (! empty($data['team_ids'])) {
                $this->assignTeams->handle($project, $data['team_ids']);
            }

            return $project;
        });
    }
}
