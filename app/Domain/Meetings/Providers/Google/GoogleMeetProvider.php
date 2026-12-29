<?php

namespace App\Domain\Meetings\Providers\Google;

use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Providers\AttendanceRecord;
use App\Domain\Meetings\Providers\AttendanceReport;
use App\Domain\Meetings\Providers\MeetingDetails;
use App\Domain\Meetings\Providers\OnlineMeeting;
use App\Domain\Meetings\Providers\OnlineMeetingProvider;
use App\Domain\Meetings\Providers\OrganizerAccount;
use App\Domain\Meetings\Providers\ProviderException;
use Carbon\CarbonImmutable;

/**
 * Google Meet on the company's own Google account. Meetings are made as
 * the organizer account the admin signed in with, as Meet meeting spaces
 * (a link with no time of its own, so moving a meeting changes nothing
 * in Google). Who attended comes from Meet's conference records, and
 * their email addresses from the company's directory.
 */
class GoogleMeetProvider implements OnlineMeetingProvider
{
    /** Participants Taskora reads for one meeting, at most. */
    private const MAX_PARTICIPANTS = 500;

    public function __construct(private GoogleClient $google) {}

    public function testConnection(MeetingConnection $connection): void
    {
        $this->google->checkClient($connection);
    }

    public function forget(MeetingConnection $connection): void
    {
        $this->google->forget($connection);
    }

    public function authorizationUrl(MeetingConnection $connection, string $state, string $redirectUri): string
    {
        $query = array_filter([
            'client_id' => $connection->client_id,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', GoogleClient::SCOPES),
            'access_type' => 'offline',
            // Asked every time, so Google always hands back a refresh token.
            'prompt' => 'consent select_account',
            'include_granted_scopes' => 'true',
            'state' => $state,
            'login_hint' => $connection->organizer_email,
        ], fn ($value) => filled($value));

        return GoogleClient::AUTHORIZE.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function connectOrganizer(MeetingConnection $connection, string $code, string $redirectUri): OrganizerAccount
    {
        $tokens = $this->google->exchangeCode($connection, $code, $redirectUri);
        $refresh = $tokens['refresh_token'] ?? null;
        $granted = explode(' ', (string) ($tokens['scope'] ?? ''));

        // Google lets people untick permissions on its consent screen.
        if (! is_string($refresh) || $refresh === '' || ! in_array(GoogleClient::REQUIRED_SCOPE, $granted, true)) {
            throw new ProviderException(ProviderException::PERMISSION, 'missing refresh token or scope');
        }

        $me = $this->google->send('GET', GoogleClient::USERINFO, (string) $tokens['access_token']);
        $email = mb_strtolower((string) ($me['email'] ?? ''));

        return new OrganizerAccount(
            id: (string) ($me['sub'] ?? ''),
            email: $email,
            name: (string) ($me['name'] ?? $email),
            refreshToken: $refresh,
        );
    }

    public function createMeeting(MeetingConnection $connection, MeetingDetails $details): OnlineMeeting
    {
        $space = $this->google->send('POST', GoogleClient::MEET.'/spaces', $this->google->organizerToken($connection));

        return $this->meeting($space, $details->title, $details->startsAt, $details->endsAt)
            ?? throw new ProviderException(ProviderException::REJECTED, 'no join link');
    }

    public function updateMeeting(MeetingConnection $connection, string $externalId, MeetingDetails $details): void
    {
        // A Meet link has no time or title of its own: nothing to move.
    }

    public function cancelMeeting(MeetingConnection $connection, string $externalId): void
    {
        // Google keeps meeting spaces; an unused link simply goes unused.
    }

    public function findMeetings(MeetingConnection $connection, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $events = $this->google->all(GoogleClient::CALENDAR.'/calendars/primary/events', $this->google->organizerToken($connection), 'items', [
            'timeMin' => $from->utc()->format('Y-m-d\TH:i:s\Z'),
            'timeMax' => $to->utc()->format('Y-m-d\TH:i:s\Z'),
            'singleEvents' => 'true',
            'orderBy' => 'startTime',
            'maxResults' => '50',
        ], maxPages: 2);

        $meetings = [];

        foreach ($events as $event) {
            $link = $event['hangoutLink'] ?? null;

            if (! is_string($link) || ! MeetingProvider::GoogleMeet->ownsLink($link) || ($event['status'] ?? '') === 'cancelled') {
                continue;
            }

            $meetings[] = new OnlineMeeting(
                externalId: null,
                joinUrl: $link,
                title: (string) ($event['summary'] ?? ''),
                startsAt: $this->time($event['start']['dateTime'] ?? null),
                endsAt: $this->time($event['end']['dateTime'] ?? null),
            );
        }

        return $meetings;
    }

    public function meetingForJoinUrl(MeetingConnection $connection, string $joinUrl): ?OnlineMeeting
    {
        $code = MeetingProvider::meetCode($joinUrl);

        if ($code === null) {
            return null;
        }

        try {
            // A meeting code works in place of the space's name.
            $space = $this->google->send('GET', GoogleClient::MEET.'/spaces/'.$code, $this->google->organizerToken($connection));
        } catch (ProviderException $e) {
            if (in_array($e->reason, [ProviderException::NOT_FOUND, ProviderException::PERMISSION, ProviderException::REJECTED], true)) {
                return null;
            }

            throw $e;
        }

        return $this->meeting($space);
    }

    public function attendance(MeetingConnection $connection, string $externalId): array
    {
        if (! preg_match('#^spaces/[A-Za-z0-9_-]+$#', $externalId)) {
            return [];
        }

        $token = $this->google->organizerToken($connection);
        $conferences = $this->google->all(GoogleClient::MEET.'/conferenceRecords', $token, 'conferenceRecords', [
            'filter' => 'space.name = "'.$externalId.'"',
            'pageSize' => '100',
        ], maxPages: 1);

        $emails = [];
        $reports = [];

        foreach ($conferences as $conference) {
            $name = $conference['name'] ?? null;
            $started = $this->time($conference['startTime'] ?? null);

            if (! is_string($name) || ! $started) {
                continue;
            }

            $records = [];
            $participants = $this->google->all(GoogleClient::MEET.'/'.$name.'/participants', $token, 'participants', ['pageSize' => '250'], maxPages: 2);

            foreach (array_slice($participants, 0, self::MAX_PARTICIPANTS) as $participant) {
                if ($record = $this->record($connection, $token, $participant, $emails)) {
                    $records[] = $record;
                }
            }

            $ended = $this->time($conference['endTime'] ?? null);
            $reports[] = new AttendanceReport($started, $ended ?? $started, $records);
        }

        return $reports;
    }

    /**
     * @param  array<string, mixed>  $participant
     * @param  array<string, string|null>  $emails  directory lookups already made in this read
     */
    private function record(MeetingConnection $connection, string $token, array $participant, array &$emails): ?AttendanceRecord
    {
        $name = $participant['name'] ?? null;

        if (! is_string($name)) {
            return null;
        }

        $intervals = [];
        $sessions = $this->google->all(GoogleClient::MEET.'/'.$name.'/participantSessions', $token, 'participantSessions', ['pageSize' => '250'], maxPages: 1);

        foreach ($sessions as $session) {
            $joined = $this->time($session['startTime'] ?? null);
            $left = $this->time($session['endTime'] ?? null);

            // Still in the meeting: counted on the next read.
            if ($joined && $left) {
                $intervals[] = ['joined_at' => $joined, 'left_at' => $left, 'seconds' => max(0, (int) $joined->diffInSeconds($left))];
            }
        }

        if ($intervals === []) {
            return null;
        }

        $who = (array) ($participant['signedinUser'] ?? $participant['anonymousUser'] ?? $participant['phoneUser'] ?? []);
        $user = isset($who['user']) && is_string($who['user']) ? $who['user'] : null;
        $display = is_string($who['displayName'] ?? null) && $who['displayName'] !== '' ? $who['displayName'] : null;
        $isOrganizer = $user !== null && filled($connection->organizer_account_id) && $user === 'users/'.$connection->organizer_account_id;

        $email = match (true) {
            $user === null => null,
            $isOrganizer => $connection->organizer_email,
            array_key_exists($user, $emails) => $emails[$user],
            default => $emails[$user] = $this->emailOf($token, $user),
        };

        return new AttendanceRecord(
            email: $email !== null && $email !== '' ? mb_strtolower($email) : null,
            name: $display ?? $email ?? '—',
            role: $isOrganizer ? 'Organizer' : 'Attendee',
            intervals: $intervals,
        );
    }

    /**
     * A signed-in participant's email, from the company's directory. Not
     * every account shares it; then the person shows by name only.
     */
    private function emailOf(string $token, string $user): ?string
    {
        $id = substr($user, strlen('users/'));

        if (! preg_match('/^[0-9A-Za-z_-]+$/', $id)) {
            return null;
        }

        try {
            $person = $this->google->send('GET', GoogleClient::PEOPLE.'/people/'.$id, $token,
                query: 'personFields=emailAddresses&sources=READ_SOURCE_TYPE_PROFILE&sources=READ_SOURCE_TYPE_DOMAIN_CONTACT');
        } catch (ProviderException $e) {
            if ($e->reason === ProviderException::THROTTLED || $e->reason === ProviderException::UNAVAILABLE) {
                throw $e;
            }

            return null;
        }

        $first = null;

        foreach ((array) ($person['emailAddresses'] ?? []) as $address) {
            $value = is_array($address) && is_string($address['value'] ?? null) ? $address['value'] : null;

            if ($value !== null && ($address['metadata']['primary'] ?? false)) {
                return $value;
            }

            $first ??= $value;
        }

        return $first;
    }

    /**
     * @param  array<string, mixed>  $space
     */
    private function meeting(array $space, ?string $title = null, ?CarbonImmutable $startsAt = null, ?CarbonImmutable $endsAt = null): ?OnlineMeeting
    {
        $link = $space['meetingUri'] ?? null;
        $name = $space['name'] ?? null;

        if (! is_string($link) || $link === '') {
            return null;
        }

        return new OnlineMeeting(
            externalId: is_string($name) ? $name : null,
            joinUrl: $link,
            title: $title,
            startsAt: $startsAt,
            endsAt: $endsAt,
        );
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
