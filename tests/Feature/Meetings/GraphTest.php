<?php

use App\Domain\Meetings\Enums\ConnectionStatus;
use App\Domain\Meetings\Enums\OrganizerStatus;
use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Providers\MeetingDetails;
use App\Domain\Meetings\Providers\ProviderException;
use App\Domain\Meetings\Providers\Teams\TeamsProvider;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/*
 * Microsoft Graph as Teams uses it (T-306): every call is faked, so these
 * check what Taskora sends and how it reads what comes back.
 */

const TOKEN_URL = 'https://login.microsoftonline.com/contoso.onmicrosoft.com/oauth2/v2.0/token';

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();

    [, $this->company] = memberOf();
    $this->connection = inCompany($this->company, function () {
        $connection = new MeetingConnection([
            'company_id' => $this->company->id,
            'provider' => 'teams',
            'tenant_id' => 'contoso.onmicrosoft.com',
            'client_id' => 'client-123',
            'client_secret' => 'super-secret-value',
            'enabled' => true,
            'organizer_email' => 'meetings@contoso.com',
        ]);
        $connection->forceFill([
            'status' => ConnectionStatus::Active,
            'organizer_status' => OrganizerStatus::Connected,
            'organizer_refresh_token' => 'refresh-1',
            'organizer_account_id' => 'organizer-id',
        ])->save();

        return $connection;
    });
    $this->teams = app(TeamsProvider::class);
});

function teamsDetails(): MeetingDetails
{
    return new MeetingDetails('Sprint review', CarbonImmutable::parse('2026-12-20 08:00', 'UTC'), CarbonImmutable::parse('2026-12-20 09:00', 'UTC'));
}

it('tests the details with an app token from the company\'s own tenant', function () {
    Http::fake([TOKEN_URL => Http::response(['access_token' => 'app-token', 'expires_in' => 3600])]);

    $this->teams->testConnection($this->connection);

    Http::assertSent(fn (Request $r) => $r->url() === TOKEN_URL
        && $r['grant_type'] === 'client_credentials'
        && $r['client_id'] === 'client-123'
        && $r['scope'] === 'https://graph.microsoft.com/.default');
});

it('says the details are wrong without ever putting the secret in the error', function () {
    Http::fake([TOKEN_URL => Http::response([
        'error' => 'invalid_client',
        'error_description' => 'AADSTS7000215: Invalid client secret provided.',
        'error_codes' => [7000215],
    ], 401)]);

    try {
        $this->teams->testConnection($this->connection);
        $this->fail('Expected a ProviderException');
    } catch (ProviderException $e) {
        expect($e->reason)->toBe(ProviderException::CREDENTIALS)
            ->and($e->getMessage())->not->toContain('super-secret-value')
            ->and($e->getMessage())->toContain('AADSTS7000215');
    }
});

it('makes the meeting as the organizer, keeps a new refresh token, and reuses the access token', function () {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'organizer-token', 'refresh_token' => 'refresh-2', 'expires_in' => 3600]),
        'https://graph.microsoft.com/v1.0/me/onlineMeetings' => Http::response([
            'id' => 'meeting-1',
            'joinWebUrl' => 'https://teams.microsoft.com/l/meetup-join/abc',
            'subject' => 'Sprint review',
        ], 201),
    ]);

    $made = $this->teams->createMeeting($this->connection, teamsDetails());
    $this->teams->createMeeting($this->connection->fresh(), teamsDetails());

    expect($made->externalId)->toBe('meeting-1')
        ->and($made->joinUrl)->toBe('https://teams.microsoft.com/l/meetup-join/abc')
        ->and($this->connection->fresh()->organizer_refresh_token)->toBe('refresh-2');

    Http::assertSentCount(3);
    Http::assertSent(fn (Request $r) => $r->url() === TOKEN_URL && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'refresh-1');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && str_ends_with($r->url(), '/me/onlineMeetings')
        && $r->hasHeader('Authorization', 'Bearer organizer-token')
        && $r['subject'] === 'Sprint review'
        && $r['startDateTime'] === '2026-12-20T08:00:00Z'
        && $r['endDateTime'] === '2026-12-20T09:00:00Z');
});

it('waits as long as Graph asks when it throttles, then carries on', function () {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'organizer-token', 'expires_in' => 3600]),
        'https://graph.microsoft.com/v1.0/me/onlineMeetings/meeting-1' => Http::sequence()
            ->push(['error' => ['code' => 'TooManyRequests']], 429, ['Retry-After' => '7'])
            ->push(['error' => ['code' => 'ServiceUnavailable']], 503, ['Retry-After' => '2'])
            ->push([], 204),
    ]);

    $this->teams->updateMeeting($this->connection, 'meeting-1', teamsDetails());

    Sleep::assertSequence([Sleep::for(7)->seconds(), Sleep::for(2)->seconds()]);
});

it('gives up after three throttled tries', function () {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'organizer-token', 'expires_in' => 3600]),
        'https://graph.microsoft.com/v1.0/me/onlineMeetings' => Http::response(['error' => ['code' => 'TooManyRequests']], 429, ['Retry-After' => '1']),
    ]);

    expect(fn () => $this->teams->createMeeting($this->connection, teamsDetails()))
        ->toThrow(fn (ProviderException $e) => expect($e->reason)->toBe(ProviderException::THROTTLED));
});

it('reports an organizer whose sign-in stopped working', function () {
    Http::fake([TOKEN_URL => Http::response(['error' => 'invalid_grant', 'error_codes' => [70008]], 400)]);

    expect(fn () => $this->teams->createMeeting($this->connection, teamsDetails()))
        ->toThrow(fn (ProviderException $e) => expect($e->reason)->toBe(ProviderException::ORGANIZER));
});

it('reads each run\'s attendance report with every join and leave', function () {
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'organizer-token', 'expires_in' => 3600]),
        'https://graph.microsoft.com/v1.0/me/onlineMeetings/meeting-1/attendanceReports' => Http::response(['value' => [[
            'id' => 'report-1',
            'meetingStartDateTime' => '2026-12-20T08:01:00Z',
            'meetingEndDateTime' => '2026-12-20T08:59:00Z',
        ]]]),
        'https://graph.microsoft.com/v1.0/me/onlineMeetings/meeting-1/attendanceReports/report-1/attendanceRecords' => Http::response(['value' => [[
            'emailAddress' => 'Mona@Contoso.com',
            'totalAttendanceInSeconds' => 1500,
            'role' => 'Attendee',
            'identity' => ['id' => 'x', 'displayName' => 'Mona Adel'],
            'attendanceIntervals' => [
                ['joinDateTime' => '2026-12-20T08:02:00.123Z', 'leaveDateTime' => '2026-12-20T08:20:00Z', 'durationInSeconds' => 1080],
                ['joinDateTime' => '2026-12-20T08:30:00Z', 'leaveDateTime' => '2026-12-20T08:37:00Z', 'durationInSeconds' => 420],
            ],
        ]]]),
    ]);

    $reports = $this->teams->attendance($this->connection, 'meeting-1');

    expect($reports)->toHaveCount(1)
        ->and($reports[0]->startedAt->toIso8601String())->toBe('2026-12-20T08:01:00+00:00')
        ->and($reports[0]->records[0]->email)->toBe('mona@contoso.com')
        ->and($reports[0]->records[0]->name)->toBe('Mona Adel')
        ->and($reports[0]->records[0]->intervals)->toHaveCount(2)
        ->and($reports[0]->records[0]->intervals[1]['seconds'])->toBe(420);
});

it('finds the organizer\'s Teams meetings with the app\'s own token while the organizer is disconnected', function () {
    $this->connection->forceFill(['organizer_status' => OrganizerStatus::NeedsReconnect])->save();
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'app-token', 'expires_in' => 3600]),
        'https://graph.microsoft.com/v1.0/users/organizer-id/calendarView*' => Http::response(['value' => [
            ['subject' => 'Made in Teams', 'isOnlineMeeting' => true, 'onlineMeeting' => ['joinUrl' => 'https://teams.microsoft.com/l/meetup-join/xyz'],
                'start' => ['dateTime' => '2026-12-20T08:00:00.0000000'], 'end' => ['dateTime' => '2026-12-20T09:00:00.0000000']],
            ['subject' => 'Lunch', 'isOnlineMeeting' => false],
            ['subject' => 'Zoom call', 'isOnlineMeeting' => true, 'onlineMeeting' => ['joinUrl' => 'https://zoom.us/j/1']],
        ]]),
    ]);

    $found = $this->teams->findMeetings($this->connection->fresh(), CarbonImmutable::parse('2026-12-19 22:00', 'UTC'), CarbonImmutable::parse('2026-12-20 22:00', 'UTC'));

    expect($found)->toHaveCount(1)
        ->and($found[0]->title)->toBe('Made in Teams')
        ->and($found[0]->startsAt->toIso8601String())->toBe('2026-12-20T08:00:00+00:00');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/users/organizer-id/calendarView')
        && $r->hasHeader('Authorization', 'Bearer app-token')
        && $r->hasHeader('Prefer', 'outlook.timezone="UTC"'));
});

it('sends the admin to the company\'s own tenant to sign in, asking for offline access', function () {
    $url = $this->teams->authorizationUrl($this->connection, 'state-123', 'https://taskora.test/integrations/teams/callback');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith('https://login.microsoftonline.com/contoso.onmicrosoft.com/oauth2/v2.0/authorize?')
        ->and($query['client_id'])->toBe('client-123')
        ->and($query['state'])->toBe('state-123')
        ->and($query['login_hint'])->toBe('meetings@contoso.com')
        ->and(explode(' ', $query['scope']))->toContain('offline_access', 'OnlineMeetings.ReadWrite', 'OnlineMeetingArtifact.Read.All');
});
