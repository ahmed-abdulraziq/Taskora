<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectChannel;
use App\Domain\Projects\Support\TeamsCard;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connects a project to a Teams channel, changes what it hears about,
 * tries it and disconnects it (T-506). Saving turns a channel that
 * turned itself off back on.
 */
class ManageProjectChannel
{
    public function __construct(private PostToChannel $channels, private TeamsCard $cards) {}

    /**
     * @param  array{webhook_url?: string|null, events: list<string>}  $data
     */
    public function save(Project $project, User $actor, array $data): ProjectChannel
    {
        $channel = $project->channel;
        $url = trim((string) ($data['webhook_url'] ?? ''));

        if ($url === '' && ! $channel) {
            throw ValidationException::withMessages(['webhook_url' => __('projects.channel.errors.address_needed')]);
        }

        if ($url !== '') {
            $this->checkAddress($url);
        }

        $fields = [
            'events' => array_values(array_intersect(ProjectChannel::EVENTS, $data['events'])),
            'failures' => 0,
            'last_error' => null,
            'disabled_at' => null,
            ...($url !== '' ? ['webhook_url' => $url] : []),
        ];

        if ($channel) {
            $channel->forceFill($fields)->save();
        } else {
            $channel = ProjectChannel::query()->create([
                ...$fields,
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'created_by' => $actor->id,
            ]);
        }

        if ($url !== '') {
            AuditLog::record($actor, 'channel.connected', $project, ['name' => $project->name, 'host' => $channel->host()]);
        }

        return $channel;
    }

    /**
     * Sends a hello now. Doesn't count towards turning the channel off.
     *
     * @return string|null what went wrong, or null when Teams took it
     */
    public function test(Company $company, Project $project): ?string
    {
        $channel = $project->channel;

        return $channel ? $this->channels->post($channel, $this->cards->test($company, $project)) : 'missing';
    }

    public function remove(Project $project, User $actor): void
    {
        if ($project->channel?->delete()) {
            AuditLog::record($actor, 'channel.removed', $project, ['name' => $project->name]);
        }
    }

    /**
     * Only HTTPS addresses on Microsoft's Workflows hosts: the server posts
     * to whatever is saved here.
     */
    private function checkAddress(string $url): void
    {
        $parts = parse_url($url);
        $host = Str::lower(is_array($parts) ? ($parts['host'] ?? '') : '');
        $allowed = false;

        foreach ((array) config('taskora.channels.hosts') as $suffix) {
            if (is_string($suffix) && $suffix !== '' && ($host === $suffix || Str::endsWith($host, '.'.$suffix))) {
                $allowed = true;
            }
        }

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ! $allowed || isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages(['webhook_url' => __('projects.channel.errors.address')]);
        }
    }
}
