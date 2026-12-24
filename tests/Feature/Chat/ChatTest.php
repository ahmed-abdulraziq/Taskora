<?php

use App\Domain\Chat\Actions\ChatHousekeeping;
use App\Domain\Chat\Enums\ConversationType;
use App\Domain\Chat\Enums\RoomSource;
use App\Domain\Chat\Events\ChatUpdated;
use App\Domain\Chat\Events\ReceiptsChanged;
use App\Domain\Chat\Models\Conversation;
use App\Domain\Chat\Models\ConversationMember;
use App\Domain\Chat\Models\Message;
use App\Domain\Chat\Notifications\ChatDigest;
use App\Domain\Chat\Notifications\ChatMessageNotification;
use App\Domain\Chat\Support\ChatChannels;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Files\Enums\FileAction;
use App\Domain\Files\Models\FileActivity;
use App\Domain\Tasks\Models\Task;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('local');

    [$this->owner, $this->company] = memberOf();
    $this->admin = joinCompany(User::factory()->create(['name' => 'Amal Admin']), $this->company, CompanyRole::Admin);
    $this->member = joinCompany(User::factory()->create(['name' => 'Mona Member']), $this->company);
    $this->colleague = joinCompany(User::factory()->create(['name' => 'Omar Colleague']), $this->company);
    $this->guest = joinCompany(User::factory()->create(['name' => 'Gina Guest']), $this->company, CompanyRole::Guest);

    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->member);
    addToProject($this->project, $this->guest);
});

/**
 * Starts a direct message from one person to another and returns it.
 */
function chatDirect(User $from, User $to, Company $company): Conversation
{
    test()->actingAs($from)->post(route('chat.direct.store', $company), ['user_id' => $to->id])->assertSessionHasNoErrors();

    return Conversation::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

/**
 * @param  array<int, int>  $memberIds
 */
function chatRoom(User $by, Company $company, string $name = 'Design', string $visibility = 'public', array $memberIds = []): Conversation
{
    test()->actingAs($by)->post(route('chat.rooms.store', $company), [
        'name' => $name,
        'visibility' => $visibility,
        'member_ids' => $memberIds,
    ])->assertSessionHasNoErrors();

    return Conversation::query()->withoutGlobalScopes()->where('name', $name)->firstOrFail();
}

/**
 * @param  array<string, mixed>  $data
 */
function chatSay(User $from, Conversation $chat, string $body, array $data = []): Message
{
    test()->actingAs($from)
        ->post(route('chat.messages.store', [$chat->company, $chat]), ['body' => $body, ...$data])
        ->assertSessionHasNoErrors();

    return Message::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

it('starts one direct message per pair and opens it', function () {
    $this->actingAs($this->owner)
        ->post(route('chat.direct.store', $this->company), ['user_id' => $this->member->id])
        ->assertRedirectContains('/chat?c=');

    $first = Conversation::query()->withoutGlobalScopes()->sole();
    $again = chatDirect($this->member, $this->owner, $this->company);

    expect($again->id)->toBe($first->id)
        ->and($first->type)->toBe(ConversationType::Direct);

    $this->actingAs($this->owner)->post(route('chat.direct.store', $this->company), ['user_id' => $this->owner->id])
        ->assertSessionHasErrors('user_ids');

    $this->actingAs($this->owner)
        ->get(route('chat.index', $this->company).'?c='.$first->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('chat/index')
            ->where('active.id', $first->id)
            ->where('active.name', 'Mona Member')
            ->where('active.can.pin', true));
});

it('keeps group chats small and turns a group of two into a direct message', function () {
    $this->actingAs($this->owner)->post(route('chat.groups.store', $this->company), ['user_ids' => [$this->member->id]]);
    expect(Conversation::query()->withoutGlobalScopes()->sole()->type)->toBe(ConversationType::Direct);

    $this->actingAs($this->owner)->post(route('chat.groups.store', $this->company), [
        'user_ids' => [$this->member->id, $this->admin->id],
        'name' => 'Launch',
    ])->assertSessionHasNoErrors();

    $group = Conversation::query()->withoutGlobalScopes()->where('type', ConversationType::Group)->sole();
    expect($group->members()->count())->toBe(3);

    $many = User::factory()->count(8)->create()->each(fn (User $u) => joinCompany($u, $this->company));
    $this->actingAs($this->owner)->post(route('chat.groups.store', $this->company), ['user_ids' => $many->pluck('id')->all()])
        ->assertSessionHasErrors('user_ids');

    $this->actingAs($this->owner)->post(route('chat.members.store', [$this->company, $group]), ['user_ids' => $many->take(6)->pluck('id')->all()])
        ->assertSessionHasErrors('user_ids');
});

it('lets guests chat only with people on their projects, and not at all when turned off', function () {
    chatDirect($this->guest, $this->member, $this->company);

    $this->actingAs($this->guest)->post(route('chat.direct.store', $this->company), ['user_id' => $this->colleague->id])
        ->assertSessionHasErrors('user_ids');

    $this->actingAs($this->guest)->get(route('chat.index', $this->company))
        ->assertInertia(fn ($page) => $page->where('people', fn ($people) => collect($people)->pluck('id')->sort()->values()->all() === collect([$this->owner->id, $this->member->id])->sort()->values()->all())
            ->where('canCreateRoom', false));

    $this->actingAs($this->owner)->post(route('chat.settings', $this->company), [
        'room_creators' => 'everyone',
        'retention_days' => null,
        'guests' => false,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->member)->post(route('chat.direct.store', $this->company), ['user_id' => $this->guest->id])
        ->assertSessionHasErrors('user_ids');
});

it('sends, edits and deletes messages, with moderators able to remove others', function () {
    $room = chatRoom($this->member, $this->company, 'Design', 'public', [$this->colleague->id]);
    $message = chatSay($this->colleague, $room, 'First draft');

    $this->actingAs($this->colleague)->patch(route('chat.messages.update', [$this->company, $message]), ['body' => 'Second draft'])
        ->assertSessionHasNoErrors();
    expect($message->refresh()->body)->toBe('Second draft')->and($message->edited_at)->not->toBeNull();

    $this->actingAs($this->owner)->patch(route('chat.messages.update', [$this->company, $message]), ['body' => 'Hijacked'])
        ->assertForbidden();

    // The room's creator moderates it.
    $this->actingAs($this->member)->delete(route('chat.messages.destroy', [$this->company, $message]))->assertRedirect();

    expect($message->refresh()->trashed())->toBeTrue()
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'chat.message_removed')->exists())->toBeTrue();

    $this->actingAs($this->colleague)->get(route('chat.index', $this->company).'?c='.$room->id)
        ->assertInertia(fn ($page) => $page->where('active.messages.0.deleted', true)->where('active.messages.0.body', null));
});

it('keeps private rooms to their members and lets anyone but guests join public ones', function () {
    $public = chatRoom($this->member, $this->company, 'Random');
    $private = chatRoom($this->member, $this->company, 'Secret', 'private');

    $this->actingAs($this->colleague)->get(route('chat.index', $this->company).'?browse=1')
        ->assertInertia(fn ($page) => $page->has('browse', 1)->where('browse.0.name', 'Random'));

    $this->actingAs($this->colleague)->post(route('chat.messages.store', [$this->company, $private]), ['body' => 'Hi'])->assertNotFound();
    $this->actingAs($this->guest)->post(route('chat.join', [$this->company, $public]))->assertNotFound();

    $this->actingAs($this->colleague)->post(route('chat.join', [$this->company, $public]))->assertRedirect();
    expect($public->members()->where('user_id', $this->colleague->id)->exists())->toBeTrue();
});

it('gives each project a room that follows its members', function () {
    $this->actingAs($this->member)->get(route('chat.index', $this->company))->assertOk();

    $room = Conversation::query()->withoutGlobalScopes()
        ->where('source_type', RoomSource::Project)
        ->where('source_id', $this->project->id)
        ->sole();

    chatSay($this->member, $room, 'Morning team');

    $this->actingAs($this->colleague)->get(route('chat.index', $this->company).'?c='.$room->id)
        ->assertInertia(fn ($page) => $page->where('active', null));

    $this->actingAs($this->owner)->delete(route('projects.members.destroy', [$this->company, $this->project, $this->member]))
        ->assertRedirect();

    expect(ConversationMember::query()->withoutGlobalScopes()->where('conversation_id', $room->id)->where('user_id', $this->member->id)->exists())->toBeFalse();
    $this->actingAs($this->member)->post(route('chat.messages.store', [$this->company, $room]), ['body' => 'Still here?'])->assertNotFound();
});

it('keeps chat files in a restricted folder only the chat can open', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);

    $this->actingAs($this->owner)->post(route('chat.messages.store', [$this->company, $chat]), [
        'files' => [UploadedFile::fake()->createWithContent('plan.pdf', 'secret plan')],
    ])->assertSessionHasNoErrors();

    $message = Message::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    $file = $message->files()->withoutGlobalScopes()->sole();

    expect($message->body)->toBeNull()
        ->and(levelOf($this->member, $file))->not->toBeNull()
        ->and(levelOf($this->colleague, $file))->toBeNull();
});

it('shows a picture to the people in the chat, and logs it once an hour', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);
    $this->actingAs($this->owner)->post(route('chat.messages.store', [$this->company, $chat]), [
        'files' => [UploadedFile::fake()->image('photo.png')],
    ])->assertSessionHasNoErrors();

    $file = Message::query()->withoutGlobalScopes()->latest('id')->firstOrFail()->files()->withoutGlobalScopes()->sole();
    $url = route('files.items.download', [$this->company, $file, 'inline' => 1]);
    $views = fn () => FileActivity::query()->withoutGlobalScopes()->where('subject_id', $file->id)
        ->where('action', FileAction::Viewed)->where('user_id', $this->member->id)->count();

    $answer = $this->actingAs($this->member)->get($url)->assertRedirectContains('inline=1');
    // The browser may keep the answer, for less than the link in it lasts.
    expect($answer->baseResponse->getMaxAge())->toBeGreaterThan(0)->toBeLessThan(config('taskora.files.link_minutes') * 60)
        ->and($answer->headers->get('Cache-Control'))->toContain('private');
    $this->get($answer->headers->get('Location'))->assertOk()->assertHeader('Content-Type', 'image/png');

    $this->get($url)->assertRedirect();
    expect($views())->toBe(1);

    $this->travel(61)->minutes();
    $this->get($url)->assertRedirect();
    expect($views())->toBe(2);

    $this->actingAs($this->colleague)->get($url)->assertForbidden();
});

it('lets everyone who can write in a room send files there', function () {
    $room = chatRoom($this->owner, $this->company, 'General', 'public', [$this->member->id]);
    $send = fn (User $by, string $content) => $this->actingAs($by)->post(route('chat.messages.store', [$this->company, $room]), [
        'files' => [UploadedFile::fake()->createWithContent('image.jpg', $content)],
    ])->assertSessionHasNoErrors()->assertRedirect();

    // An ordinary member only views Company files, where the room keeps its own.
    $send($this->member, 'first');
    $send($this->owner, 'second one');
    $send($this->member, 'the third one');

    $files = Message::query()->withoutGlobalScopes()->where('conversation_id', $room->id)->orderBy('id')->get()
        ->map(fn (Message $m) => $m->files()->withoutGlobalScopes()->first());

    // Each message keeps its own picture, though all came with one name.
    expect($files->pluck('name')->filter()->values()->all())->toBe(['image.jpg', 'image (2).jpg', 'image (3).jpg'])
        ->and($files->pluck('size')->filter()->values()->all())->toBe([5, 10, 13]);
});

it('shows task cards only to people who can see the task', function () {
    $task = makeTask($this->project, $this->owner, ['title' => 'Fix the login']);
    $room = chatRoom($this->owner, $this->company, 'General', 'public', [$this->member->id, $this->colleague->id]);
    chatSay($this->owner, $room, "Please look at {$task->ref} today");

    $this->actingAs($this->member)->get(route('chat.index', $this->company).'?c='.$room->id)
        ->assertInertia(fn ($page) => $page->where('active.messages.0.tasks.0.title', 'Fix the login'));

    $this->actingAs($this->colleague)->get(route('chat.index', $this->company).'?c='.$room->id)
        ->assertInertia(fn ($page) => $page->where('active.messages.0.tasks', []));
});

it('turns a message into a task in a project the person can edit', function () {
    $chat = chatDirect($this->member, $this->owner, $this->company);
    $message = chatSay($this->owner, $chat, "Update the pricing page\nWith the new plans.");

    $this->actingAs($this->member)->post(route('chat.messages.task', [$this->company, $message]), [
        'project_id' => $this->project->id,
        'assignee_id' => $this->member->id,
    ])->assertSessionHasNoErrors();

    $task = Task::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    expect($task->title)->toBe('Update the pricing page')
        ->and($message->refresh()->task_id)->toBe($task->id);

    $other = makeProject($this->company, $this->owner, ['key' => 'OPS', 'name' => 'Ops']);
    $this->actingAs($this->member)->post(route('chat.messages.task', [$this->company, $message]), ['project_id' => $other->id])
        ->assertSessionHasErrors('project_id');
});

it('notifies direct messages unless muted, and mentions always', function () {
    Notification::fake();
    $chat = chatDirect($this->owner, $this->member, $this->company);
    chatSay($this->owner, $chat, 'Ping');
    Notification::assertSentTo($this->member, ChatMessageNotification::class, fn ($n) => $n->reason === 'direct');

    $room = chatRoom($this->owner, $this->company, 'Ops', 'public', [$this->member->id, $this->colleague->id]);
    $this->actingAs($this->member)->post(route('chat.mute', [$this->company, $room]), ['muted' => true])->assertRedirect();
    Notification::fake();

    chatSay($this->owner, $room, 'Hello @Mona Member', ['mentions' => [$this->member->id]]);
    Notification::assertSentTo($this->member, ChatMessageNotification::class, fn ($n) => $n->reason === 'mention');
    Notification::assertNotSentTo($this->colleague, ChatMessageNotification::class);

    chatSay($this->owner, $room, 'Everyone @room', ['mention_room' => true]);
    Notification::assertSentTo($this->colleague, ChatMessageNotification::class);
});

it('counts unread messages and threads replies under their message', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);
    $root = chatSay($this->owner, $chat, 'Question');
    chatSay($this->owner, $chat, 'Another');
    chatSay($this->member, $chat, 'Answer', ['parent_id' => $root->id]);

    expect($root->refresh()->reply_count)->toBe(1);

    $this->actingAs($this->member)->get(route('chat.index', $this->company))
        ->assertInertia(fn ($page) => $page->where('chatUnread', 2)->where('conversations.0.unread', 2));

    $this->actingAs($this->member)->get(route('chat.index', $this->company).'?c='.$chat->id.'&thread='.$root->id)
        ->assertInertia(fn ($page) => $page->has('active.messages', 2)->where('active.thread.replies.0.body', 'Answer'));

    $this->actingAs($this->member)->get(route('chat.index', $this->company))
        ->assertInertia(fn ($page) => $page->where('chatUnread', 0));
});

it('reacts and pins', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);
    $message = chatSay($this->owner, $chat, 'Ship it');

    $this->actingAs($this->member)->post(route('chat.messages.react', [$this->company, $message]), ['emoji' => '🎉'])->assertRedirect();
    $this->actingAs($this->member)->post(route('chat.messages.react', [$this->company, $message]), ['emoji' => '🤡'])->assertSessionHasErrors('emoji');
    $this->actingAs($this->member)->post(route('chat.messages.pin', [$this->company, $message]))->assertRedirect();

    $this->actingAs($this->owner)->get(route('chat.index', $this->company).'?c='.$chat->id)
        ->assertInertia(fn ($page) => $page->where('active.messages.0.reactions.0', ['emoji' => '🎉', 'count' => 1, 'mine' => false])
            ->where('active.pinned.0.id', $message->id));

    $this->actingAs($this->member)->post(route('chat.messages.react', [$this->company, $message]), ['emoji' => '🎉']);
    expect($message->reactions()->count())->toBe(0);
});

it('searches only the chats the person is in', function () {
    $mine = chatDirect($this->owner, $this->member, $this->company);
    chatSay($this->owner, $mine, 'The budget is ready');
    $theirs = chatDirect($this->admin, $this->colleague, $this->company);
    chatSay($this->admin, $theirs, 'The budget is secret');

    $this->actingAs($this->member)->get(route('chat.index', $this->company).'?q=budget')
        ->assertInertia(fn ($page) => $page->has('search.results', 1)->where('search.results.0.body', 'The budget is ready'));
});

it('limits how fast someone can post', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);

    foreach (range(1, 30) as $i) {
        $this->actingAs($this->owner)->post(route('chat.messages.store', [$this->company, $chat]), ['body' => "Message {$i}"])->assertRedirect();
    }

    $this->actingAs($this->owner)->post(route('chat.messages.store', [$this->company, $chat]), ['body' => 'One too many'])->assertTooManyRequests();
});

it('lets only owners and admins change chat settings, including who makes rooms', function () {
    $this->actingAs($this->member)->post(route('chat.settings', $this->company), [
        'room_creators' => 'managers', 'retention_days' => null, 'guests' => true,
    ])->assertForbidden();

    $this->actingAs($this->admin)->post(route('chat.settings', $this->company), [
        'room_creators' => 'managers', 'retention_days' => 90, 'guests' => true,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->member)->post(route('chat.rooms.store', $this->company), ['name' => 'Mine', 'visibility' => 'public'])
        ->assertForbidden();
    chatRoom($this->admin, $this->company, 'Allowed');
});

it('lets admins moderate public rooms and records it', function () {
    $room = chatRoom($this->member, $this->company, 'Lunch', 'public', [$this->colleague->id]);

    $this->actingAs($this->admin)->delete(route('chat.members.destroy', [$this->company, $room, $this->colleague->id]))->assertRedirect();
    $this->actingAs($this->admin)->post(route('chat.archive', [$this->company, $room]), ['archived' => true])->assertRedirect();

    expect($room->refresh()->archived_at)->not->toBeNull()
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'chat.member_removed')->exists())->toBeTrue()
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'chat.room_archived')->exists())->toBeTrue();

    $this->actingAs($this->member)->post(route('chat.messages.store', [$this->company, $room]), ['body' => 'Hello?'])->assertForbidden();
    $this->actingAs($this->colleague)->delete(route('chat.members.destroy', [$this->company, $room, $this->member->id]))->assertForbidden();
});

it('deletes messages past the company retention', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);
    $this->travelTo(now()->subDays(40));
    $old = chatSay($this->owner, $chat, 'Old news');
    $this->travelBack();
    $fresh = chatSay($this->owner, $chat, 'Fresh news');

    $this->actingAs($this->owner)->post(route('chat.settings', $this->company), [
        'room_creators' => 'everyone', 'retention_days' => 30, 'guests' => true,
    ]);

    expect(app(ChatHousekeeping::class)->prune())->toBe(1)
        ->and(Message::query()->withoutGlobalScopes()->withTrashed()->find($old->id))->toBeNull()
        ->and(Message::query()->withoutGlobalScopes()->find($fresh->id))->not->toBeNull();
});

it('emails one digest of unread messages after a while', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);
    chatSay($this->owner, $chat, 'Are you there?');
    chatSay($this->owner, $chat, 'Call me');

    Notification::fake();
    expect(app(ChatHousekeeping::class)->digest())->toBe(0);

    $this->travel(11)->minutes();
    expect(app(ChatHousekeeping::class)->digest())->toBe(1);
    Notification::assertSentTo($this->member, ChatDigest::class);

    expect(app(ChatHousekeeping::class)->digest())->toBe(0);
});

it('takes people out of every chat when they leave the company', function () {
    $room = chatRoom($this->owner, $this->company, 'All hands', 'private', [$this->colleague->id]);
    $membership = $this->company->memberships()->where('user_id', $this->colleague->id)->firstOrFail();

    $this->actingAs($this->owner)->delete(route('members.destroy', [$this->company, $membership]))->assertRedirect();

    expect($room->members()->where('user_id', $this->colleague->id)->exists())->toBeFalse();
});

it('announces changes to the chat and to everyone in it', function () {
    Event::fake([ChatUpdated::class]);
    $chat = chatDirect($this->owner, $this->member, $this->company);
    chatSay($this->owner, $chat, 'Live');

    Event::assertDispatched(ChatUpdated::class, function (ChatUpdated $event) use ($chat) {
        $channels = collect($event->broadcastOn())->map(fn ($c) => $c->name)->all();

        return $event->kind === 'message'
            && in_array("private-company.{$this->company->id}.chat.{$chat->id}", $channels, true)
            && in_array("private-company.{$this->company->id}.user.{$this->member->id}", $channels, true);
    });
});

it('lets only people in a chat listen to it', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);
    $channels = app(ChatChannels::class);
    [$stranger] = memberOf();

    expect($channels->chat($this->member, $this->company->id, $chat->id))->toBeTrue()
        ->and($channels->chat($this->colleague, $this->company->id, $chat->id))->toBeFalse()
        ->and($channels->chat($stranger, $this->company->id, $chat->id))->toBeFalse()
        ->and($channels->user($this->member, $this->company->id, $this->member->id))->toBeTrue()
        ->and($channels->user($this->member, $this->company->id, $this->owner->id))->toBeFalse()
        ->and($channels->online($stranger, $this->company->id))->toBeFalse();
});

it('offers chat over the API', function () {
    Sanctum::actingAs($this->owner);
    $headers = companyHeaders($this->company);

    $id = $this->postJson(route('api.v1.chat.direct.store'), ['user_id' => $this->member->id], $headers)
        ->assertCreated()
        ->json('data.id');

    $this->postJson(route('api.v1.chat.messages.store', ['conversation' => $id]), ['body' => 'From my phone'], $headers)
        ->assertCreated()
        ->assertJsonPath('data.body', 'From my phone');

    $this->getJson(route('api.v1.chat.messages.index', ['conversation' => $id]), $headers)
        ->assertOk()
        ->assertJsonPath('messages.0.body', 'From my phone');

    Sanctum::actingAs($this->colleague);
    $this->getJson(route('api.v1.chat.show', ['conversation' => $id]), $headers)->assertNotFound();
});

it('marks messages delivered when the other person is on any page, and seen when they open the chat', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);
    $message = chatSay($this->owner, $chat, 'Are you there?');
    $receipt = function () use ($chat) {
        return $this->actingAs($this->owner)
            ->get(route('chat.index', $this->company).'?c='.$chat->id)
            ->viewData('page')['props']['active']['receipts'];
    };

    expect($receipt())->toHaveCount(1)
        ->and($receipt()[0])->toMatchArray(['user_id' => $this->member->id, 'delivered_id' => 0, 'read_id' => 0]);

    Event::fake([ReceiptsChanged::class]);
    $this->actingAs($this->member)->get(route('company.dashboard', $this->company))->assertOk();
    $this->actingAs($this->member)->get(route('company.dashboard', $this->company))->assertOk();

    expect($receipt()[0])->toMatchArray(['delivered_id' => $message->id, 'read_id' => 0]);
    Event::assertDispatchedTimes(ReceiptsChanged::class, 1);

    // The chat is open in a tab they aren't looking at.
    $open = route('chat.index', $this->company).'?c='.$chat->id;
    $this->actingAs($this->member)->get($open, ['X-Chat-Unseen' => '1'])->assertOk();
    expect($receipt()[0]['read_id'])->toBe(0);

    // The bell reloads the page for its own count only.
    $this->flushHeaders()->actingAs($this->member)->get($open, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'chat/index',
        'X-Inertia-Partial-Data' => 'notificationsUnread',
    ])->assertOk();
    expect($receipt()[0]['read_id'])->toBe(0);

    $this->flushHeaders()->actingAs($this->member)->get($open)->assertOk();
    expect($receipt()[0])->toMatchArray(['delivered_id' => $message->id, 'read_id' => $message->id]);
    Event::assertDispatched(ReceiptsChanged::class, fn ($e) => $e->userId === $this->member->id && $e->readId === $message->id);
});

it('gives the phone app the same marks, and never reads ahead', function () {
    $chat = chatDirect($this->owner, $this->member, $this->company);
    $message = chatSay($this->owner, $chat, 'Lunch?');
    $headers = companyHeaders($this->company);
    $receipt = function () use ($chat, $headers) {
        Sanctum::actingAs($this->owner);

        return $this->getJson(route('api.v1.chat.messages.index', ['conversation' => $chat->id]), $headers)->assertOk()->json('receipts.0');
    };

    Sanctum::actingAs($this->member);
    $this->getJson(route('api.v1.chat.index'), $headers)->assertOk();
    expect($receipt())->toMatchArray(['delivered_id' => $message->id, 'read_id' => 0]);

    Sanctum::actingAs($this->member);
    $this->postJson(route('api.v1.chat.read', ['conversation' => $chat->id]), ['message_id' => $message->id + 1000], $headers)->assertNoContent();
    expect($receipt()['read_id'])->toBe($message->id);
});

it('counts people of a project who have not opened chat, and not those who left the company', function () {
    $this->actingAs($this->member)->get(route('chat.index', $this->company))->assertOk();
    $room = Conversation::query()->withoutGlobalScopes()->where('source_id', $this->project->id)->sole();
    chatSay($this->member, $room, 'Morning team');

    $receipts = fn () => collect($this->actingAs($this->member)
        ->get(route('chat.index', $this->company).'?c='.$room->id)
        ->viewData('page')['props']['active']['receipts'])->keyBy('user_id');

    expect($receipts()->keys()->all())->toEqualCanonicalizing([$this->owner->id, $this->guest->id])
        ->and($receipts()[$this->guest->id]['joined_at'])->toBeNull();

    $this->company->memberships()->where('user_id', $this->guest->id)->update(['status' => 'deactivated']);
    expect($receipts()->has($this->guest->id))->toBeFalse();
});
