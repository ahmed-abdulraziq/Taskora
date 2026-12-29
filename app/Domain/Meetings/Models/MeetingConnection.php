<?php

namespace App\Domain\Meetings\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Meetings\Enums\ConnectionStatus;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\OrganizerStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A company's own connection to an online meeting service (T-305): its
 * app's details, whether it is on, what the last test found, and the one
 * organizer account meetings are made in. The secret and the organizer's
 * token are encrypted and never leave the server.
 *
 * @property int $id
 * @property int $company_id
 * @property MeetingProvider $provider
 * @property string|null $tenant_id
 * @property string|null $client_id
 * @property string|null $client_secret
 * @property CarbonImmutable|null $secret_expires_on
 * @property CarbonImmutable|null $secret_reminded_at
 * @property bool $enabled
 * @property ConnectionStatus $status
 * @property string|null $status_reason
 * @property CarbonImmutable|null $tested_at
 * @property string|null $organizer_email
 * @property string|null $organizer_name
 * @property string|null $organizer_account_id
 * @property string|null $organizer_refresh_token
 * @property OrganizerStatus|null $organizer_status
 * @property CarbonImmutable|null $organizer_connected_at
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class MeetingConnection extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'provider', 'tenant_id', 'client_id', 'client_secret', 'secret_expires_on', 'enabled',
        'organizer_email', 'updated_by',
    ];

    protected $hidden = ['client_secret', 'organizer_refresh_token'];

    protected $attributes = [
        'enabled' => false,
        'status' => 'untested',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'updated_by' => 'integer',
            'provider' => MeetingProvider::class,
            'client_secret' => 'encrypted',
            'organizer_refresh_token' => 'encrypted',
            'secret_expires_on' => 'immutable_date',
            'secret_reminded_at' => 'immutable_datetime',
            'enabled' => 'boolean',
            'status' => ConnectionStatus::class,
            'tested_at' => 'immutable_datetime',
            'organizer_status' => OrganizerStatus::class,
            'organizer_connected_at' => 'immutable_datetime',
        ];
    }

    /**
     * Whether everything the app needs has been filled in.
     */
    public function isConfigured(): bool
    {
        $needsTenant = $this->provider === MeetingProvider::Teams;

        return filled($this->client_id) && filled($this->client_secret) && (! $needsTenant || filled($this->tenant_id));
    }

    /**
     * The line the settings screen shows: not_set_up, off, untested,
     * active or credentials_wrong.
     */
    public function state(): string
    {
        return match (true) {
            ! $this->isConfigured() => 'not_set_up',
            ! $this->enabled => 'off',
            $this->status === ConnectionStatus::Failed => 'credentials_wrong',
            $this->status === ConnectionStatus::Active => 'active',
            default => 'untested',
        };
    }

    /**
     * On, with details that passed their test.
     */
    public function isActive(): bool
    {
        return $this->state() === 'active';
    }

    public function organizerConnected(): bool
    {
        return $this->organizer_status === OrganizerStatus::Connected && filled($this->organizer_refresh_token);
    }
}
