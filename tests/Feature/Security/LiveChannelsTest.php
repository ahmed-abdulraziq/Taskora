<?php

use App\Domain\Chat\Actions\StartChat;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Meetings\Models\Meeting;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/*
| H8: live update channels and meeting links stay inside the company and
| with the people they are for.
*/

beforeEach(function () {
    // Sign channel subscriptions the way Reverb does in production.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    app(BroadcastManager::class)->purge('reverb');
    require base_path('routes/channels.php');

    [$this->owner, $this->company] = memberOf();
    $this->member = joinCompany(User::factory()->create(), $this->company);
    $this->colleague = joinCompany(User::factory()->create(), $this->company);
    [$this->stranger, $this->elsewhere] = memberOf();

    $this->chat = inCompany($this->company, fn (): Conversation => app(StartChat::class)->direct($this->owner, $this->member->id));
});

function subscribe(?User $user, string $channel): TestResponse
{
    if ($user) {
        test()->actingAs($user);
    }

    return test()->post('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
}

it('lets only the people in a chat listen to it', function () {
    $channel = "private-company.{$this->company->id}.chat.{$this->chat->id}";

    subscribe($this->member, $channel)->assertOk()->assertJsonStructure(['auth']);
    subscribe($this->colleague, $channel)->assertForbidden();
    subscribe($this->stranger, $channel)->assertForbidden();
    // The chat's id under the stranger's own company doesn't help either.
    subscribe($this->stranger, "private-company.{$this->elsewhere->id}.chat.{$this->chat->id}")->assertForbidden();
});

it('keeps each person’s own channel and the company’s presence to its members', function () {
    subscribe($this->member, "private-company.{$this->company->id}.user.{$this->member->id}")->assertOk();
    subscribe($this->member, "private-company.{$this->company->id}.user.{$this->owner->id}")->assertForbidden();
    subscribe($this->stranger, "private-company.{$this->company->id}.user.{$this->stranger->id}")->assertForbidden();

    subscribe($this->member, "presence-company.{$this->company->id}.online")
        ->assertOk()
        ->assertJsonStructure(['auth', 'channel_data']);
    subscribe($this->stranger, "presence-company.{$this->company->id}.online")->assertForbidden();
});

it('refuses to sign channels for people who are not signed in', function () {
    subscribe(null, "private-company.{$this->company->id}.chat.{$this->chat->id}")->assertForbidden();
});

it('shows a meeting link only to the people invited and admins', function () {
    Notification::fake();
    $admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);

    $this->actingAs($this->owner)->post(route('meetings.store', $this->company), [
        'title' => 'Board review',
        'starts_at' => now()->addDay()->format('Y-m-d 10:00'),
        'duration_minutes' => 30,
        'provider' => 'link',
        'join_url' => 'https://meet.example.com/board',
        'attendee_ids' => [$this->member->id],
    ])->assertSessionHasNoErrors();
    $meeting = Meeting::query()->latest('id')->firstOrFail();

    $this->actingAs($this->member)->get(route('meetings.show', [$this->company, $meeting]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('meeting.join_url', 'https://meet.example.com/board'));
    $this->actingAs($admin)->get(route('meetings.show', [$this->company, $meeting]))->assertOk();

    // Not invited: no page, no calendar file, and nothing in the list.
    $this->actingAs($this->colleague)->get(route('meetings.show', [$this->company, $meeting]))->assertForbidden();
    $this->actingAs($this->colleague)->get(route('meetings.ics', [$this->company, $meeting]))->assertForbidden();
    $this->actingAs($this->colleague)->get(route('meetings.index', $this->company))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('meetings', fn ($list) => collect($list)->doesntContain('id', $meeting->id)));

    // Another company: not even there.
    $this->actingAs($this->stranger)->get(route('meetings.show', [$this->elsewhere, $meeting]))->assertNotFound();
});
