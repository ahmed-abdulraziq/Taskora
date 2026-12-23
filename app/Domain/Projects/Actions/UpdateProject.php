<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Clients\Models\Client;
use App\Domain\Projects\Models\Project;
use Illuminate\Validation\ValidationException;

class UpdateProject
{
    public function __construct(private AssignProjectTeams $assignTeams) {}

    /**
     * @param  array<string, mixed>  $data  Validated fields to change: name, key, description, icon, color, status, starts_on, due_on, team_ids, client_id, billable, github_merge_status_id
     */
    public function handle(Project $project, array $data): Project
    {
        if (isset($data['key'])) {
            $data['key'] = strtoupper((string) $data['key']);
        }

        if (array_key_exists('client_id', $data)) {
            $data['client_id'] = self::client($project->company_id, $data['client_id'], $project->client_id);
        }

        // The status for merged pull requests (T-505): one of the project's own.
        if (array_key_exists('github_merge_status_id', $data) && $data['github_merge_status_id'] !== null) {
            $data['github_merge_status_id'] = (int) $data['github_merge_status_id'];

            if (! $project->statuses()->whereKey($data['github_merge_status_id'])->exists()) {
                throw ValidationException::withMessages(['github_merge_status_id' => __('integrations.github.merge_status')]);
            }
        }

        $project->fill(array_intersect_key($data, array_flip([
            'name', 'key', 'description', 'icon', 'color', 'status', 'starts_on', 'due_on', 'client_id', 'billable',
            'github_merge_status_id',
        ])))->save();

        if (array_key_exists('team_ids', $data)) {
            /** @var list<int> $teamIds */
            $teamIds = array_map('intval', (array) $data['team_ids']);
            $this->assignTeams->handle($project, $teamIds);
        }

        return $project;
    }

    /**
     * The client a project may be put under: one of the company's clients
     * that isn't archived, or the one it already has.
     */
    public static function client(int $companyId, mixed $clientId, ?int $current = null): ?int
    {
        if ($clientId === null || $clientId === '') {
            return null;
        }

        $clientId = (int) $clientId;

        if ($clientId === $current) {
            return $clientId;
        }

        $ok = Client::withoutGlobalScopes()->where('company_id', $companyId)->whereKey($clientId)->whereNull('archived_at')->exists();

        if (! $ok) {
            throw ValidationException::withMessages(['client_id' => __('clients.errors.unavailable')]);
        }

        return $clientId;
    }
}
