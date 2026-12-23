<?php

use App\Domain\Chat\Actions\SendMessage;
use App\Domain\Chat\Actions\StartChat;
use App\Domain\Collaboration\Jobs\CheckPushReceipts;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Identity\Models\PushDevice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/*
| What the mobile app needs beyond the web app's own endpoints: server
| details, comments, the bell, pushes to the phone (T-705) and deleting
| the account from inside the app (T-707).
*/

beforeEach(function () {
    [$this->owner, $this->company] = memberOf();
    $this->member = joinCompany(User::factory()->create(['name' => 'Mona Member', 'locale' => 'en']), $this->company);
    $this->outsider = joinCompany(User::factory()->create(), $this->company);
    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->member);
    $this->task = makeTask($this->project, $this->owner, ['title' => 'Ship the beta']);
    $this->headers = companyHeaders($this->company);
});

/**
 * Signs someone in the way the app does and notes their phone.
 */
function signInPhone(User $user, string $push = 'ExponentPushToken[abc-123]'): string
{
    $token = $user->createToken('Pixel')->plainTextToken;
    test()->withToken($token)->putJson(route('api.v1.me.push-device.update'), ['token' => $push, 'platform' => 'android'])->assertNoContent();
    app('auth')->forgetGuards();

    return $token;
}

it('tells the app about the server before sign-in', function () {
    config(['services.google.client_id' => null, 'services.google.mobile_client_ids' => 'app-id', 'services.microsoft.client_id' => null, 'services.microsoft.mobile_client_ids' => null]);

    $this->getJson(route('api.v1.app.show'))->assertOk()
        ->assertJsonPath('data.sign_in', ['google' => true, 'microsoft' => false, 'browser' => []])
        ->assertJsonPath('data.live', null)
        ->assertJsonPath('data.links.register', route('register'));

    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'public-key', 'broadcasting.connections.reverb.secret' => 'hidden-secret']);

    $answer = $this->getJson(route('api.v1.app.show'))->assertJsonPath('data.live.key', 'public-key');
    expect($answer->getContent())->not->toContain('hidden-secret');
});

it('reads, posts, edits and deletes comments with the web app’s rules', function () {
    Storage::fake('local');
    Sanctum::actingAs($this->member);

    $id = $this->postJson(route('api.v1.tasks.comments.store', $this->task), [
        'body' => 'Photo from the site',
        'mention_ids' => [$this->owner->id],
        'files' => [UploadedFile::fake()->createWithContent('site.jpg', 'jpg')],
    ], $this->headers)->assertCreated()
        ->assertJsonPath('data.body', 'Photo from the site')
        ->assertJsonPath('data.files.0.name', 'site.jpg')
        ->assertJsonPath('data.can.edit', true)
        ->json('data.id');

    $this->patchJson(route('api.v1.comments.update', $id), ['body' => 'Fixed'], $this->headers)
        ->assertOk()->assertJsonPath('data.edited', true);
    $this->postJson(route('api.v1.projects.comments.store', $this->project), ['body' => 'Hello all'], $this->headers)->assertCreated();
    $this->getJson(route('api.v1.projects.comments.index', $this->project), $this->headers)->assertJsonCount(1, 'data');

    Sanctum::actingAs($this->outsider);
    $this->getJson(route('api.v1.tasks.comments.index', $this->task), $this->headers)->assertForbidden();
    $this->postJson(route('api.v1.tasks.comments.store', $this->task), ['body' => 'Hi'], $this->headers)->assertForbidden();
    $this->deleteJson(route('api.v1.comments.destroy', $id), [], $this->headers)->assertForbidden();

    Sanctum::actingAs($this->owner);
    $this->getJson(route('api.v1.tasks.comments.index', $this->task), $this->headers)
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.can.edit', false);
    $this->deleteJson(route('api.v1.comments.destroy', $id), [], $this->headers)->assertNoContent();
});

it('says what the person may do with a task', function () {
    $viewer = addToProject($this->project, joinCompany(User::factory()->create(), $this->company), ProjectRole::Viewer);

    Sanctum::actingAs($viewer);
    $this->getJson(route('api.v1.tasks.show', $this->task->ref), $this->headers)
        ->assertJsonPath('can', ['edit' => false, 'comment' => true, 'log_time' => false]);

    Sanctum::actingAs($this->member);
    $this->getJson(route('api.v1.tasks.show', $this->task->ref), $this->headers)
        ->assertJsonPath('can', ['edit' => true, 'comment' => true, 'log_time' => true]);
});

it('lists notifications and marks them read, one or all', function () {
    Sanctum::actingAs($this->owner);
    $this->patchJson(route('api.v1.tasks.update', $this->task), ['assignee_ids' => [$this->member->id]], $this->headers)->assertOk();
    $this->postJson(route('api.v1.tasks.comments.store', $this->task), ['body' => 'Look', 'mention_ids' => [$this->member->id]], $this->headers);

    Sanctum::actingAs($this->member);
    $first = $this->getJson(route('api.v1.notifications.index'), $this->headers)
        ->assertOk()->assertJsonPath('unread', 2)->assertJsonCount(2, 'data')->json('data.0.id');

    $this->postJson(route('api.v1.notifications.read', $first), [], $this->headers)->assertNoContent();
    $this->getJson(route('api.v1.notifications.index'), $this->headers)->assertJsonPath('unread', 1);

    // Nobody else's.
    Sanctum::actingAs($this->outsider);
    $this->postJson(route('api.v1.notifications.read', $first), [], $this->headers)->assertNotFound();

    Sanctum::actingAs($this->member);
    $this->postJson(route('api.v1.notifications.read-all'), [], $this->headers)->assertNoContent();
    $this->getJson(route('api.v1.notifications.index'), $this->headers)->assertJsonPath('unread', 0);
});

it('keeps one phone per sign-in, and forgets it on sign-out or for the next person', function () {
    $token = signInPhone($this->member);
    expect(PushDevice::query()->sole()->user_id)->toBe($this->member->id);

    // The same phone, now someone else's.
    signInPhone($this->owner);
    expect(PushDevice::query()->sole()->user_id)->toBe($this->owner->id);

    signInPhone($this->owner, 'ExponentPushToken[tablet]');
    expect(PushDevice::query()->count())->toBe(2);

    $this->owner->tokens()->latest('id')->first()->delete();
    expect(PushDevice::query()->sole()->token)->toBe('ExponentPushToken[abc-123]');

    $this->withToken($token)->putJson(route('api.v1.me.push-device.update'), ['token' => 'https://elsewhere.test', 'platform' => 'android'])
        ->assertJsonValidationErrors('token');
});

it('pushes to the person’s phones in their language, and drops a phone without the app', function () {
    config(['taskora.push.enabled' => true]);
    Queue::fake([CheckPushReceipts::class]);
    Http::fake(['exp.host/*' => Http::response(['data' => [
        ['status' => 'ok', 'id' => 'receipt-1'],
        ['status' => 'error', 'message' => 'gone', 'details' => ['error' => 'DeviceNotRegistered']],
    ]])]);
    $this->member->forceFill(['locale' => 'ar'])->save();
    signInPhone($this->member);
    signInPhone($this->member, 'ExponentPushToken[old-phone]');

    Sanctum::actingAs($this->owner);
    $this->patchJson(route('api.v1.tasks.update', $this->task), ['assignee_ids' => [$this->member->id]], $this->headers)->assertOk();

    Http::assertSent(fn ($request) => $request->url() === 'https://exp.host/--/api/v2/push/send'
        && $request[0]['to'] === 'ExponentPushToken[abc-123]'
        && $request[0]['title'] === $this->company->name
        && str_contains($request[0]['body'], 'أسند')
        && $request[0]['data'] === ['type' => 'task.assigned', 'company' => $this->company->slug, 'task_id' => $this->task->id, 'project_key' => 'VTX', 'number' => $this->task->number]);

    expect(PushDevice::query()->pluck('token')->all())->toBe(['ExponentPushToken[abc-123]']);
    Queue::assertPushed(CheckPushReceipts::class, fn ($job) => $job->receipts === ['receipt-1' => 'ExponentPushToken[abc-123]']);
});

it('forgets a phone when its receipt says the app is gone', function () {
    signInPhone($this->member);
    signInPhone($this->member, 'ExponentPushToken[kept]');
    Http::fake(['exp.host/*' => Http::response(['data' => [
        'a' => ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']],
        'b' => ['status' => 'ok'],
    ]])]);

    CheckPushReceipts::dispatchSync(['a' => 'ExponentPushToken[abc-123]', 'b' => 'ExponentPushToken[kept]']);

    expect(PushDevice::query()->pluck('token')->all())->toBe(['ExponentPushToken[kept]']);
});

it('pushes chat messages under the sender’s name', function () {
    config(['taskora.push.enabled' => true]);
    Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok', 'id' => 'r']]])]);
    signInPhone($this->member);

    inCompany($this->company, function () {
        $chat = app(StartChat::class)->direct($this->owner, $this->member->id);
        app(SendMessage::class)->handle($chat, $this->owner, ['body' => 'Lunch?']);
    });

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/send')
        && $request[0]['title'] === $this->owner->name && $request[0]['body'] === 'Lunch?' && $request[0]['channelId'] === 'chat');
});

it('sends nothing while pushes are off', function () {
    Http::fake();
    signInPhone($this->member);
    Sanctum::actingAs($this->owner);
    $this->patchJson(route('api.v1.tasks.update', $this->task), ['assignee_ids' => [$this->member->id]], $this->headers)->assertOk();

    Http::assertNothingSent();
});

it('closes the account from the app after checking who asks', function () {
    $user = User::factory()->create(['password' => 'secret-pass']);
    $token = $user->createToken('Pixel')->plainTextToken;

    $this->withToken($token)->deleteJson(route('api.v1.me.destroy'), ['password' => 'wrong'])->assertJsonValidationErrors('password');
    expect($user->fresh()->deletes_at)->toBeNull();

    $this->withToken($token)->deleteJson(route('api.v1.me.destroy'), ['password' => 'secret-pass'])->assertOk()->assertJsonStructure(['data' => ['deletes_at']]);
    expect($user->fresh()->deletes_at)->not->toBeNull()->and($user->tokens()->count())->toBe(0);

    // Someone who only signs in with Google types their email instead.
    $social = User::factory()->create(['password' => null]);
    Sanctum::actingAs($social);
    $this->deleteJson(route('api.v1.me.destroy'), ['email' => 'other@example.com'])->assertJsonValidationErrors('email');
    $this->deleteJson(route('api.v1.me.destroy'), ['email' => $social->email])->assertOk();
});

it('signs live update channels for the app’s token', function () {
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb' => [
        'driver' => 'reverb', 'key' => 'k', 'secret' => 's', 'app_id' => '1',
        'options' => ['host' => 'localhost', 'port' => 8080, 'scheme' => 'http'],
    ]]);
    require base_path('routes/channels.php');
    $channel = "private-company.{$this->company->id}.project.{$this->project->id}";

    $this->postJson(route('api.v1.broadcasting.auth'), ['socket_id' => '1.1', 'channel_name' => $channel])->assertUnauthorized();

    Sanctum::actingAs($this->member);
    $this->postJson(route('api.v1.broadcasting.auth'), ['socket_id' => '1.1', 'channel_name' => $channel])->assertOk()->assertJsonStructure(['auth']);

    Sanctum::actingAs($this->outsider);
    $this->postJson(route('api.v1.broadcasting.auth'), ['socket_id' => '1.1', 'channel_name' => $channel])->assertForbidden();
});
