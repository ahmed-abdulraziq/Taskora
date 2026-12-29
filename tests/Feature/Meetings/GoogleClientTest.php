<?php

use App\Domain\Meetings\Enums\ConnectionStatus;
use App\Domain\Meetings\Enums\OrganizerStatus;
use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Providers\Google\GoogleClient;
use App\Domain\Meetings\Providers\Google\GoogleMeetProvider;
use App\Domain\Meetings\Providers\MeetingDetails;
use App\Domain\Meetings\Providers\ProviderException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/*
 * Google's APIs as Google Meet uses them: every call is faked, so these
 * check what Taskora sends and how it reads what comes back.
 */

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();

    [, $this->company] = memberOf();
    $this->connection = inCompany($this->company, function () {
        $connection = new MeetingConnection([
            'company_id' => $this->company->id,
            'provider' => 'google_meet',
            'client_id' => '123-abc.apps.googleusercontent.com',
            'client_secret' => 'google-secret-value',
            'enabled' => true,
            'organizer_email' => 'meetings@acme.test',
        ]);
        $connection->forceFill([
            'status' => ConnectionStatus::Active,
            'organizer_status' => OrganizerStatus::Connected,
            'organizer_refresh_token' => 'refresh-1',
            'organizer_account_id' => '111',
        ])->save();

        return $connection;
    });
    $this->google = app(GoogleMeetProvider::class);
});

function meetDetails(): MeetingDetails
{
    return new MeetingDetails('Design review', CarbonImmutable::parse('2026-12-20 08:00', 'UTC'), CarbonImmutable::parse('2026-12-20 09:00', 'UTC'));
}

function googleToken(string $token = 'organizer-token'): array
{
    return [GoogleClient::TOKEN => Http::response(['access_token' => $token, 'expires_in' => 3599])];
}

it('accepts the client when Google only refuses the made-up grant', function () {
    Http::fake([GoogleClient::TOKEN => Http::response(['error' => 'invalid_grant', 'error_description' => 'Bad Request'], 400)]);

    $this->google->testConnection($this->connection);

    Http::assertSent(fn (Request $r) => $r->url() === GoogleClient::TOKEN
        && $r['grant_type'] === 'refresh_token'
        && $r['client_id'] === '123-abc.apps.googleusercontent.com'
        && $r['client_secret'] === 'google-secret-value');
});

it('says the details are wrong when Google doesn\'t know the client, without the secret in the message', function () {
    Http::fake([GoogleClient::TOKEN => Http::response(['error' => 'invalid_client', 'error_description' => 'The OAuth client was not found.'], 401)]);

    try {
        $this->google->testConnection($this->connection);
        $this->fail('Expected a ProviderException.');
    } catch (ProviderException $e) {
        expect($e->reason)->toBe(ProviderException::CREDENTIALS)
            ->and($e->getMessage())->not->toContain('google-secret-value');
    }
});

it('sends the admin to Google for offline access with the Meet permissions', function () {
    $url = $this->google->authorizationUrl($this->connection, 'state-123', 'https://taskora.test/integrations/google_meet/callback');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith(GoogleClient::AUTHORIZE)
        ->and($query['access_type'])->toBe('offline')
        ->and($query['prompt'])->toContain('consent')
        ->and($query['login_hint'])->toBe('meetings@acme.test')
        ->and($query['state'])->toBe('state-123')
        ->and(explode(' ', $query['scope']))->toContain(GoogleClient::REQUIRED_SCOPE);
});

it('keeps the organizer\'s account and refresh token, and refuses a sign-in without the Meet permission', function () {
    Http::fake([
        GoogleClient::TOKEN => Http::sequence()
            ->push(['access_token' => 'a1', 'refresh_token' => 'r1', 'scope' => 'openid '.GoogleClient::REQUIRED_SCOPE])
            ->push(['access_token' => 'a2', 'refresh_token' => 'r2', 'scope' => 'openid email']),
        GoogleClient::USERINFO => Http::response(['sub' => '111', 'email' => 'Meetings@Acme.test', 'name' => 'Meetings']),
    ]);

    $account = $this->google->connectOrganizer($this->connection, 'code-1', 'https://taskora.test/cb');
    expect($account->id)->toBe('111')
        ->and($account->email)->toBe('meetings@acme.test')
        ->and($account->refreshToken)->toBe('r1');

    expect(fn () => $this->google->connectOrganizer($this->connection, 'code-2', 'https://taskora.test/cb'))
        ->toThrow(fn (ProviderException $e) => expect($e->reason)->toBe(ProviderException::PERMISSION));
});

it('makes a Meet space as the organizer, reusing the token', function () {
    Http::fake([
        ...googleToken(),
        GoogleClient::MEET.'/spaces' => Http::sequence()
            ->push(['name' => 'spaces/one', 'meetingUri' => 'https://meet.google.com/abc-mnop-xyz', 'meetingCode' => 'abc-mnop-xyz'])
            ->push(['name' => 'spaces/two', 'meetingUri' => 'https://meet.google.com/def-mnop-xyz', 'meetingCode' => 'def-mnop-xyz']),
    ]);

    $first = $this->google->createMeeting($this->connection, meetDetails());
    $this->google->createMeeting($this->connection, meetDetails());

    expect($first->externalId)->toBe('spaces/one')
        ->and($first->joinUrl)->toBe('https://meet.google.com/abc-mnop-xyz');
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $r) => $r->url() === GoogleClient::MEET.'/spaces'
        && $r->method() === 'POST'
        && $r->hasHeader('Authorization', 'Bearer organizer-token')
        && $r->body() === '{}');
});

it('waits as long as Google asks, and treats a rate-limit 403 the same', function () {
    Http::fake([
        ...googleToken(),
        GoogleClient::MEET.'/spaces' => Http::sequence()
            ->push(['error' => ['status' => 'RESOURCE_EXHAUSTED']], 429, ['Retry-After' => '4'])
            ->push(['error' => ['errors' => [['reason' => 'userRateLimitExceeded']]]], 403)
            ->push(['name' => 'spaces/one', 'meetingUri' => 'https://meet.google.com/abc-mnop-xyz']),
    ]);

    $this->google->createMeeting($this->connection, meetDetails());

    Sleep::assertSequence([Sleep::for(4)->seconds(), Sleep::for(4)->seconds()]);
});

it('asks for the organizer again when Google no longer accepts its sign-in', function () {
    Http::fake([GoogleClient::TOKEN => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);

    expect(fn () => $this->google->createMeeting($this->connection, meetDetails()))
        ->toThrow(fn (ProviderException $e) => expect($e->reason)->toBe(ProviderException::ORGANIZER));
});

it('finds the organizer\'s Meet meetings that day, and the space behind a pasted link', function () {
    Http::fake([
        ...googleToken(),
        GoogleClient::CALENDAR.'/calendars/primary/events*' => Http::response(['items' => [
            ['summary' => 'Weekly sync', 'hangoutLink' => 'https://meet.google.com/abc-mnop-xyz', 'start' => ['dateTime' => '2026-12-20T10:00:00+02:00'], 'end' => ['dateTime' => '2026-12-20T11:00:00+02:00']],
            ['summary' => 'Lunch', 'start' => ['dateTime' => '2026-12-20T12:00:00+02:00']],
            ['summary' => 'Cancelled', 'status' => 'cancelled', 'hangoutLink' => 'https://meet.google.com/qqq-mnop-xyz'],
        ]]),
        GoogleClient::MEET.'/spaces/abc-mnop-xyz' => Http::response(['name' => 'spaces/real', 'meetingUri' => 'https://meet.google.com/abc-mnop-xyz']),
        GoogleClient::MEET.'/spaces/zzz-zzzz-zzz' => Http::response(['error' => ['status' => 'NOT_FOUND']], 404),
    ]);

    $found = $this->google->findMeetings($this->connection, CarbonImmutable::parse('2026-12-19 22:00', 'UTC'), CarbonImmutable::parse('2026-12-20 22:00', 'UTC'));
    expect($found)->toHaveCount(1)
        ->and($found[0]->title)->toBe('Weekly sync')
        ->and($found[0]->startsAt->toIso8601String())->toBe('2026-12-20T08:00:00+00:00');

    expect($this->google->meetingForJoinUrl($this->connection, 'https://meet.google.com/abc-mnop-xyz')->externalId)->toBe('spaces/real')
        ->and($this->google->meetingForJoinUrl($this->connection, 'https://meet.google.com/zzz-zzzz-zzz'))->toBeNull();

    Http::assertSent(fn (Request $r) => str_starts_with($r->url(), GoogleClient::CALENDAR) && $r['singleEvents'] === 'true');
});

it('reads who joined each time the space was used, with emails from the directory', function () {
    Http::fake([
        ...googleToken(),
        GoogleClient::MEET.'/conferenceRecords?*' => Http::response(['conferenceRecords' => [
            ['name' => 'conferenceRecords/c1', 'startTime' => '2026-12-20T08:00:00Z', 'endTime' => '2026-12-20T09:00:00Z'],
        ]]),
        GoogleClient::MEET.'/conferenceRecords/c1/participants?*' => Http::response(['participants' => [
            ['name' => 'conferenceRecords/c1/participants/p1', 'signedinUser' => ['user' => 'users/111', 'displayName' => 'Meetings']],
            ['name' => 'conferenceRecords/c1/participants/p2', 'signedinUser' => ['user' => 'users/222', 'displayName' => 'Mona']],
            ['name' => 'conferenceRecords/c1/participants/p3', 'anonymousUser' => ['displayName' => 'Visitor']],
            ['name' => 'conferenceRecords/c1/participants/p4', 'phoneUser' => ['displayName' => 'Phone']],
        ]]),
        GoogleClient::MEET.'/conferenceRecords/c1/participants/p1/participantSessions*' => Http::response(['participantSessions' => [
            ['startTime' => '2026-12-20T08:00:00Z', 'endTime' => '2026-12-20T09:00:00Z'],
        ]]),
        GoogleClient::MEET.'/conferenceRecords/c1/participants/p2/participantSessions*' => Http::response(['participantSessions' => [
            ['startTime' => '2026-12-20T08:05:00Z', 'endTime' => '2026-12-20T08:20:00Z'],
            ['startTime' => '2026-12-20T08:30:00Z', 'endTime' => '2026-12-20T08:50:00Z'],
        ]]),
        GoogleClient::MEET.'/conferenceRecords/c1/participants/p3/participantSessions*' => Http::response(['participantSessions' => [
            ['startTime' => '2026-12-20T08:10:00Z', 'endTime' => '2026-12-20T08:40:00Z'],
        ]]),
        // Still on the call: counted on the next read.
        GoogleClient::MEET.'/conferenceRecords/c1/participants/p4/participantSessions*' => Http::response(['participantSessions' => [
            ['startTime' => '2026-12-20T08:10:00Z'],
        ]]),
        GoogleClient::PEOPLE.'/people/222*' => Http::response(['emailAddresses' => [
            ['value' => 'other@acme.test'],
            ['value' => 'Mona@Acme.test', 'metadata' => ['primary' => true]],
        ]]),
    ]);

    $reports = $this->google->attendance($this->connection, 'spaces/one');

    expect($reports)->toHaveCount(1)
        ->and($reports[0]->startedAt->toIso8601String())->toBe('2026-12-20T08:00:00+00:00');
    $records = collect($reports[0]->records)->keyBy('name');
    expect($records->keys()->all())->toBe(['Meetings', 'Mona', 'Visitor'])
        ->and($records['Meetings']->email)->toBe('meetings@acme.test')
        ->and($records['Meetings']->role)->toBe('Organizer')
        ->and($records['Mona']->email)->toBe('mona@acme.test')
        ->and(array_sum(array_column($records['Mona']->intervals, 'seconds')))->toBe(35 * 60)
        ->and($records['Visitor']->email)->toBeNull();

    Http::assertSent(fn (Request $r) => str_starts_with($r->url(), GoogleClient::MEET.'/conferenceRecords?')
        && $r['filter'] === 'space.name = "spaces/one"');
    // Repeated names, as Google reads them; the organizer is never looked up.
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'sources=READ_SOURCE_TYPE_PROFILE&sources=READ_SOURCE_TYPE_DOMAIN_CONTACT'));
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/people/111'));
});

it('reads nothing for an id that isn\'t a Meet space', function () {
    expect($this->google->attendance($this->connection, '../../etc'))->toBe([]);
    Http::assertNothingSent();
});
