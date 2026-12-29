<?php

namespace App\Domain\GitHub\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\GitHub\Models\GitHubConnection;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Settings → Integrations → GitHub (T-505): an Owner or Admin turns the
 * company's webhook on, makes a new secret, pauses it or removes it. The
 * secret is returned once, to be pasted in GitHub, and never shown again.
 */
class ManageGitHubConnection
{
    /**
     * Turns the webhook on, with a new address and secret the first time.
     *
     * @return string|null The new secret, when one was made
     */
    public function enable(Company $company, User $actor): ?string
    {
        $connection = $this->find($company);

        if ($connection !== null) {
            if (! $connection->enabled) {
                $connection->forceFill(['enabled' => true, 'updated_by' => $actor->id])->save();
                AuditLog::record($actor, 'integration.updated', $connection, ['service' => 'github', 'fields' => ['enabled']]);
            }

            return null;
        }

        $secret = $this->newSecret();
        $connection = GitHubConnection::query()->create([
            'company_id' => $company->id,
            'hook_id' => Str::lower(Str::random(32)),
            'secret' => $secret,
            'enabled' => true,
            'updated_by' => $actor->id,
        ]);
        AuditLog::record($actor, 'integration.updated', $connection, ['service' => 'github', 'fields' => ['hook_id', 'secret', 'enabled']]);

        return $secret;
    }

    /**
     * A new secret; GitHub's deliveries signed with the old one stop
     * being accepted at once.
     */
    public function rotate(GitHubConnection $connection, User $actor): string
    {
        $secret = $this->newSecret();
        $connection->forceFill(['secret' => $secret, 'updated_by' => $actor->id])->save();
        AuditLog::record($actor, 'integration.updated', $connection, ['service' => 'github', 'fields' => ['secret']]);

        return $secret;
    }

    public function pause(GitHubConnection $connection, User $actor): void
    {
        if ($connection->enabled) {
            $connection->forceFill(['enabled' => false, 'updated_by' => $actor->id])->save();
            AuditLog::record($actor, 'integration.updated', $connection, ['service' => 'github', 'fields' => ['enabled']]);
        }
    }

    /**
     * Removes the webhook. Links already made stay on their tasks.
     */
    public function remove(GitHubConnection $connection, User $actor): void
    {
        $connection->delete();
        AuditLog::record($actor, 'integration.reset', null, ['service' => 'github']);
    }

    public function find(Company $company): ?GitHubConnection
    {
        return GitHubConnection::query()->where('company_id', $company->id)->first();
    }

    private function newSecret(): string
    {
        return Str::random(40);
    }
}
