<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Meetings\Actions\SyncMeetingAttendance;
use App\Domain\Meetings\Enums\AttendanceSource;
use App\Domain\Meetings\Enums\ConnectionStatus;
use App\Domain\Meetings\Enums\OnlineOrigin;
use App\Domain\Meetings\Enums\OrganizerStatus;
use App\Domain\Meetings\Jobs\SyncAttendance;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendanceRecord;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    // Thursday morning in Cairo; Sunday 20 December is a work day.
    $this->travelTo(Carbon::parse('2026-12-17 09:00', 'Africa/Cairo'));
    Notification::fake();

    $this->fake = new FakeMeetingProvider;
    app()->instance('meetings.providers.teams', $this->fake);

    [$this->owner, $this->company] = memberOf();
    $this->company->forceFill(['timezone' => 'Africa/Cairo'])->save();
    $this->admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);
    $this->member = joinCompany(User::factory()->create(['email' => 'mona@acme.test']), $this->company);
    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->member);
});

/**
 * Teams set up, tested and with its organizer signed in.
 */
function connectTeams($company, array $attributes = []): MeetingConnection
{
    return inCompany($company, function () use ($company, $attributes) {
        $connection = new MeetingConnection([
            'company_id' => $company->id,
            'provider' => 'teams',
            'tenant_id' => 'contoso.onmicrosoft.com',
            'client_id' => '11111111-2222-3333-4444-555555555555',
            'client_secret' => 'super-secret-value',
            'enabled' => true,
            'organizer_email' => 'organizer@example.test',
        ]);
        $connection->forceFill([
            'status' => ConnectionStatus::Active,
            'organizer_status' => OrganizerStatus::Connected,
            'organizer_refresh_token' => 'refresh-token-value',
            'organizer_account_id' => 'organizer-id',
            ...$attributes,
        ])->save();

        return $connection;
    });
}

function teamsMeeting(User $as, $company, array $data = []): Meeting
{
    test()->actingAs($as)->post(route('meetings.store', $company), [
        'title' => 'Sprint review',
        'starts_at' => '2026-12-20 10:00',
        'duration_minutes' => 60,
        'provider' => 'teams',
        'project_id' => test()->project->id,
        'attendee_ids' => [test()->member->id],
        ...$data,
    ])->assertSessionHasNoErrors();

    return Meeting::withoutGlobalScopes()->latest('id')->firstOrFail();
}

function attendanceReport(string $start, array $people): AttendanceReport
{
    $start = CarbonImmutable::parse($start, 'UTC');

    return new AttendanceReport($start, $start->addHour(), array_map(fn (array $p) => new AttendanceRecord(
        email: $p['email'] ?? null,
        name: $p['name'],
        role: $p['role'] ?? 'Attendee',
        intervals: array_map(fn (array $i) => [
            'joined_at' => $start->addMinutes($i[0]),
            'left_at' => $start->addMinutes($i[1]),
            'seconds' => ($i[1] - $i[0]) * 60,
        ], $p['intervals'] ?? [[0, 60]]),
    ), $people));
}

it('lets only Owners and Admins open Integrations, and never sends the secret back', function () {
    connectTeams($this->company);

    $this->actingAs($this->member)->get(route('integrations.index', $this->company))->assertForbidden();

    $page = $this->actingAs($this->admin)->get(route('integrations.index', $this->company))->assertOk();
    $teams = $page->viewData('page')['props']['services']['teams'];

    expect($teams['state'])->toBe('active')
        ->and($teams['has_secret'])->toBeTrue()
        ->and($teams['organizer']['status'])->toBe('connected')
        ->and($teams['redirect_uri'])->toBe(route('integrations.callback', ['provider' => 'teams']))
        ->and($page->getContent())->not->toContain('super-secret-value')
        ->and($page->getContent())->not->toContain('refresh-token-value');
});

it('saves the details encrypted, tests them, and records what changed but not the values', function () {
    $this->actingAs($this->admin)->put(route('integrations.update', [$this->company, 'teams']), [
        'tenant_id' => 'contoso.onmicrosoft.com',
        'client_id' => '11111111-2222-3333-4444-555555555555',
        'client_secret' => 'super-secret-value',
        'secret_expires_on' => '2027-06-30',
        'enabled' => true,
        'organizer_email' => 'Organizer@Example.test',
    ])->assertSessionHasNoErrors();

    $connection = inCompany($this->company, fn () => MeetingConnection::query()->firstOrFail());
    $raw = DB::table('meeting_connections')->value('client_secret');

    expect($connection->state())->toBe('active')
        ->and($connection->client_secret)->toBe('super-secret-value')
        ->and($raw)->not->toContain('super-secret-value')
        ->and($connection->organizer_email)->toBe('organizer@example.test');

    $log = AuditLog::withoutGlobalScopes()->where('action', 'integration.updated')->firstOrFail();
    expect($log->data['fields'])->toContain('client_secret')
        ->and(json_encode($log->data))->not->toContain('super-secret-value');

    // Leaving the secret empty keeps it; a wrong one fails the test.
    $this->actingAs($this->admin)->put(route('integrations.update', [$this->company, 'teams']), [
        'tenant_id' => 'contoso.onmicrosoft.com',
        'client_id' => '11111111-2222-3333-4444-555555555555',
        'client_secret' => '',
        'enabled' => true,
    ]);
    expect($connection->fresh()->client_secret)->toBe('super-secret-value');

    $this->actingAs($this->admin)->put(route('integrations.update', [$this->company, 'teams']), [
        'tenant_id' => 'contoso.onmicrosoft.com',
        'client_id' => '11111111-2222-3333-4444-555555555555',
        'client_secret' => FakeMeetingProvider::SECRET_THAT_FAILS,
        'enabled' => true,
    ]);
    expect($connection->fresh()->state())->toBe('credentials_wrong')
        ->and($connection->fresh()->status_reason)->toBe(ProviderException::CREDENTIALS);

    $this->actingAs($this->member)->put(route('integrations.update', [$this->company, 'teams']), ['enabled' => false])->assertForbidden();
});

it('names the fields in Arabic messages as Microsoft\'s own console does', function () {
    app()->setLocale('ar');
    $this->owner->forceFill(['locale' => 'ar'])->save();

    $this->actingAs($this->owner)
        ->put(route('integrations.update', [$this->company, 'teams']), ['tenant_id' => 'not valid!', 'enabled' => false])
        ->assertSessionHasErrors(['tenant_id' => 'صيغة Directory (tenant) ID غير صالحة.']);
});

it('signs in the organizer account once, only for the admin who started it, and only the named account', function () {
    connectTeams($this->company, ['organizer_status' => null, 'organizer_refresh_token' => null, 'organizer_account_id' => null]);
    $this->fake->organizerEmail = 'someone.else@example.test';

    $start = $this->actingAs($this->admin)->post(route('integrations.organizer.connect', [$this->company, 'teams']), [], ['X-Inertia' => 'true']);
    $start->assertStatus(409);
    $back = $start->headers->get('X-Inertia-Location');
    expect($back)->toStartWith(route('integrations.callback', ['provider' => 'teams']));
    parse_str((string) parse_url($back, PHP_URL_QUERY), $query);

    // Someone else can't finish it.
    $this->actingAs($this->owner)->get(route('integrations.callback', ['provider' => 'teams', ...$query]))->assertForbidden();

    // The wrong account is refused.
    $this->actingAs($this->admin)->post(route('integrations.organizer.connect', [$this->company, 'teams']), [], ['X-Inertia' => 'true']);
    $state = collect(session()->all()['meetings']['oauth'] ?? [])->keys()->last();
    $this->actingAs($this->admin)->get(route('integrations.callback', ['provider' => 'teams', 'code' => 'fake-code', 'state' => $state]))
        ->assertRedirect(route('integrations.index', $this->company));
    expect(inCompany($this->company, fn () => MeetingConnection::query()->first()->organizerConnected()))->toBeFalse();

    // The named account works, and Teams is offered for new meetings.
    $this->fake->organizerEmail = 'organizer@example.test';
    $this->actingAs($this->admin)->post(route('integrations.organizer.connect', [$this->company, 'teams']), [], ['X-Inertia' => 'true']);
    $state = collect(session()->all()['meetings']['oauth'] ?? [])->keys()->last();
    $this->actingAs($this->admin)->get(route('integrations.callback', ['provider' => 'teams', 'code' => 'fake-code', 'state' => $state]))
        ->assertRedirect(route('integrations.index', $this->company));

    $connection = inCompany($this->company, fn () => MeetingConnection::query()->first());
    expect($connection->organizerConnected())->toBeTrue()
        ->and($connection->organizer_name)->toBe('Fake Organizer');

    // The same state can't be used twice.
    $this->actingAs($this->admin)->get(route('integrations.callback', ['provider' => 'teams', 'code' => 'fake-code', 'state' => $state]))->assertForbidden();

    $providers = $this->actingAs($this->member)->get(route('meetings.index', $this->company))->viewData('page')['props']['providers'];
    expect($providers)->toContain('teams');
});

it('makes the Teams meeting when the meeting is scheduled, and sends its link in the invite', function () {
    connectTeams($this->company);

    $meeting = teamsMeeting($this->owner, $this->company);

    expect($meeting->join_url)->toStartWith('https://teams.microsoft.com/l/meetup-join/')
        ->and($meeting->external_id)->not->toBeNull()
        ->and($meeting->created_via)->toBe(OnlineOrigin::Created)
        ->and($this->fake->meetings[$meeting->external_id]['title'])->toBe('Sprint review');

    Notification::assertSentTo($this->member, MeetingInvitation::class, function (MeetingInvitation $n) use ($meeting) {
        $mail = $n->toMail($this->member);

        return $mail->actionUrl === $meeting->join_url || str_contains($mail->rawAttachments[0]['data'], 'URL:'.$meeting->join_url);
    });
});

it('shares one Teams meeting across a repeating series', function () {
    connectTeams($this->company);

    teamsMeeting($this->owner, $this->company, ['recurrence' => ['frequency' => 'weekly', 'until' => '2027-01-10']]);

    $links = Meeting::withoutGlobalScopes()->pluck('join_url')->unique();
    expect(Meeting::withoutGlobalScopes()->count())->toBe(4)
        ->and($links)->toHaveCount(1)
        ->and($this->fake->meetings)->toHaveCount(1);
});

it('keeps the meeting when Teams refuses, says why, and can try again', function () {
    connectTeams($this->company);
    $this->fake->failNext = ProviderException::THROTTLED;

    $meeting = teamsMeeting($this->owner, $this->company);

    expect($meeting->join_url)->toBeNull()
        ->and($meeting->online_error)->toBe(ProviderException::THROTTLED);

    $page = $this->actingAs($this->owner)->get(route('meetings.show', [$this->company, $meeting]))->viewData('page')['props']['meeting'];
    expect($page['online']['error'])->toBe('throttled')
        ->and($page['online']['can_retry'])->toBeTrue();

    $this->actingAs($this->member)->post(route('meetings.online.retry', [$this->company, $meeting]))->assertForbidden();
    $this->actingAs($this->owner)->post(route('meetings.online.retry', [$this->company, $meeting]))->assertSessionHasNoErrors();

    expect($meeting->fresh()->join_url)->not->toBeNull()
        ->and($meeting->fresh()->online_error)->toBeNull();
});

it('moves the Teams meeting with the meeting, and removes it when cancelled or moved off Teams', function () {
    connectTeams($this->company);
    $meeting = teamsMeeting($this->owner, $this->company);
    $id = $meeting->external_id;

    $this->actingAs($this->owner)->patch(route('meetings.update', [$this->company, $meeting]), ['starts_at' => '2026-12-21 11:00'])->assertSessionHasNoErrors();
    expect($this->fake->updated)->toHaveCount(1)
        ->and($this->fake->updated[0]['id'])->toBe($id);

    $this->actingAs($this->owner)->patch(route('meetings.update', [$this->company, $meeting]), ['provider' => 'link', 'join_url' => 'https://meet.example.com/x'])
        ->assertSessionHasNoErrors();
    expect($this->fake->cancelled)->toBe([$id])
        ->and($meeting->fresh()->external_id)->toBeNull();

    $other = teamsMeeting($this->owner, $this->company, ['title' => 'Planning']);
    $this->actingAs($this->owner)->post(route('meetings.cancel', [$this->company, $other]))->assertSessionHasNoErrors();
    expect($this->fake->cancelled)->toContain($other->external_id);
});

it('falls back to links when the organizer sign-in stops working, and tells the admins once', function () {
    $connection = connectTeams($this->company);
    $old = teamsMeeting($this->owner, $this->company);

    $this->fake->failNext = ProviderException::ORGANIZER;
    $failed = teamsMeeting($this->owner, $this->company, ['title' => 'Planning']);

    expect($failed->online_error)->toBe('organizer')
        ->and($connection->fresh()->organizer_status)->toBe(OrganizerStatus::NeedsReconnect)
        ->and($old->fresh()->join_url)->not->toBeNull();

    Notification::assertSentTo([$this->owner, $this->admin], OnlineMeetingsNeedAttention::class, fn ($n) => $n->reason === 'organizer');
    Notification::assertNotSentTo($this->member, OnlineMeetingsNeedAttention::class);

    $props = $this->actingAs($this->member)->get(route('meetings.index', $this->company))->viewData('page')['props'];
    expect($props['providers'])->not->toContain('teams')
        ->and($props['defaultProvider'])->toBe('link');

    // Still linkable: the app's own token can look in the organizer's calendar.
    $show = $this->actingAs($this->owner)->get(route('meetings.show', [$this->company, $failed]))->viewData('page')['props']['meeting'];
    expect($show['online']['can_link'])->toBeTrue();
});

it('links a meeting already made in Teams, from the day\'s list or a pasted link', function () {
    connectTeams($this->company);
    $meeting = teamsMeeting($this->owner, $this->company, ['provider' => 'link', 'join_url' => 'https://meet.example.com/abc']);
    $link = 'https://teams.microsoft.com/l/meetup-join/19%3ameeting_existing';
    $this->fake->existing = [new OnlineMeeting('existing-id', $link, 'Made in Teams', CarbonImmutable::parse('2026-12-20 08:00', 'UTC'), CarbonImmutable::parse('2026-12-20 09:00', 'UTC'))];

    $candidates = $this->actingAs($this->owner)->get(route('meetings.show', [$this->company, $meeting]), [
        'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'meetings/show', 'X-Inertia-Partial-Data' => 'onlineCandidates',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
    ])->json('props.onlineCandidates');
    expect($candidates)->toHaveCount(1)
        ->and($candidates[0]['join_url'])->toBe($link);

    $this->actingAs($this->owner)->post(route('meetings.online.link', [$this->company, $meeting]), ['join_url' => 'https://zoom.us/j/1'])
        ->assertSessionHasErrors('join_url');
    $this->actingAs($this->member)->post(route('meetings.online.link', [$this->company, $meeting]), ['join_url' => $link])->assertForbidden();

    $this->actingAs($this->owner)->post(route('meetings.online.link', [$this->company, $meeting]), ['join_url' => $link])->assertSessionHasNoErrors();

    $meeting->refresh();
    expect($meeting->provider->value)->toBe('teams')
        ->and($meeting->join_url)->toBe($link)
        ->and($meeting->external_id)->toBe('existing-id')
        ->and($meeting->created_via)->toBe(OnlineOrigin::Linked);
    Notification::assertSentTo($this->member, MeetingInvitation::class, fn (MeetingInvitation $n) => $n->updated);
});

it('reads attendance after the meeting, matching members by email, without doubling on a second read', function () {
    connectTeams($this->company);
    $meeting = teamsMeeting($this->owner, $this->company, ['guest_emails' => ['client@outside.test']]);
    // 10:00-11:00 Cairo is 08:00-09:00 UTC.
    $this->fake->reports[$meeting->external_id] = [attendanceReport('2026-12-20 08:00', [
        ['email' => 'MONA@acme.test', 'name' => 'Mona', 'intervals' => [[2, 20], [25, 50]]],
        ['email' => 'visitor@else.test', 'name' => 'Visitor', 'intervals' => [[0, 10]]],
    ])];

    // Not before 15 minutes after the end.
    $this->travelTo(Carbon::parse('2026-12-20 11:10', 'Africa/Cairo'));
    Queue::fake();
    $this->artisan('meetings:sync-attendance')->assertSuccessful();
    Queue::assertNothingPushed();

    $this->travelTo(Carbon::parse('2026-12-20 11:16', 'Africa/Cairo'));
    $this->artisan('meetings:sync-attendance')->assertSuccessful();
    Queue::assertPushed(SyncAttendance::class, fn (SyncAttendance $job) => $job->meetingId === $meeting->id && $job->companyId === $this->company->id);

    $sync = app(SyncMeetingAttendance::class);
    inCompany($this->company, fn () => $sync->handle($meeting->fresh()));
    // A second read, as Sync now does, replaces the first.
    inCompany($this->company, fn () => $sync->handle($meeting->fresh(), now: true));

    $records = MeetingAttendanceRecord::withoutGlobalScopes()->where('meeting_id', $meeting->id)->get();
    expect($records)->toHaveCount(3)
        ->and($records->where('user_id', $this->member->id))->toHaveCount(2)
        ->and($records->firstWhere('email', 'visitor@else.test')->user_id)->toBeNull();

    $attendees = $meeting->attendees()->withoutGlobalScopes()->get();
    expect($attendees->firstWhere('user_id', $this->member->id)->attended)->toBeTrue()
        ->and($attendees->firstWhere('user_id', $this->member->id)->attendance_source)->toBe(AttendanceSource::Teams)
        ->and($attendees->firstWhere('email', 'client@outside.test')->attended)->toBeFalse();

    // Read again 1, 6 and 24 hours after the end (Sync now doesn't count),
    // then no more.
    $fresh = $meeting->fresh();
    expect($fresh->attendance_checks)->toBe(1)
        ->and($fresh->attendance_check_at->equalTo($fresh->ends_at->addHour()))->toBeTrue();
    $this->travelTo(Carbon::parse('2026-12-22 12:00', 'Africa/Cairo'));
    foreach (range(1, 3) as $read) {
        inCompany($this->company, fn () => $sync->handle($fresh->fresh()));
    }
    expect($fresh->fresh()->attendance_checks)->toBe(4)
        ->and($fresh->fresh()->attendance_check_at)->toBeNull();
    Queue::fake();
    $this->artisan('meetings:sync-attendance');
    Queue::assertNothingPushed();
});

it('keeps hand-marked attendance, offers the time actually spent, and limits Sync now', function () {
    connectTeams($this->company);
    $meeting = teamsMeeting($this->owner, $this->company);
    $this->fake->reports[$meeting->external_id] = [attendanceReport('2026-12-20 08:00', [
        ['email' => 'mona@acme.test', 'name' => 'Mona', 'intervals' => [[0, 40]]],
    ])];
    $this->travelTo(Carbon::parse('2026-12-20 10:30', 'Africa/Cairo'));

    $owner = $meeting->attendees()->withoutGlobalScopes()->where('user_id', $this->owner->id)->first();
    $this->actingAs($this->owner)->put(route('meetings.attendance.update', [$this->company, $meeting]), [
        'attendees' => [['id' => $owner->id, 'attended' => true]],
    ])->assertSessionHasNoErrors();

    RateLimiter::clear('meetings:sync-now:'.$meeting->id);
    $this->actingAs($this->owner)->post(route('meetings.attendance.sync', [$this->company, $meeting]))->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('meetings.attendance.sync', [$this->company, $meeting]))->assertSessionHasErrors('attendance');

    expect($owner->fresh()->attended)->toBeTrue()
        ->and($owner->fresh()->attendance_source)->toBe(AttendanceSource::Manual);

    $this->travelTo(Carbon::parse('2026-12-20 11:30', 'Africa/Cairo'));
    $me = $this->actingAs($this->member)->get(route('meetings.show', [$this->company, $meeting]))->viewData('page')['props']['meeting'];
    expect($me['me']['time_suggestion'])->toBe(40)
        ->and($me['online']['attendance'][0]['seconds'])->toBe(2400)
        ->and($me['online']['attendance'][0]['matched'])->toBeTrue();
});

it('splits a series\' shared report by the time each meeting ran', function () {
    connectTeams($this->company);
    teamsMeeting($this->owner, $this->company, ['recurrence' => ['frequency' => 'weekly', 'until' => '2026-12-31']]);
    [$first, $second] = Meeting::withoutGlobalScopes()->orderBy('starts_at')->get()->all();
    $this->fake->reports[$first->external_id] = [
        attendanceReport('2026-12-20 08:01', [['email' => 'mona@acme.test', 'name' => 'Mona']]),
        attendanceReport('2026-12-27 08:03', [['email' => 'visitor@else.test', 'name' => 'Visitor']]),
    ];
    $this->travelTo(Carbon::parse('2026-12-28 09:00', 'Africa/Cairo'));

    inCompany($this->company, fn () => app(SyncMeetingAttendance::class)->handle($first));
    inCompany($this->company, fn () => app(SyncMeetingAttendance::class)->handle($second));

    expect(MeetingAttendanceRecord::withoutGlobalScopes()->where('meeting_id', $first->id)->pluck('name')->all())->toBe(['Mona'])
        ->and(MeetingAttendanceRecord::withoutGlobalScopes()->where('meeting_id', $second->id)->pluck('name')->all())->toBe(['Visitor']);
});

it('reminds admins once, 30 days before the secret runs out', function () {
    connectTeams($this->company, ['secret_expires_on' => '2027-01-20']);

    // 34 days left: not yet.
    $this->artisan('meetings:check-connections')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(Carbon::parse('2026-12-21 09:00', 'Africa/Cairo'));
    $this->artisan('meetings:check-connections')->assertSuccessful();
    Notification::assertSentTo($this->admin, OnlineMeetingsNeedAttention::class, fn ($n) => $n->reason === 'secret_expiring');

    Notification::fake();
    $this->artisan('meetings:check-connections')->assertSuccessful();
    Notification::assertNothingSent();
});

it('turns Teams off for everyone with MEETINGS_ENABLED=false', function () {
    connectTeams($this->company);
    config(['taskora.meetings.online' => false]);

    $props = $this->actingAs($this->owner)->get(route('meetings.index', $this->company))->viewData('page')['props'];
    expect($props['providers'])->not->toContain('teams');

    $this->actingAs($this->owner)->post(route('meetings.store', $this->company), [
        'title' => 'Sprint review', 'starts_at' => '2026-12-20 10:00', 'duration_minutes' => 30, 'provider' => 'teams',
    ])->assertSessionHasErrors('provider');
});

it('never uses one company\'s Teams for another company\'s meeting', function () {
    connectTeams($this->company);
    $meeting = teamsMeeting($this->owner, $this->company);
    [$stranger, $other] = memberOf();
    $this->fake->reports[$meeting->external_id] = [attendanceReport('2026-12-20 08:00', [['email' => 'mona@acme.test', 'name' => 'Mona']])];
    $this->travelTo(Carbon::parse('2026-12-20 12:00', 'Africa/Cairo'));

    // A job claiming the other company finds no such meeting there.
    SyncAttendance::dispatchSync($other->id, $meeting->id);
    expect(MeetingAttendanceRecord::withoutGlobalScopes()->count())->toBe(0);

    SyncAttendance::dispatchSync($this->company->id, $meeting->id);
    expect(MeetingAttendanceRecord::withoutGlobalScopes()->count())->toBe(1);

    $this->actingAs($stranger)->get(route('integrations.index', $this->company))->assertNotFound();
    $this->actingAs($stranger)->post(route('meetings.online.link', [$other, $meeting]), ['join_url' => 'https://teams.microsoft.com/l/x'])->assertNotFound();
});
