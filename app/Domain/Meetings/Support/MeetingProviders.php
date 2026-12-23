<?php

namespace App\Domain\Meetings\Support;

use App\Domain\Companies\Models\Company;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Models\Meeting;
use Illuminate\Validation\ValidationException;

/**
 * Where meetings can happen in a company (T-314). In a room and on a
 * pasted link always work. Teams and Google Meet show only while the
 * company's own connection to them is on, tested and has its organizer
 * signed in (T-305 to T-307); when it lapses, new meetings fall back to a link and nothing
 * already made changes.
 *
 * The company's default is kept in companies.settings.
 */
class MeetingProviders
{
    public const DEFAULT = 'meetings_default_provider';

    public function __construct(private MeetingConnections $connections) {}

    /**
     * @return list<MeetingProvider>
     */
    public function available(Company $company): array
    {
        $providers = [MeetingProvider::InPerson, MeetingProvider::Link];

        foreach (MeetingProvider::cases() as $provider) {
            if ($provider->isOnline() && $this->connections->canCreate($company, $provider)) {
                $providers[] = $provider;
            }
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
     * the link; an online meeting gets its link from the service once the
     * meeting is saved (OnlineMeetings).
     *
     * @param  array<string, mixed>  $data  location, join_url
     */
    public function place(Meeting $meeting, MeetingProvider $provider, array $data): void
    {
        $location = isset($data['location']) ? trim((string) $data['location']) : null;
        $link = isset($data['join_url']) ? trim((string) $data['join_url']) : null;
        $staysOnline = $provider->isOnline() && $meeting->exists && $meeting->getOriginal('provider') === $provider;

        $meeting->provider = $provider;
        $meeting->location = $provider === MeetingProvider::InPerson ? ($location ?: null) : null;
        $meeting->join_url = match (true) {
            $provider === MeetingProvider::Link => $link ?: null,
            $staysOnline => $meeting->join_url,
            default => null,
        };

        if (! $staysOnline) {
            $meeting->external_id = null;
            $meeting->created_via = null;
            $meeting->online_error = null;
        }

        if ($provider === MeetingProvider::InPerson && blank($meeting->location)) {
            throw ValidationException::withMessages(['location' => __('meetings.errors.location_needed')]);
        }

        if ($provider === MeetingProvider::Link && blank($meeting->join_url)) {
            throw ValidationException::withMessages(['join_url' => __('meetings.errors.link_needed')]);
        }
    }
}
