<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Notifications\LongRunningTimer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-17 09:00', 'Africa/Cairo'));
    [$this->owner, $this->company] = memberOf();
    $this->project = makeProject($this->company, $this->owner);
    $this->task = makeTask($this->project, $this->owner, ['title' => 'Landing page']);
    $this->other = makeTask($this->project, $this->owner, ['title' => 'API']);
});

it('runs the timer on the server and measures it with the server clock', function () {
    $this->actingAs($this->owner)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id])
        ->assertSessionHasNoErrors();

    $entry = TimeEntry::withoutGlobalScopes()->sole();
    expect($entry->isRunning())->toBeTrue()
        ->and($entry->spent_on->toDateString())->toBe('2026-12-17')
        ->and($entry->running_user_id)->toBe($this->owner->id);

    // The browser closes; 25 minutes later the phone asks and stops it.
    $this->travel(25)->minutes();
    $this->actingAs($this->owner, 'sanctum')->withHeaders(companyHeaders($this->company))
        ->getJson(route('api.v1.timer.show'))
        ->assertOk()
        ->assertJsonPath('data.task.ref', 'VTX-1')
        ->assertJsonPath('data.seconds', 1500);

    $this->actingAs($this->owner, 'sanctum')->withHeaders(companyHeaders($this->company))
        ->deleteJson(route('api.v1.timer.stop'))
        ->assertOk()
        ->assertJsonPath('data.seconds', 1500)
        ->assertJsonPath('data.running', false);

    expect($entry->fresh()->duration_seconds)->toBe(1500)
        ->and($entry->fresh()->running_user_id)->toBeNull();
});

it('keeps one timer per person: starting another stops the first', function () {
    $this->actingAs($this->owner)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id]);
    $this->travel(10)->minutes();
    $this->actingAs($this->owner)->post(route('time.timer.start', $this->company), ['task' => 'VTX-2'])->assertSessionHasNoErrors();

    $entries = TimeEntry::withoutGlobalScopes()->orderBy('id')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries[0]->isRunning())->toBeFalse()
        ->and($entries[0]->duration_seconds)->toBe(600)
        ->and($entries[1]->isRunning())->toBeTrue()
        ->and($entries[1]->task_id)->toBe($this->other->id);
});

it('stops a timer running in another company when a new one starts', function () {
    [, $second] = memberOf();
    joinCompany($this->owner, $second, CompanyRole::Owner);
    $elsewhere = makeTask(makeProject($second, $this->owner, ['key' => 'ELS']), $this->owner);

    $this->actingAs($this->owner)->post(route('time.timer.start', $second), ['task_id' => $elsewhere->id])->assertSessionHasNoErrors();
    $this->travel(5)->minutes();
    $this->actingAs($this->owner)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id])->assertSessionHasNoErrors();

    expect(TimeEntry::withoutGlobalScopes()->whereNotNull('running_user_id')->count())->toBe(1)
        ->and(TimeEntry::withoutGlobalScopes()->where('company_id', $second->id)->sole()->duration_seconds)->toBe(300);
});

it('lets only people who work on the project track time', function () {
    $viewer = addToProject($this->project, joinCompany(User::factory()->create(), $this->company), ProjectRole::Viewer);
    $guest = addToProject($this->project, joinCompany(User::factory()->create(), $this->company, CompanyRole::Guest));
    $outsider = joinCompany(User::factory()->create(), $this->company);
    $member = addToProject($this->project, joinCompany(User::factory()->create(), $this->company));

    foreach ([$viewer, $guest, $outsider] as $user) {
        $this->actingAs($user)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id])
            ->assertSessionHasErrors('task_id');
    }

    $this->actingAs($member)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id])
        ->assertSessionHasNoErrors();

    // A task of another company is simply unknown.
    [$stranger, $otherCompany] = memberOf();
    $foreign = makeTask(makeProject($otherCompany, $stranger, ['key' => 'FOR']), $stranger);
    $this->actingAs($member)->post(route('time.timer.start', $this->company), ['task_id' => $foreign->id])
        ->assertSessionHasErrors('task_id');
});

it('shares the running timer with every page', function () {
    $this->actingAs($this->owner)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id]);
    $this->travel(90)->seconds();

    $this->actingAs($this->owner)->get(route('my-tasks.index', $this->company))
        ->assertInertia(fn ($page) => $page
            ->where('timer.task.ref', 'VTX-1')
            ->where('timer.seconds', 90)
            ->has('timer.started_at')
            ->has('timer.server_time'));
});

it('emails once about a timer left running for more than 12 hours', function () {
    Notification::fake();
    $this->actingAs($this->owner)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id]);

    $this->travel(11)->hours();
    $this->artisan('time:long-timers')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travel(2)->hours();
    $this->artisan('time:long-timers')->assertSuccessful();
    $this->artisan('time:long-timers')->assertSuccessful();

    Notification::assertSentToTimes($this->owner, LongRunningTimer::class, 1);
});
