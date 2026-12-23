<?php

namespace App\Domain\Meetings\Providers\Teams;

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
 * Microsoft Teams on the company's own Microsoft 365 (T-306 to T-309,
 * T-503). Meetings are made as the organizer account the admin signed in
 * with (delegated, with offline access). Finding meetings to link works
 * with the app's own permissions too, so an admin can still link a
 * meeting while the organizer needs connecting again.
 */
class TeamsProvider implements OnlineMeetingProvider
{
    public function __construct(private GraphClient $graph) {}

    public function testConnection(MeetingConnection $connection): void
    {
        $this->graph->appToken($connection, fresh: true);
    }

    public function authorizationUrl(MeetingConnection $connection, string $state, string $redirectUri): string
    {
        $query = array_filter([
            'client_id' => $connection->client_id,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'response_mode' => 'query',
            'scope' => implode(' ', GraphClient::SCOPES),
            'state' => $state,
            'prompt' => 'select_account',
            'login_hint' => $connection->organizer_email,
        ], fn ($value) => filled($value));

        return GraphClient::LOGIN.'/'.rawurlencode((string) $connection->tenant_id).'/oauth2/v2.0/authorize?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function connectOrganizer(MeetingConnection $connection, string $code, string $redirectUri): OrganizerAccount
    {
        $tokens = $this->graph->exchangeCode($connection, $code, $redirectUri);
        $refresh = $tokens['refresh_token'] ?? null;

        if (! is_string($refresh) || $refresh === '') {
            // offline_access wasn't granted, so Taskora couldn't keep working
            // as the organizer after this hour.
            throw new ProviderException(ProviderException::PERMISSION, 'no refresh token');
        }

        $me = $this->graph->send('GET', '/me', $tokens['access_token'], query: ['$select' => 'id,displayName,mail,userPrincipalName']);
        $email = (string) ($me['mail'] ?? '') ?: (string) ($me['userPrincipalName'] ?? '');

        return new OrganizerAccount(
            id: (string) ($me['id'] ?? ''),
            email: mb_strtolower($email),
            name: (string) ($me['displayName'] ?? $email),
            refreshToken: $refresh,
        );
    }

    public function createMeeting(MeetingConnection $connection, MeetingDetails $details): OnlineMeeting
    {
        $data = $this->graph->send('POST', '/me/onlineMeetings', $this->graph->organizerToken($connection), $this->body($details));

        return $this->meeting($data) ?? throw new ProviderException(ProviderException::REJECTED, 'no join link');
    }

    public function updateMeeting(MeetingConnection $connection, string $externalId, MeetingDetails $details): void
    {
        $this->graph->send('PATCH', '/me/onlineMeetings/'.rawurlencode($externalId), $this->graph->organizerToken($connection), $this->body($details));
    }

    public function cancelMeeting(MeetingConnection $connection, string $externalId): void
    {
        try {
            $this->graph->send('DELETE', '/me/onlineMeetings/'.rawurlencode($externalId), $this->graph->organizerToken($connection));
        } catch (ProviderException $e) {
            if ($e->reason !== ProviderException::NOT_FOUND) {
                throw $e;
            }
        }
    }

    public function findMeetings(MeetingConnection $connection, CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$base, $token, $asOrganizer] = $this->reader($connection);

        $events = $this->graph->all($base.'/calendarView', $token, [
            'startDateTime' => $from->utc()->format('Y-m-d\TH:i:s\Z'),
            'endDateTime' => $to->utc()->format('Y-m-d\TH:i:s\Z'),
            '$select' => 'subject,start,end,isOnlineMeeting,onlineMeeting,onlineMeetingProvider',
            '$orderby' => 'start/dateTime',
            '$top' => '50',
        ], ['Prefer' => 'outlook.timezone="UTC"'], $asOrganizer, maxPages: 2);

        $meetings = [];

        foreach ($events as $event) {
            $link = $event['onlineMeeting']['joinUrl'] ?? null;

            if (! ($event['isOnlineMeeting'] ?? false) || ! is_string($link) || ! self::isTeamsLink($link)) {
                continue;
            }

            $meetings[] = new OnlineMeeting(
                externalId: null,
                joinUrl: $link,
                title: (string) ($event['subject'] ?? ''),
                startsAt: $this->time($event['start']['dateTime'] ?? null),
                endsAt: $this->time($event['end']['dateTime'] ?? null),
            );
        }

        return $meetings;
    }

    public function meetingForJoinUrl(MeetingConnection $connection, string $joinUrl): ?OnlineMeeting
    {
        [$base, $token, $asOrganizer] = $this->reader($connection);

        try {
            $found = $this->graph->send('GET', $base.'/onlineMeetings', $token, query: [
                '$filter' => "JoinWebUrl eq '".str_replace("'", "''", $joinUrl)."'",
            ], asOrganizer: $asOrganizer);
        } catch (ProviderException $e) {
            if (in_array($e->reason, [ProviderException::NOT_FOUND, ProviderException::PERMISSION, ProviderException::REJECTED], true)) {
                return null;
            }

            throw $e;
        }

        $first = $found['value'][0] ?? null;

        return is_array($first) ? $this->meeting($first) : null;
    }

    public function attendance(MeetingConnection $connection, string $externalId): array
    {
        [$base, $token, $asOrganizer] = $this->reader($connection);
        $path = $base.'/onlineMeetings/'.rawurlencode($externalId).'/attendanceReports';

        $reports = [];

        foreach ($this->graph->all($path, $token, asOrganizer: $asOrganizer, maxPages: 1) as $report) {
            $started = $this->time($report['meetingStartDateTime'] ?? null);
            $ended = $this->time($report['meetingEndDateTime'] ?? null);
            $id = $report['id'] ?? null;

            if (! $started || ! is_string($id)) {
                continue;
            }

            $records = array_map(
                fn (array $record) => $this->record($record),
                $this->graph->all($path.'/'.rawurlencode($id).'/attendanceRecords', $token, asOrganizer: $asOrganizer),
            );

            $reports[] = new AttendanceReport($started, $ended ?? $started, array_values(array_filter($records)));
        }

        return $reports;
    }

    /**
     * Whether a link is a Teams meeting link.
     */
    public static function isTeamsLink(string $url): bool
    {
        $host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));

        return str_starts_with($url, 'https://')
            && ($host === 'teams.microsoft.com' || $host === 'teams.live.com' || str_ends_with($host, '.teams.microsoft.com'));
    }

    /**
     * Calls that read: as the organizer while it is connected, otherwise
     * as the app, on the organizer's mailbox.
     *
     * @return array{0: string, 1: string, 2: bool}
     */
    private function reader(MeetingConnection $connection): array
    {
        if ($connection->organizerConnected()) {
            try {
                return ['/me', $this->graph->organizerToken($connection), true];
            } catch (ProviderException $e) {
                if ($e->reason !== ProviderException::ORGANIZER) {
                    throw $e;
                }
            }
        }

        $user = $connection->organizer_account_id ?: $connection->organizer_email;

        if (blank($user)) {
            throw new ProviderException(ProviderException::ORGANIZER, 'no organizer');
        }

        return ['/users/'.rawurlencode((string) $user), $this->graph->appToken($connection), false];
    }

    /**
     * @return array<string, string>
     */
    private function body(MeetingDetails $details): array
    {
        return [
            'subject' => mb_substr($details->title, 0, 255),
            'startDateTime' => $details->startsAt->utc()->format('Y-m-d\TH:i:s\Z'),
            'endDateTime' => $details->endsAt->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function meeting(array $data): ?OnlineMeeting
    {
        $link = $data['joinWebUrl'] ?? ($data['joinUrl'] ?? null);

        if (! is_string($link) || $link === '') {
            return null;
        }

        return new OnlineMeeting(
            externalId: isset($data['id']) ? (string) $data['id'] : null,
            joinUrl: $link,
            title: isset($data['subject']) ? (string) $data['subject'] : null,
            startsAt: $this->time($data['startDateTime'] ?? null),
            endsAt: $this->time($data['endDateTime'] ?? null),
        );
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function record(array $record): ?AttendanceRecord
    {
        $intervals = [];

        foreach ((array) ($record['attendanceIntervals'] ?? []) as $interval) {
            $joined = $this->time($interval['joinDateTime'] ?? null);
            $left = $this->time($interval['leaveDateTime'] ?? null);

            if ($joined && $left) {
                $intervals[] = ['joined_at' => $joined, 'left_at' => $left, 'seconds' => max(0, (int) ($interval['durationInSeconds'] ?? $joined->diffInSeconds($left)))];
            }
        }

        if ($intervals === []) {
            return null;
        }

        $email = $record['emailAddress'] ?? null;
        $name = $record['identity']['displayName'] ?? null;

        return new AttendanceRecord(
            email: is_string($email) && $email !== '' ? mb_strtolower($email) : null,
            name: is_string($name) && $name !== '' ? $name : (is_string($email) ? $email : '—'),
            role: isset($record['role']) ? (string) $record['role'] : null,
            intervals: $intervals,
        );
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            // Graph sends UTC, sometimes without the trailing Z.
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
