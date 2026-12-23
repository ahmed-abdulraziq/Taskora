<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Meetings\Enums\AttendanceSource;
use App\Domain\Meetings\Enums\ConnectionStatus;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\OnlineOrigin;
use App\Domain\Meetings\Enums\OrganizerStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Notifications\MeetingInvitation;
use App\Domain\Meetings\Notifications\OnlineMeetingsNeedAttention;
use App\Domain\Meetings\Providers\AttendanceRecord;
use App\Domain\Meetings\Providers\AttendanceReport;
use App\Domain\Meetings\Providers\FakeMeetingProvider;
use App\Domain\Meetings\Providers\OnlineMeeting;
use App\Domain\Meetings\Providers\ProviderException;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/*
 * Google Meet on each company's own Google account: the same screens and
 * steps as Teams, with Google's own setup. Google itself is the fake
 * here; GoogleClientTest covers what is sent to Google.
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-17 09:00', 'Africa/Cairo'));
    Notification::fake();

    $this->meet = new FakeMeetingProvider;
    $this->teams = new FakeMeetingProvider;
    app()->instance('meetings.providers.google_meet', $this->meet);
    app()->instance('meetings.providers.teams', $this->teams);

    [$this->owner, $this->company] = memberOf();
    $this->company->forceFill(['timezone' => 'Africa/Cairo'])->save();
    $this->admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);
    $this->member = joinCompany(User::factory()->create(['email' => 'mona@acme.test']), $this->company);
    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->member);
});

/**
 * An online service set up, tested and with its organizer signed in.
 */
function connectService($company, string $provider, array $attributes = []): MeetingConnection
{
    return inCompany($company, function () use ($company, $provider, $attributes) {
        $connection = new MeetingConnection([
            'company_id' => $company->id,
            'provider' => $provider,
            'tenant_id' => $provider === 'teams' ? 'contoso.onmicrosoft.com' : null,
            'client_id' => '123-abc.apps.googleusercontent.com',
            'client_secret' => 'google-secret-value',
            'enabled' => true,
            'organizer_email' => 'organizer@example.test',
        ]);
        $connection->forceFill([
            'status' => ConnectionStatus::Active,
            'organizer_status' => OrganizerStatus::Connected,
            'organizer_refresh_token' => 'refresh-token-value',
            'organizer_account_id' => '1234567890',
            ...$attributes,
        ])->save();

        return $connection;
    });
}

function meetMeeting(User $as, $company, array $data = []): Meeting
{
    test()->actingAs($as)->post(route('meetings.store', $company), [
        'title' => 'Design review',
        'starts_at' => '2026-12-20 10:00',
        'duration_minutes' => 60,
        'provider' => 'google_meet',
        'project_id' => test()->project->id,
        'attendee_ids' => [test()->member->id],
        ...$data,
    ])->assertSessionHasNoErrors();

    return Meeting::withoutGlobalScopes()->latest('id')->firstOrFail();
}

it('sets up Google Meet with a client ID and secret only, and never sends the secret back', function () {
    $this->actingAs($this->admin)->put(route('integrations.update', [$this->company, 'google_meet']), [
        'tenant_id' => 'ignored',
        'client_id' => '123-abc.apps.googleusercontent.com',
        'client_secret' => 'google-secret-value',
        'secret_expires_on' => '2027-06-01',
        'enabled' => true,
        'organizer_email' => 'Meetings@Acme.test',
    ])->assertSessionHasNoErrors();

    $connection = inCompany($this->company, fn () => MeetingConnection::query()->where('provider', 'google_meet')->firstOrFail());
    expect($connection->state())->toBe('active')
        ->and($connection->tenant_id)->toBeNull()
        ->and($connection->secret_expires_on)->toBeNull()
        ->and($connection->organizer_email)->toBe('meetings@acme.test')
        ->and($connection->getRawOriginal('client_secret'))->not->toContain('google-secret-value');

    $page = $this->actingAs($this->admin)->get(route('integrations.index', $this->company))->assertOk();
    $services = $page->viewData('page')['props']['services'];
    expect(array_keys($services))->toBe(['teams', 'google_meet'])
        ->and($services['google_meet']['state'])->toBe('active')
        ->and($services['google_meet']['permissions'])->toContain('meetings.space.created')
        ->and($services['google_meet']['redirect_uri'])->toBe(route('integrations.callback', ['provider' => 'google_meet']))
        ->and(json_encode($services))->not->toContain('google-secret-value');

    // A secret Google refuses shows Google's own reason.
    $this->actingAs($this->admin)->put(route('integrations.update', [$this->company, 'google_meet']), [
        'client_id' => '123-abc.apps.googleusercontent.com',
        'client_secret' => FakeMeetingProvider::SECRET_THAT_FAILS,
        'enabled' => true,
    ]);
    expect($connection->fresh()->state())->toBe('credentials_wrong')
        ->and($connection->fresh()->status_reason)->toBe(ProviderException::CREDENTIALS);
});

it('signs in the Google organizer account and offers Google Meet for new meetings', function () {
    connectService($this->company, 'google_meet', ['organizer_status' => null, 'organizer_refresh_token' => null, 'organizer_account_id' => null]);

    $start = $this->actingAs($this->admin)->post(route('integrations.organizer.connect', [$this->company, 'google_meet']), [], ['X-Inertia' => 'true']);
    $start->assertStatus(409);
    parse_str((string) parse_url((string) $start->headers->get('X-Inertia-Location'), PHP_URL_QUERY), $query);

    $this->actingAs($this->admin)->get(route('integrations.callback', ['provider' => 'google_meet', ...$query]))
        ->assertRedirect(route('integrations.index', $this->company));

    // A Teams sign-in can't finish a Google one.
    $this->actingAs($this->admin)->post(route('integrations.organizer.connect', [$this->company, 'google_meet']), [], ['X-Inertia' => 'true']);
    $state = collect(session()->all()['meetings']['oauth'] ?? [])->keys()->last();
    $this->actingAs($this->admin)->get(route('integrations.callback', ['provider' => 'teams', 'code' => 'fake-code', 'state' => $state]))->assertForbidden();

    $connection = inCompany($this->company, fn () => MeetingConnection::query()->where('provider', 'google_meet')->firstOrFail());
    expect($connection->organizerConnected())->toBeTrue();

    $props = $this->actingAs($this->member)->get(route('meetings.index', $this->company))->viewData('page')['props'];
    expect($props['providers'])->toContain('google_meet')
        ->and($props['providers'])->not->toContain('teams');
});

it('makes the Meet link when the meeting is scheduled, and shares it across a series', function () {
    connectService($this->company, 'google_meet');

    $meeting = meetMeeting($this->owner, $this->company);

    expect($meeting->provider)->toBe(MeetingProvider::GoogleMeet)
        ->and($meeting->join_url)->toStartWith('https://meet.google.com/')
        ->and(MeetingProvider::GoogleMeet->ownsLink($meeting->join_url))->toBeTrue()
        ->and($meeting->created_via)->toBe(OnlineOrigin::Created);
    Notification::assertSentTo($this->member, MeetingInvitation::class, fn (MeetingInvitation $n) => str_contains(json_encode($n->toMail($this->member)->toArray()), 'meet.google.com'));

    meetMeeting($this->owner, $this->company, ['title' => 'Stand-up', 'recurrence' => ['frequency' => 'weekly', 'until' => '2027-01-10']]);
    $series = Meeting::withoutGlobalScopes()->where('title', 'Stand-up')->get();
    expect($series)->toHaveCount(4)
        ->and($series->pluck('join_url')->unique())->toHaveCount(1);
});

it('keeps the meeting when Google refuses, names Google in the reason, and can try again', function () {
    connectService($this->company, 'google_meet');
    $this->meet->failNext = ProviderException::PERMISSION;

    $meeting = meetMeeting($this->owner, $this->company);
    expect($meeting->join_url)->toBeNull()
        ->and($meeting->online_error)->toBe(ProviderException::PERMISSION);

    $online = $this->actingAs($this->owner)->get(route('meetings.show', [$this->company, $meeting]))->viewData('page')['props']['meeting']['online'];
    expect($online['error'])->toBe('permission')
        ->and($online['can_retry'])->toBeTrue();

    $this->actingAs($this->owner)->post(route('meetings.online.retry', [$this->company, $meeting]))->assertSessionHasNoErrors();
    expect($meeting->fresh()->join_url)->toStartWith('https://meet.google.com/');
});

it('links a Meet or Teams meeting by its link, to whichever service the link belongs to', function () {
    connectService($this->company, 'google_meet');
    connectService($this->company, 'teams');
    $meeting = meetMeeting($this->owner, $this->company, ['provider' => 'link', 'join_url' => 'https://zoom.us/j/1']);
    $meetLink = 'https://meet.google.com/abc-mnop-xyz';
    $this->meet->existing = [new OnlineMeeting('spaces/existing', $meetLink, 'Made in Calendar', CarbonImmutable::parse('2026-12-20 08:00', 'UTC'))];
    $this->teams->existing = [new OnlineMeeting('teams-id', 'https://teams.microsoft.com/l/meetup-join/x', 'Made in Teams', CarbonImmutable::parse('2026-12-20 07:00', 'UTC'))];

    $show = $this->actingAs($this->owner)->get(route('meetings.show', [$this->company, $meeting]))->viewData('page')['props']['meeting'];
    expect($show['online']['link_services'])->toBe(['teams', 'google_meet']);

    $candidates = $this->actingAs($this->owner)->get(route('meetings.show', [$this->company, $meeting]), [
        'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'meetings/show', 'X-Inertia-Partial-Data' => 'onlineCandidates',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
    ])->json('props.onlineCandidates');
    expect(array_column($candidates, 'provider'))->toBe(['teams', 'google_meet']);

    $this->actingAs($this->owner)->post(route('meetings.online.link', [$this->company, $meeting]), ['join_url' => 'https://meet.google.com/not-a-code'])
        ->assertSessionHasErrors(['join_url' => __('meetings.errors.not_online_link', ['services' => 'Microsoft Teams / Google Meet'])]);

    $this->actingAs($this->owner)->post(route('meetings.online.link', [$this->company, $meeting]), ['join_url' => $meetLink])->assertSessionHasNoErrors();

    $meeting->refresh();
    expect($meeting->provider)->toBe(MeetingProvider::GoogleMeet)
        ->and($meeting->external_id)->toBe('spaces/existing')
        ->and($meeting->created_via)->toBe(OnlineOrigin::Linked);
});

it('refuses a Teams link when only Google Meet is connected', function () {
    connectService($this->company, 'google_meet');
    $meeting = meetMeeting($this->owner, $this->company, ['provider' => 'link', 'join_url' => 'https://zoom.us/j/1']);

    $this->actingAs($this->owner)->post(route('meetings.online.link', [$this->company, $meeting]), ['join_url' => 'https://teams.microsoft.com/l/meetup-join/x'])
        ->assertSessionHasErrors(['join_url' => __('meetings.errors.not_online_link', ['services' => 'Google Meet'])]);
});

it('reads attendance from Meet and marks it as coming from Google Meet', function () {
    connectService($this->company, 'google_meet');
    $meeting = meetMeeting($this->owner, $this->company);
    $start = CarbonImmutable::parse('2026-12-20 08:00', 'UTC');
    $this->meet->reports[$meeting->external_id] = [new AttendanceReport($start, $start->addHour(), [
        new AttendanceRecord('mona@acme.test', 'Mona', 'Attendee', [
            ['joined_at' => $start->addMinutes(1), 'left_at' => $start->addMinutes(41), 'seconds' => 2400],
        ]),
        new AttendanceRecord(null, 'Guest on the phone', 'Attendee', [
            ['joined_at' => $start, 'left_at' => $start->addMinutes(30), 'seconds' => 1800],
        ]),
    ])];

    $this->travelTo(Carbon::parse('2026-12-20 11:20', 'Africa/Cairo'));
    $this->actingAs($this->owner)->post(route('meetings.attendance.sync', [$this->company, $meeting]))->assertSessionHasNoErrors();

    $attendee = inCompany($this->company, fn () => $meeting->attendees()->where('user_id', $this->member->id)->first());
    expect($attendee->attended)->toBeTrue()
        ->and($attendee->attendance_source)->toBe(AttendanceSource::GoogleMeet);

    $online = $this->actingAs($this->owner)->get(route('meetings.show', [$this->company, $meeting]))->viewData('page')['props']['meeting']['online'];
    expect($online['attendance'])->toHaveCount(2)
        ->and($online['attendance'][0]['matched'])->toBeTrue()
        ->and($online['attendance'][0]['email'])->toBe('mona@acme.test')
        ->and($online['attendance'][0]['seconds'])->toBe(2400)
        ->and($online['attendance'][1]['matched'])->toBeFalse();
});

it('tells the admins in Google\'s words when Google stops accepting the app', function () {
    connectService($this->company, 'google_meet');
    $this->meet->failNext = ProviderException::CREDENTIALS;

    meetMeeting($this->owner, $this->company);

    Notification::assertSentTo($this->owner, OnlineMeetingsNeedAttention::class, function (OnlineMeetingsNeedAttention $n) {
        $mail = $n->toMail($this->owner);

        return str_contains((string) $mail->subject, 'Google Meet') && str_contains(implode(' ', $mail->introLines), 'Google stopped accepting');
    });
});
