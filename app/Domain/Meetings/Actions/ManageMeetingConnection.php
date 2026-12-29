<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Enums\ConnectionStatus;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\OrganizerStatus;
use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Providers\ProviderException;
use App\Domain\Meetings\Support\MeetingConnections;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Settings → Integrations (T-305, T-307): an Owner or Admin enters the
 * company's own app details, turns the connection on or off, tests it,
 * signs in the organizer account once, or resets it all. Changing the
 * details means testing again; changing the app means signing the
 * organizer in again.
 */
class ManageMeetingConnection
{
    public function __construct(private MeetingConnections $connections) {}

    /**
     * @param  array<string, mixed>  $data  tenant_id, client_id, client_secret (empty keeps it),
     *                                      secret_expires_on, enabled, organizer_email
     */
    public function save(Company $company, User $actor, MeetingProvider $provider, array $data): MeetingConnection
    {
        $connection = $this->connections->find($company, $provider)
            ?? new MeetingConnection(['company_id' => $company->id, 'provider' => $provider]);
        $this->forget($connection);

        // Only Microsoft has a tenant, and a secret that runs out on a date.
        $teams = $provider === MeetingProvider::Teams;

        $connection->fill([
            'tenant_id' => $teams ? $this->clean($data['tenant_id'] ?? null) : null,
            'client_id' => $this->clean($data['client_id'] ?? null),
            'secret_expires_on' => $teams ? ($data['secret_expires_on'] ?? null) : null,
            'enabled' => (bool) ($data['enabled'] ?? false),
            'organizer_email' => ($email = $this->clean($data['organizer_email'] ?? null)) ? mb_strtolower($email) : null,
            'updated_by' => $actor->id,
        ]);

        if (filled($secret = $this->clean($data['client_secret'] ?? null))) {
            $connection->client_secret = $secret;
        }

        $appChanged = $connection->isDirty(['tenant_id', 'client_id']);
        $detailsChanged = $appChanged || $connection->isDirty('client_secret');

        if ($detailsChanged) {
            $connection->forceFill(['status' => ConnectionStatus::Untested, 'status_reason' => null, 'tested_at' => null]);
        }

        if ($connection->isDirty(['client_secret', 'secret_expires_on'])) {
            $connection->forceFill(['secret_reminded_at' => null]);
        }

        // Another app, or another organizer: the old sign-in can't be used.
        if ($connection->exists && ($appChanged || ($connection->isDirty('organizer_email') && $connection->organizer_email
            && $connection->getOriginal('organizer_email') !== null))) {
            $this->forgetOrganizer($connection);
        }

        $changed = array_keys(array_diff_key($connection->getDirty(), array_flip(['updated_by', 'updated_at'])));
        $connection->save();

        if ($changed !== []) {
            AuditLog::record($actor, 'integration.updated', $connection, [
                'service' => $provider->value,
                // Which fields changed, never their values.
                'fields' => array_values(array_intersect($changed, ['tenant_id', 'client_id', 'client_secret', 'secret_expires_on', 'enabled', 'organizer_email'])),
            ]);
        }

        if ($detailsChanged && $connection->isConfigured()) {
            $this->test($connection);
        }

        return $connection;
    }

    /**
     * Asks the service for a token with the saved details.
     */
    public function test(MeetingConnection $connection): MeetingConnection
    {
        if (! $connection->isConfigured()) {
            throw ValidationException::withMessages(['client_id' => __('integrations.errors.not_set_up')]);
        }

        try {
            $this->connections->client($connection->provider)->testConnection($connection);
            $connection->forceFill(['status' => ConnectionStatus::Active, 'status_reason' => null]);
        } catch (ProviderException $e) {
            $connection->forceFill([
                'status' => $e->reason === ProviderException::UNAVAILABLE ? ConnectionStatus::Untested : ConnectionStatus::Failed,
                'status_reason' => $e->reason,
            ]);
        }

        $connection->forceFill(['tested_at' => now()])->save();

        return $connection;
    }

    /**
     * Removes the company's details and sign-in. Meetings already made
     * keep their links.
     */
    public function reset(MeetingConnection $connection, User $actor): void
    {
        $this->forget($connection);
        AuditLog::record($actor, 'integration.reset', null, ['service' => $connection->provider->value]);
        $connection->delete();
    }

    /**
     * Where to send the admin to sign in with the organizer account.
     */
    public function authorizationUrl(MeetingConnection $connection, string $state, string $redirectUri): string
    {
        if (! $connection->isActive()) {
            throw ValidationException::withMessages(['organizer' => __('integrations.errors.test_first')]);
        }

        return $this->connections->client($connection->provider)->authorizationUrl($connection, $state, $redirectUri);
    }

    /**
     * Keeps the organizer account the admin signed in with. It has to be
     * the account named in the settings, when one is named.
     */
    public function connectOrganizer(MeetingConnection $connection, User $actor, string $code, string $redirectUri): MeetingConnection
    {
        try {
            $account = $this->connections->client($connection->provider)->connectOrganizer($connection, $code, $redirectUri);
        } catch (ProviderException $e) {
            throw ValidationException::withMessages(['organizer' => (string) __('integrations.reasons.'.$connection->provider->value.'.'.$e->reason)]);
        }

        if ($connection->organizer_email && $account->email !== $connection->organizer_email) {
            throw ValidationException::withMessages(['organizer' => __('integrations.errors.wrong_organizer', [
                'expected' => $connection->organizer_email,
                'actual' => $account->email,
            ])]);
        }

        $this->forget($connection);
        $connection->forceFill([
            'organizer_email' => $account->email,
            'organizer_name' => mb_substr($account->name, 0, 255),
            'organizer_account_id' => $account->id ?: null,
            'organizer_refresh_token' => $account->refreshToken,
            'organizer_status' => OrganizerStatus::Connected,
            'organizer_connected_at' => now(),
        ])->save();

        AuditLog::record($actor, 'integration.organizer_connected', $connection, ['service' => $connection->provider->value, 'account' => $account->email]);

        return $connection;
    }

    public function disconnectOrganizer(MeetingConnection $connection, User $actor): void
    {
        $this->forget($connection);
        $this->forgetOrganizer($connection);
        $connection->save();

        AuditLog::record($actor, 'integration.organizer_disconnected', $connection, ['service' => $connection->provider->value]);
    }

    private function forget(MeetingConnection $connection): void
    {
        $this->connections->client($connection->provider)->forget($connection);
    }

    private function forgetOrganizer(MeetingConnection $connection): void
    {
        $connection->forceFill([
            'organizer_refresh_token' => null,
            'organizer_status' => null,
            'organizer_account_id' => null,
            'organizer_name' => null,
            'organizer_connected_at' => null,
        ]);
    }

    private function clean(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
