<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Enums\ConnectionStatus;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\OrganizerStatus;
use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Notifications\OnlineMeetingsNeedAttention;
use App\Domain\Meetings\Providers\FakeMeetingProvider;
use App\Domain\Meetings\Providers\OnlineMeetingProvider;
use App\Domain\Meetings\Providers\ProviderException;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * A company's connections to online meeting services (T-305, T-314):
 * whether one can be used, which client talks to it, and what happens
 * when it stops working. MEETINGS_ENABLED turns them all off at once.
 */
class MeetingConnections
{
    /**
     * Whether online meetings are on for this Taskora at all.
     */
    public function enabled(): bool
    {
        return (bool) config('taskora.meetings.online', true);
    }

    public function find(Company $company, MeetingProvider $provider): ?MeetingConnection
    {
        if (! $provider->isOnline()) {
            return null;
        }

        return MeetingConnection::query()->where('company_id', $company->id)->where('provider', $provider->value)->first();
    }

    public function client(MeetingProvider $provider): OnlineMeetingProvider
    {
        if (config('taskora.meetings.fake')) {
            return app(FakeMeetingProvider::class);
        }

        $client = app('meetings.providers.'.$provider->value);
        assert($client instanceof OnlineMeetingProvider);

        return $client;
    }

    /**
     * New meetings can be made there: on, tested, organizer signed in.
     */
    public function canCreate(Company $company, MeetingProvider $provider): bool
    {
        $connection = $this->enabled() ? $this->find($company, $provider) : null;

        return $connection !== null && $connection->isActive() && $connection->organizerConnected();
    }

    /**
     * An existing meeting there can be linked: on and tested, with an
     * organizer account to look in, even one that needs signing in again.
     */
    public function canLink(Company $company, MeetingProvider $provider): bool
    {
        $connection = $this->enabled() ? $this->find($company, $provider) : null;

        return $connection !== null && $connection->isActive()
            && ($connection->organizerConnected() || filled($connection->organizer_account_id) || filled($connection->organizer_email));
    }

    /**
     * Records what a failed call says about the connection, and tells the
     * company's Owners and Admins the first time it stops working.
     */
    public function failed(MeetingConnection $connection, ProviderException $e): void
    {
        Log::warning('Online meeting call failed', [
            'company_id' => $connection->company_id,
            'provider' => $connection->provider->value,
            'reason' => $e->reason,
            'detail' => $e->getMessage(),
        ]);

        if ($e->reason === ProviderException::ORGANIZER && $connection->organizer_status === OrganizerStatus::Connected) {
            $connection->forceFill(['organizer_status' => OrganizerStatus::NeedsReconnect])->save();
            $this->notifyAdmins($connection, 'organizer');
        }

        if ($e->reason === ProviderException::CREDENTIALS && $connection->status !== ConnectionStatus::Failed) {
            $connection->forceFill(['status' => ConnectionStatus::Failed, 'status_reason' => $e->reason, 'tested_at' => now()])->save();
            $this->notifyAdmins($connection, 'credentials');
        }
    }

    /**
     * Emails the company's Owners and Admins about the connection.
     *
     * @param  'organizer'|'credentials'|'secret_expiring'  $reason
     */
    public function notifyAdmins(MeetingConnection $connection, string $reason): int
    {
        $company = Company::query()->find($connection->company_id);

        if (! $company) {
            return 0;
        }

        $admins = User::query()
            ->whereIn('id', $company->memberships()->whereIn('role', [CompanyRole::Owner, CompanyRole::Admin])->where('status', MemberStatus::Active)->select('user_id'))
            ->get();

        foreach ($admins as $admin) {
            $admin->notify((new OnlineMeetingsNeedAttention($company, $connection, $reason))->locale($admin->locale ?: ($company->locale ?: app()->getLocale())));
        }

        return $admins->count();
    }
}
