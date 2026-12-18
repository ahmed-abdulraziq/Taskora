<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Models\Meeting;
use Illuminate\Validation\ValidationException;

/**
 * Where meetings can happen in a company (T-314). In a room and on a
 * pasted link always work. Teams shows only while the company's Teams
 * connection is active (T-306); until then, or when it lapses, new
 * meetings fall back to a link and nothing already made changes.
 *
 * The company's default is kept in companies.settings.
 */
class MeetingProviders
{
    public const DEFAULT = 'meetings_default_provider';

    /**
     * @return list<MeetingProvider>
     */
    public function available(Company $company): array
    {
        $providers = [MeetingProvider::InPerson, MeetingProvider::Link];

        if ($this->teamsConnected($company)) {
            $providers[] = MeetingProvider::Teams;
        }

        return $providers;
    }

    public function default(Company $company): MeetingProvider
    {
        $saved = MeetingProvider::tryFrom((string) ($company->settings[self::DEFAULT] ?? ''));

        return $saved && in_array($saved, $this->available($company), true) ? $saved : MeetingProvider::Link;
    }

    public function setDefault(Company $company, MeetingProvider $provider): void
    {
        $this->assertAvailable($company, $provider);
        $company->settings = [...($company->settings ?? []), self::DEFAULT => $provider->value];
        $company->save();
    }

    public function assertAvailable(Company $company, MeetingProvider $provider): void
    {
        if (! in_array($provider, $this->available($company), true)) {
            throw ValidationException::withMessages(['provider' => __('meetings.errors.provider_unavailable')]);
        }
    }

    /**
     * Sets where the meeting happens. A room needs its name, a link needs
     * the link; Teams would create the online meeting (T-306).
     *
     * @param  array<string, mixed>  $data  location, join_url
     */
    public function place(Meeting $meeting, MeetingProvider $provider, array $data): void
    {
        $location = isset($data['location']) ? trim((string) $data['location']) : null;
        $link = isset($data['join_url']) ? trim((string) $data['join_url']) : null;

        $meeting->provider = $provider;
        $meeting->location = $provider === MeetingProvider::InPerson ? ($location ?: null) : null;
        $meeting->join_url = $provider === MeetingProvider::Link ? ($link ?: null) : $meeting->join_url;

        if ($provider === MeetingProvider::InPerson && blank($meeting->location)) {
            throw ValidationException::withMessages(['location' => __('meetings.errors.location_needed')]);
        }

        if ($provider === MeetingProvider::Link && blank($meeting->join_url)) {
            throw ValidationException::withMessages(['join_url' => __('meetings.errors.link_needed')]);
        }

        if ($provider === MeetingProvider::InPerson) {
            $meeting->join_url = null;
        }
    }

    /**
     * Whether the company's Teams connection is active. The connection
     * itself comes with T-306; until then no company has one.
     */
    public function teamsConnected(Company $company): bool
    {
        return false;
    }
}
