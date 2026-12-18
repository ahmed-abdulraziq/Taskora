<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Department;
use App\Domain\Files\Models\Folder;
use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Domain\Meetings\Enums\MeetingStatus;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Models\MeetingAttendee;
use App\Domain\Meetings\Notifications\MeetingCancelled;
use App\Domain\Meetings\Notifications\MeetingInvitation;
use App\Domain\Meetings\Notifications\MeetingMinutes;
use App\Domain\Meetings\Notifications\MeetingReminder;
use App\Domain\Meetings\Support\IcsCalendar;
use App\Domain\TimeTracking\Enums\TimeEntrySource;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    // Thursday morning in Cairo; Sunday 20 December is a work day.
    $this->travelTo(Carbon::parse('2026-12-17 09:00', 'Africa/Cairo'));
    Notification::fake();
    Storage::fake('local');

    [$this->owner, $this->company] = memberOf();
    $this->admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);
    $this->manager = joinCompany(User::factory()->create(), $this->company, CompanyRole::Manager);
    $this->member = joinCompany(User::factory()->create(), $this->company);
    $this->colleague = joinCompany(User::factory()->create(), $this->company);
    $this->guest = joinCompany(User::factory()->create(), $this->company, CompanyRole::Guest);

    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->member);
});

function meetingData(array $data = []): array
{
    return [
        'title' => 'Sprint review',
        'starts_at' => '2026-12-20 10:00',
        'duration_minutes' => 45,
        'provider' => 'link',
        'join_url' => 'https://meet.example.com/abc',
        ...$data,
    ];
}

function scheduleAs(User $user, $company, array $data = []): Meeting
{
    test()->actingAs($user)->post(route('meetings.store', $company), meetingData($data))->assertSessionHasNoErrors();

    return Meeting::query()->latest('id')->firstOrFail();
}

it('schedules a meeting on a link, invites members and outside guests with a calendar file', function () {
    $meeting = scheduleAs($this->owner, $this->company, [
        'attendee_ids' => [$this->member->id],
        'guest_emails' => ['Client@Example.com'],
        'agenda' => ['Demo', 'Next steps'],
    ]);

    expect($meeting->starts_at->toIso8601String())->toBe(Carbon::parse('2026-12-20 10:00', 'Africa/Cairo')->toIso8601String())
        ->and($meeting->durationMinutes())->toBe(45)
        ->and($meeting->agendaItems()->pluck('title')->all())->toBe(['Demo', 'Next steps']);

    $attendees = $meeting->attendees()->get();
    expect($attendees)->toHaveCount(3)
        ->and($attendees->firstWhere('user_id', $this->owner->id)->response)->toBe(AttendeeResponse::Accepted)
        ->and($attendees->firstWhere('user_id', $this->member->id)->response)->toBe(AttendeeResponse::Pending)
        ->and($attendees->firstWhere('email', 'client@example.com'))->not->toBeNull();

    Notification::assertSentTo($this->member, MeetingInvitation::class, function (MeetingInvitation $n) use ($meeting) {
        $mail = $n->toMail($this->member);
        $ics = $mail->rawAttachments[0]['data'];

        return $n->meeting->is($meeting)
            && str_contains($ics, 'METHOD:REQUEST')
            && str_contains($ics, 'UID:'.$meeting->uid.'@taskora')
            && str_contains($ics, 'DTSTART:20261220T080000Z');
    });
    Notification::assertSentOnDemand(MeetingInvitation::class, fn ($n, $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'client@example.com');
    Notification::assertNotSentTo($this->owner, MeetingInvitation::class);
});

it('works without Teams: a room needs a place, a link needs a link, and Teams is not offered', function () {
    $this->actingAs($this->owner)->post(route('meetings.store', $this->company), meetingData(['provider' => 'teams']))
        ->assertSessionHasErrors('provider');
    $this->actingAs($this->owner)->post(route('meetings.store', $this->company), meetingData(['provider' => 'in_person', 'location' => null]))
        ->assertSessionHasErrors('location');
    $this->actingAs($this->owner)->post(route('meetings.store', $this->company), meetingData(['join_url' => null]))
        ->assertSessionHasErrors('join_url');

    $meeting = scheduleAs($this->owner, $this->company, ['provider' => 'in_person', 'location' => 'Room 3', 'join_url' => 'https://ignored.example.com']);
    expect($meeting->location)->toBe('Room 3')->and($meeting->join_url)->toBeNull();

    $this->actingAs($this->owner)->get(route('meetings.index', $this->company))
        ->assertInertia(fn ($page) => $page->component('meetings/index')->where('providers', ['in_person', 'link']));
});

it('lets each role organize only the meetings it may', function () {
    // A member: only for their projects, with the project's people.
    $this->actingAs($this->member)->post(route('meetings.store', $this->company), meetingData(['attendee_ids' => [$this->colleague->id]]))
        ->assertSessionHasErrors('project_id');
    $this->actingAs($this->member)->post(route('meetings.store', $this->company), meetingData(['project_id' => $this->project->id, 'attendee_ids' => [$this->colleague->id]]))
        ->assertSessionHasErrors('attendee_ids');
    scheduleAs($this->member, $this->company, ['project_id' => $this->project->id, 'attendee_ids' => [$this->owner->id], 'guest_emails' => ['client@example.com']]);

    // A manager: their department and direct reports, no project needed.
    $department = Department::factory()->create(['company_id' => $this->company->id, 'head_user_id' => $this->manager->id]);
    $this->company->memberships()->where('user_id', $this->colleague->id)->update(['department_id' => $department->id]);
    scheduleAs($this->manager, $this->company, ['attendee_ids' => [$this->colleague->id]]);
    $this->actingAs($this->manager)->post(route('meetings.store', $this->company), meetingData(['attendee_ids' => [$this->member->id]]))
        ->assertSessionHasErrors('attendee_ids');

    // Guests only attend; admins invite anyone.
    $this->actingAs($this->guest)->post(route('meetings.store', $this->company), meetingData())
        ->assertSessionHasErrors('title');
    scheduleAs($this->admin, $this->company, ['attendee_ids' => [$this->member->id, $this->colleague->id, $this->guest->id]]);

    // Someone from another company can't be invited by id.
    [$stranger] = memberOf();
    $this->actingAs($this->owner)->post(route('meetings.store', $this->company), meetingData(['attendee_ids' => [$stranger->id]]))
        ->assertSessionHasErrors('attendee_ids');
});

it('shows a meeting to its organizer, attendees and admins only', function () {
    addToProject($this->project, $this->guest, ProjectRole::Viewer);
    $meeting = scheduleAs($this->member, $this->company, ['project_id' => $this->project->id, 'attendee_ids' => [$this->guest->id]]);

    $this->actingAs($this->guest)->get(route('meetings.show', [$this->company, $meeting]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('meetings/show')->where('meeting.can.edit', false)->where('meeting.can.attend', true));
    $this->actingAs($this->admin)->get(route('meetings.show', [$this->company, $meeting]))->assertOk();
    $this->actingAs($this->colleague)->get(route('meetings.show', [$this->company, $meeting]))->assertForbidden();
    $this->actingAs($this->guest)->patch(route('meetings.update', [$this->company, $meeting]), ['title' => 'Mine now'])->assertForbidden();

    [$stranger, $other] = memberOf();
    $this->actingAs($stranger)->get(route('meetings.show', [$other, $meeting]))->assertNotFound();
});

it('takes answers in the app and from signed links in the email', function () {
    $meeting = scheduleAs($this->owner, $this->company, ['attendee_ids' => [$this->member->id], 'guest_emails' => ['client@example.com']]);
    $guestRow = $meeting->attendees()->where('email', 'client@example.com')->firstOrFail();

    $this->actingAs($this->member)->post(route('meetings.respond', [$this->company, $meeting]), ['response' => 'tentative'])->assertRedirect();
    expect($meeting->attendees()->where('user_id', $this->member->id)->value('response'))->toBe('tentative');

    $url = URL::signedRoute('meetings.rsvp.show', ['attendee' => $guestRow->id, 'response' => 'declined', 'series' => 0]);
    auth()->logout();

    // Opening the link only shows the question; the button answers.
    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('meetings/rsvp')->where('current', 'pending'));
    expect($guestRow->refresh()->response)->toBe(AttendeeResponse::Pending);

    $this->post($url)->assertRedirect();
    expect($guestRow->refresh()->response)->toBe(AttendeeResponse::Declined);

    // A changed link is refused.
    $this->post(str_replace('declined', 'accepted', $url))->assertForbidden();
});

it('repeats on work days, weekly or every two weeks, leaving out days', function () {
    $daily = scheduleAs($this->owner, $this->company, [
        'attendee_ids' => [$this->member->id],
        'recurrence' => ['frequency' => 'daily', 'until' => '2026-12-26', 'except_dates' => ['2026-12-22']],
    ]);

    $days = Meeting::query()->where('series_id', $daily->series_id)->orderBy('starts_at')->get()
        ->map(fn (Meeting $m) => $m->starts_at->setTimezone('Africa/Cairo')->toDateString())->all();
    // Sunday to Thursday, without Tuesday; Friday and Saturday are off.
    expect($days)->toBe(['2026-12-20', '2026-12-21', '2026-12-23', '2026-12-24']);

    // One invite for the whole series, with every meeting in the file.
    Notification::assertSentToTimes($this->member, MeetingInvitation::class, 1);
    Notification::assertSentTo($this->member, MeetingInvitation::class, fn (MeetingInvitation $n) => substr_count(app(IcsCalendar::class)->invite($n->series), 'BEGIN:VEVENT') === 4);

    $biweekly = scheduleAs($this->owner, $this->company, ['recurrence' => ['frequency' => 'biweekly', 'until' => '2027-01-31']]);
    expect(Meeting::query()->where('series_id', $biweekly->series_id)->count())->toBe(4);

    $this->actingAs($this->owner)->post(route('meetings.store', $this->company), meetingData(['recurrence' => ['frequency' => 'daily', 'until' => '2028-01-01']]))
        ->assertSessionHasErrors('recurrence.until');
});

it('changes one meeting or the rest of the series, and tells the people affected', function () {
    $first = scheduleAs($this->owner, $this->company, [
        'attendee_ids' => [$this->member->id, $this->colleague->id],
        'recurrence' => ['frequency' => 'weekly', 'until' => '2027-01-10'],
    ]);
    $series = Meeting::query()->where('series_id', $first->series_id)->orderBy('starts_at')->get();
    expect($series)->toHaveCount(4);
    Notification::fake();

    // Move only the second one to Monday.
    $this->actingAs($this->owner)->patch(route('meetings.update', [$this->company, $series[1]]), ['starts_at' => '2026-12-28 12:00'])->assertSessionHasNoErrors();
    expect($series[1]->refresh()->sequence)->toBe(1)
        ->and($series[2]->refresh()->sequence)->toBe(0);
    Notification::assertSentTo($this->member, MeetingInvitation::class, fn ($n) => $n->updated && $n->meeting->is($series[1]));

    // From the third on: 14:00, and without the colleague.
    $this->actingAs($this->owner)->patch(route('meetings.update', [$this->company, $series[2]]), [
        'starts_at' => '2027-01-03 14:00',
        'attendee_ids' => [$this->member->id],
        'scope' => 'following',
    ])->assertSessionHasNoErrors();

    $times = Meeting::query()->where('series_id', $first->series_id)->orderBy('starts_at')->get()
        ->map(fn (Meeting $m) => $m->starts_at->setTimezone('Africa/Cairo')->format('Y-m-d H:i'))->all();
    expect($times)->toBe(['2026-12-20 10:00', '2026-12-28 12:00', '2027-01-03 14:00', '2027-01-10 14:00']);
    expect($series[3]->attendees()->where('user_id', $this->colleague->id)->exists())->toBeFalse()
        ->and($series[0]->attendees()->where('user_id', $this->colleague->id)->exists())->toBeTrue();
    Notification::assertSentTo($this->colleague, MeetingCancelled::class);

    // Cancel the rest of the series.
    $this->actingAs($this->owner)->post(route('meetings.cancel', [$this->company, $series[2]]), ['following' => true])->assertRedirect();
    expect(Meeting::query()->where('series_id', $first->series_id)->where('status', MeetingStatus::Cancelled)->count())->toBe(2);
});

it('keeps the agenda, then sends the minutes with decisions and action items once', function () {
    $meeting = scheduleAs($this->owner, $this->company, ['project_id' => $this->project->id, 'attendee_ids' => [$this->member->id]]);

    $this->actingAs($this->owner)->put(route('meetings.agenda.update', [$this->company, $meeting]), ['items' => [
        ['title' => 'Numbers', 'duration_minutes' => 10],
        ['title' => 'Risks'],
    ]])->assertSessionHasNoErrors();
    expect($meeting->agendaItems()->pluck('title')->all())->toBe(['Numbers', 'Risks']);

    $this->actingAs($this->owner)->post(route('meetings.minutes.close', [$this->company, $meeting]))->assertSessionHasErrors('minutes');

    $this->actingAs($this->owner)->put(route('meetings.minutes.update', [$this->company, $meeting]), ['minutes' => 'We shipped.', 'decisions' => 'Ship on Sunday.'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('meetings.action-items.store', [$this->company, $meeting]), ['title' => 'Write the release notes', 'assignee_id' => $this->member->id, 'due_on' => '2026-12-24'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('meetings.minutes.close', [$this->company, $meeting]))->assertSessionHasNoErrors();

    Notification::assertSentTo($this->member, MeetingMinutes::class);
    $this->actingAs($this->owner)->put(route('meetings.minutes.update', [$this->company, $meeting]), ['minutes' => 'Changed'])
        ->assertSessionHasErrors('minutes');
});

it('turns an action item into a task in the project, assigned and due', function () {
    $meeting = scheduleAs($this->owner, $this->company, ['project_id' => $this->project->id, 'attendee_ids' => [$this->member->id]]);
    $this->actingAs($this->owner)->post(route('meetings.action-items.store', [$this->company, $meeting]), ['title' => 'Fix the login bug', 'assignee_id' => $this->colleague->id])
        ->assertSessionHasErrors('assignee_id');
    $this->actingAs($this->owner)->post(route('meetings.action-items.store', [$this->company, $meeting]), ['title' => 'Fix the login bug', 'assignee_id' => $this->member->id, 'due_on' => '2026-12-24']);
    $item = $meeting->actionItems()->firstOrFail();

    $this->actingAs($this->owner)->post(route('meetings.action-items.convert', [$this->company, $meeting, $item]))->assertSessionHasNoErrors();
    $task = $item->refresh()->task;

    expect($task->project_id)->toBe($this->project->id)
        ->and($task->title)->toBe('Fix the login bug')
        ->and($task->due_on->toDateString())->toBe('2026-12-24')
        ->and($task->assignees()->pluck('users.id')->all())->toBe([$this->member->id]);

    $this->actingAs($this->member)->get(route('my-tasks.index', $this->company))->assertOk()->assertSee($task->title);

    $this->actingAs($this->owner)->post(route('meetings.action-items.convert', [$this->company, $meeting, $item]))->assertSessionHasErrors('action_item');
});

it('keeps meeting files in a locked folder that only attendees can open', function () {
    $meeting = scheduleAs($this->owner, $this->company, ['project_id' => $this->project->id, 'attendee_ids' => [$this->member->id]]);
    addToProject($this->project, $this->colleague);

    $this->actingAs($this->member)->post(route('meetings.files.store', [$this->company, $meeting]), [
        'files' => [UploadedFile::fake()->createWithContent('slides.pdf', 'pdf')],
    ])->assertSessionHasNoErrors();

    $folder = Folder::query()->findOrFail($meeting->refresh()->folder_id);
    expect($folder->restricted)->toBeTrue()
        ->and(levelOf($this->member, $folder))->toBe('edit')
        ->and(levelOf($this->owner, $folder))->toBe('manage')
        ->and(levelOf($this->colleague, $folder))->toBeNull();

    // Inviting someone later opens it to them; removing them closes it.
    $this->actingAs($this->owner)->patch(route('meetings.update', [$this->company, $meeting]), ['attendee_ids' => [$this->member->id, $this->colleague->id]]);
    expect(levelOf($this->colleague, $folder))->toBe('edit');
    $this->actingAs($this->owner)->patch(route('meetings.update', [$this->company, $meeting]), ['attendee_ids' => [$this->colleague->id]]);
    expect(levelOf($this->member, $folder))->toBeNull();

    $this->actingAs($this->colleague)->get(route('meetings.show', [$this->company, $meeting]))
        ->assertInertia(fn ($page) => $page->where('meeting.files.0.name', 'slides.pdf'));
});

it('takes attendance by hand or by the person, and offers the time once', function () {
    $meeting = scheduleAs($this->owner, $this->company, ['project_id' => $this->project->id, 'attendee_ids' => [$this->member->id]]);
    $task = makeTask($this->project, $this->owner);
    $row = $meeting->attendees()->where('user_id', $this->member->id)->firstOrFail();

    $this->actingAs($this->member)->post(route('meetings.attendance.confirm', [$this->company, $meeting]))->assertSessionHasErrors('attended');

    $this->travelTo(Carbon::parse('2026-12-20 11:00', 'Africa/Cairo'));
    $this->actingAs($this->owner)->put(route('meetings.attendance.update', [$this->company, $meeting]), ['attendees' => [['id' => $row->id, 'attended' => true]]])
        ->assertSessionHasNoErrors();
    expect($row->refresh()->attended)->toBeTrue()->and($row->attendance_source->value)->toBe('manual');

    $this->actingAs($this->member)->get(route('meetings.show', [$this->company, $meeting]))
        ->assertInertia(fn ($page) => $page->where('meeting.me.time_suggestion', 45)->where('meeting.tasks.0.id', $task->id));

    $this->actingAs($this->member)->post(route('meetings.time.store', [$this->company, $meeting]), ['task_id' => $task->id])->assertSessionHasNoErrors();
    $entry = TimeEntry::query()->where('meeting_id', $meeting->id)->firstOrFail();
    expect($entry->user_id)->toBe($this->member->id)
        ->and($entry->duration_seconds)->toBe(45 * 60)
        ->and($entry->source)->toBe(TimeEntrySource::Meeting)
        ->and($entry->spent_on->toDateString())->toBe('2026-12-20');

    // Not twice.
    $this->actingAs($this->member)->post(route('meetings.time.store', [$this->company, $meeting]), ['task_id' => $task->id])->assertSessionHasErrors('task_id');
    $this->actingAs($this->member)->get(route('meetings.show', [$this->company, $meeting]))
        ->assertInertia(fn ($page) => $page->where('meeting.me.time_suggestion', null));

    // The owner confirms themselves, then says no to the time.
    $this->actingAs($this->owner)->post(route('meetings.attendance.confirm', [$this->company, $meeting]))->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->delete(route('meetings.time.destroy', [$this->company, $meeting]))->assertRedirect();
    $this->actingAs($this->owner)->get(route('meetings.show', [$this->company, $meeting]))
        ->assertInertia(fn ($page) => $page->where('meeting.me.time_suggestion', null));
});

it('reminds attendees 15 minutes before, once', function () {
    $meeting = scheduleAs($this->owner, $this->company, ['attendee_ids' => [$this->member->id]]);
    $meeting->attendees()->where('user_id', $this->member->id)->update(['response' => 'declined']);
    scheduleAs($this->owner, $this->company, ['attendee_ids' => [$this->colleague->id], 'starts_at' => '2026-12-20 12:00']);

    $this->travelTo(Carbon::parse('2026-12-20 09:50', 'Africa/Cairo'));
    $this->artisan('meetings:remind')->assertSuccessful();
    $this->artisan('meetings:remind')->assertSuccessful();

    Notification::assertSentToTimes($this->owner, MeetingReminder::class, 1);
    Notification::assertNotSentTo($this->member, MeetingReminder::class);
    Notification::assertNotSentTo($this->colleague, MeetingReminder::class);
    expect($meeting->refresh()->reminded_at)->not->toBeNull();
});

it('lets admins pick the default place for new meetings', function () {
    $this->actingAs($this->member)->post(route('meetings.settings', $this->company), ['provider' => 'in_person'])->assertForbidden();
    $this->actingAs($this->admin)->post(route('meetings.settings', $this->company), ['provider' => 'teams'])->assertSessionHasErrors('provider');
    $this->actingAs($this->admin)->post(route('meetings.settings', $this->company), ['provider' => 'in_person'])->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->get(route('meetings.index', $this->company))
        ->assertInertia(fn ($page) => $page->where('defaultProvider', 'in_person'));
});

it('works through the API', function () {
    $headers = companyHeaders($this->company);

    $created = $this->actingAs($this->owner, 'sanctum')->withHeaders($headers)
        ->postJson(route('api.v1.meetings.store'), meetingData(['project_id' => $this->project->id, 'attendee_ids' => [$this->member->id]]))
        ->assertCreated()
        ->assertJsonPath('data.title', 'Sprint review')
        ->assertJsonPath('data.attendee_count', 2);
    $id = $created->json('data.id');

    $this->actingAs($this->member, 'sanctum')->withHeaders($headers)->getJson(route('api.v1.meetings.index'))
        ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.my_response', 'pending');

    $this->actingAs($this->member, 'sanctum')->withHeaders($headers)
        ->postJson(route('api.v1.meetings.respond', $id), ['response' => 'accepted'])
        ->assertOk()->assertJsonPath('data.me.response', 'accepted');

    $this->actingAs($this->owner, 'sanctum')->withHeaders($headers)
        ->postJson(route('api.v1.meetings.action-items.store', $id), ['title' => 'Follow up', 'assignee_id' => $this->member->id])
        ->assertCreated()->assertJsonPath('data.action_items.0.title', 'Follow up');

    $this->actingAs($this->colleague, 'sanctum')->withHeaders($headers)->getJson(route('api.v1.meetings.show', $id))->assertForbidden();
});
