<?php

use App\Domain\Collaboration\Actions\RemindDueTasks;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Projects\Models\ProjectChannel;
use App\Domain\Projects\Notifications\ChannelTurnedOff;
use App\Models\User;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
| T-506: a project's Microsoft Teams channel, through a Workflows webhook.
| Messages are in the company's language with a link to the task; three
| failed messages in a row turn the channel off and tell the admins.
*/

const HOOK = 'https://prod-12.westeurope.logic.azure.com:443/workflows/abc/triggers/manual/paths/invoke?api-version=2016-06-01&sig=SECRET-SIG';

const TEAMS = '*.logic.azure.com*';

beforeEach(function () {
    // A Wednesday, so due reminders go out.
    $this->travelTo(Carbon::parse('2026-12-16 09:00', 'Africa/Cairo'));
    Notification::fake();
    Http::preventStrayRequests();
    [$this->owner, $this->company] = memberOf();
    $this->company->update(['locale' => 'ar', 'timezone' => 'Africa/Cairo', 'work_week' => [7, 1, 2, 3, 4]]);
    $this->admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);
    $this->member = joinCompany(User::factory()->create(['name' => 'Mona']), $this->company);
    $this->project = makeProject($this->company, $this->owner, ['name' => 'Website', 'key' => 'WEB']);
    addToProject($this->project, $this->member);
});

function connectChannel(array $events = ['created', 'completed', 'due_soon']): void
{
    test()->actingAs(test()->owner)->put(route('projects.channel.update', [test()->company, test()->project]), [
        'webhook_url' => HOOK, 'events' => $events,
    ])->assertSessionHasNoErrors();
}

/** @return list<array<string, mixed>> the cards Teams got */
function cardsSent(): array
{
    return collect(Http::recorded())
        ->map(fn (array $pair) => $pair[0])
        ->filter(fn (HttpRequest $r) => str_contains($r->url(), 'workflows/abc'))
        ->map(fn (HttpRequest $r) => $r->data()['attachments'][0]['content'])
        ->values()->all();
}

it('connects a channel on Microsoft’s hosts only, and keeps the address secret', function () {
    foreach (['http://prod-1.logic.azure.com/workflows/x', 'https://evil.example.com/hook', 'https://logic.azure.com.evil.com/x', 'https://user:pass@prod-1.logic.azure.com/x'] as $bad) {
        $this->actingAs($this->owner)->put(route('projects.channel.update', [$this->company, $this->project]), [
            'webhook_url' => $bad, 'events' => ['created'],
        ])->assertSessionHasErrors('webhook_url');
    }

    $this->actingAs($this->member)->put(route('projects.channel.update', [$this->company, $this->project]), [
        'webhook_url' => HOOK, 'events' => ['created'],
    ])->assertForbidden();

    connectChannel(['created']);

    $channel = inCompany($this->company, fn () => ProjectChannel::query()->firstOrFail());
    expect($channel->webhook_url)->toBe(HOOK)
        ->and($channel->events)->toBe(['created'])
        ->and(DB::table('project_channels')->value('webhook_url'))->not->toContain('SECRET-SIG');

    $response = $this->actingAs($this->owner)->get(route('projects.settings', [$this->company, $this->project]))
        ->assertInertia(fn (Assert $page) => $page->where('channel.host', 'prod-12.westeurope.logic.azure.com')
            ->where('channel.events', ['created'])
            ->where('channel.disabled_at', null));
    expect($response->getContent())->not->toContain('SECRET-SIG');

    // Saving without an address keeps it and changes what the channel hears.
    $this->actingAs($this->owner)->put(route('projects.channel.update', [$this->company, $this->project]), [
        'events' => ['completed', 'due_soon'],
    ])->assertSessionHasNoErrors();
    expect($channel->refresh()->events)->toBe(['completed', 'due_soon'])->and($channel->webhook_url)->toBe(HOOK);

    expect(AuditLog::withoutGlobalScopes()->where('action', 'channel.connected')->value('data'))
        ->toBe(['name' => 'Website', 'host' => 'prod-12.westeurope.logic.azure.com']);
});

it('posts new and finished tasks in the company’s language, with a link', function () {
    Http::fake([TEAMS => Http::response('', 202)]);
    connectChannel(['created', 'completed']);

    $task = makeTask($this->project, $this->owner, ['title' => 'Launch page', 'due_on' => '2026-12-20', 'assignee_ids' => [$this->member->id]]);
    makeTask($this->project, $this->owner, ['title' => 'A subtask', 'parent_id' => $task->id]);

    $cards = cardsSent();
    expect($cards)->toHaveCount(1)
        ->and($cards[0]['rtl'])->toBeTrue()
        ->and($cards[0]['body'][0]['text'])->toBe('مهمة جديدة')
        ->and($cards[0]['body'][1]['text'])->toBe('WEB-1 · Launch page')
        ->and(collect($cards[0]['body'][2]['facts'])->pluck('value'))->toContain('Website', 'Mona')
        ->and($cards[0]['actions'][0]['url'])->toBe(route('projects.show', ['company' => $this->company->slug, 'project' => 'WEB', 'task' => 'WEB-1']));

    $this->actingAs($this->owner)->post(route('tasks.complete', [$this->company, $task]))->assertSessionHasNoErrors();
    expect(cardsSent())->toHaveCount(2)
        ->and(cardsSent()[1]['body'][0]['text'])->toBe('اكتملت مهمة');

    // English company, English card.
    $this->company->update(['locale' => 'en']);
    makeTask($this->project, $this->owner, ['title' => 'Write the docs']);
    expect(cardsSent()[2]['body'][0]['text'])->toBe('New task')->and(cardsSent()[2]['rtl'])->toBeFalse();
});

it('posts tasks due soon with the due reminders', function () {
    Http::fake([TEAMS => Http::response('', 202)]);
    connectChannel(['due_soon']);

    makeTask($this->project, $this->owner, ['title' => 'Due tomorrow', 'due_on' => '2026-12-17', 'assignee_ids' => [$this->member->id]]);
    expect(cardsSent())->toBeEmpty();

    app(RemindDueTasks::class)->handle();
    expect(cardsSent())->toHaveCount(1)->and(cardsSent()[0]['body'][0]['text'])->toBe('اقترب موعد مهمة');
});

it('turns the channel off after three failed messages and tells the admins', function () {
    Http::fake([TEAMS => Http::sequence()->push('', 500)->push('', 202)->push('', 404)->push('', 404)->push('', 404)]);
    connectChannel(['created']);
    $channel = inCompany($this->company, fn () => ProjectChannel::query()->firstOrFail());

    makeTask($this->project, $this->owner, ['title' => 'One']);
    expect($channel->refresh()->failures)->toBe(1)->and($channel->last_error)->toBe('500');

    // A message that gets through starts the count again.
    makeTask($this->project, $this->owner, ['title' => 'Two']);
    expect($channel->refresh()->failures)->toBe(0)->and($channel->last_sent_at)->not->toBeNull();

    foreach (['Three', 'Four', 'Five'] as $title) {
        makeTask($this->project, $this->owner, ['title' => $title]);
    }
    expect($channel->refresh()->disabled_at)->not->toBeNull()->and($channel->failures)->toBe(3);

    Notification::assertSentTo([$this->owner, $this->admin], ChannelTurnedOff::class);
    Notification::assertNotSentTo($this->member, ChannelTurnedOff::class);
    expect(AuditLog::withoutGlobalScopes()->where('action', 'channel.turned_off')->exists())->toBeTrue();

    // Off: nothing more is sent.
    makeTask($this->project, $this->owner, ['title' => 'Six']);
    expect(cardsSent())->toHaveCount(5);

    $this->actingAs($this->owner)->get(route('projects.settings', [$this->company, $this->project]))
        ->assertInertia(fn (Assert $page) => $page->whereNot('channel.disabled_at', null)->where('channel.last_error', fn (string $error) => str_contains($error, '404')));

    // Saving turns it back on.
    $this->actingAs($this->owner)->put(route('projects.channel.update', [$this->company, $this->project]), ['events' => ['created']]);
    expect($channel->refresh()->disabled_at)->toBeNull()->and($channel->failures)->toBe(0);
});

it('sends a test message and disconnects', function () {
    Http::fake([TEAMS => Http::sequence()->push('', 202)->push('', 401)]);
    connectChannel();

    $this->actingAs($this->owner)->post(route('projects.channel.test', [$this->company, $this->project]))
        ->assertInertiaFlash('toast.type', 'success');
    expect(cardsSent()[0]['body'][0]['text'])->toContain('Website');

    // A failed test says so and doesn't count.
    $this->actingAs($this->owner)->post(route('projects.channel.test', [$this->company, $this->project]))
        ->assertInertiaFlash('toast.type', 'error');
    expect(inCompany($this->company, fn () => ProjectChannel::query()->value('failures')))->toBe(0);

    $this->actingAs($this->member)->delete(route('projects.channel.destroy', [$this->company, $this->project]))->assertForbidden();
    $this->actingAs($this->owner)->delete(route('projects.channel.destroy', [$this->company, $this->project]))->assertRedirect();

    expect(DB::table('project_channels')->count())->toBe(0)
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'channel.removed')->exists())->toBeTrue();
});

it('lets project leads manage it', function () {
    $lead = joinCompany(User::factory()->create(), $this->company);
    addToProject($this->project, $lead, ProjectRole::Lead);

    $this->actingAs($lead)->put(route('projects.channel.update', [$this->company, $this->project]), [
        'webhook_url' => 'https://default123.12.environment.api.powerplatform.com/powerautomate/automations/direct/workflows/x/triggers/manual/paths/invoke?sig=y',
        'events' => ['created'],
    ])->assertSessionHasNoErrors();
});
