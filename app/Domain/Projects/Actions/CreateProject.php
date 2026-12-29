<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Projects\Enums\ProjectStatus;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Domain\Projects\Models\TaskStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a project with the default statuses (To do, In progress, Under
 * review, Done, named in the company's language), or from a template with
 * its statuses, labels, milestones and tasks. Whoever creates it is its
 * Lead.
 */
class CreateProject
{
    public function __construct(
        private UsageLimits $limits,
        private SetProjectMember $setMember,
        private AssignProjectTeams $assignTeams,
        private ManageProjectTemplate $templates,
    ) {}

    /**
     * @param  array{name: string, key: string, description?: string|null, icon?: string|null, color?: string|null, status?: string|null, starts_on?: string|null, due_on?: string|null, team_ids?: list<int>|null, client_id?: int|string|null, billable?: bool|null, template_id?: int|string|null}  $data
     */
    public function handle(Company $company, User $creator, array $data): Project
    {
        $this->limits->ensureCanAddProject($company);
        $template = empty($data['template_id']) ? null : ProjectTemplate::query()->find((int) $data['template_id']);

        if (! $template && ! empty($data['template_id'])) {
            throw ValidationException::withMessages(['template_id' => __('projects.templates.errors.gone')]);
        }

        return DB::transaction(function () use ($company, $creator, $data, $template) {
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

            foreach ($this->statuses($company, $template) as $i => $status) {
                $project->statuses()->create(['company_id' => $company->id, ...$status, 'position' => $i + 1]);
            }

            $this->setMember->handle($project, $creator->id, ProjectRole::Lead);

            if (! empty($data['team_ids'])) {
                $this->assignTeams->handle($project, $data['team_ids']);
            }

            if ($template) {
                $this->templates->fill($project, $template, $creator);
            }

            return $project;
        });
    }

    /**
     * @return list<array{name: string, color: string, category: string}>
     */
    private function statuses(Company $company, ?ProjectTemplate $template): array
    {
        $own = $template ? $this->templates->statuses($template) : [];

        return $own !== [] ? $own : array_map(fn (array $status) => [
            'name' => (string) __('projects.default_statuses.'.$status['key'], [], $company->locale),
            'color' => $status['color'],
            'category' => $status['category']->value,
        ], TaskStatus::DEFAULTS);
    }
}
