<?php

use App\Domain\Chat\Actions\SendMessage;
use App\Domain\Chat\Actions\StartChat;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Identity\Models\PushDevice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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
function signInPhone(User $user, string $push = 'phone-abc_123456789012'): string
{
    $token = $user->createToken('Pixel')->plainTextToken;
    test()->withToken($token)->putJson(route('api.v1.me.push-device.update'), ['token' => $push, 'platform' => 'android'])->assertNoContent();
    app('auth')->forgetGuards();

    return $token;
}

/**
 * Turns pushes on with a service account of our own, and answers for
 * Google.
 *
 * @param  array<string, array{int, string}>  $failures  what Firebase says for a phone: status and error code
 */
function fakeFirebase(array $failures = []): void
{
    openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $key);
    $path = tempnam(sys_get_temp_dir(), 'firebase');
    file_put_contents($path, json_encode(['project_id' => 'taskora-test', 'client_email' => 'push@taskora-test.example', 'private_key' => $key]));
    config(['taskora.push.enabled' => true, 'taskora.push.credentials' => $path]);

    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-says-yes', 'expires_in' => 3599]),
        'fcm.googleapis.com/*' => function ($request) use ($failures) {
            [$status, $error] = $failures[$request['message']['fid']] ?? [200, null];

            return $error === null
                ? Http::response(['name' => 'projects/taskora-test/messages/1'])
                : Http::response(['error' => ['code' => $status, 'message' => 'No.', 'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => $error]]]], $status);
        },
    ]);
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

    signInPhone($this->owner, 'tablet-abc_12345678901');
    expect(PushDevice::query()->count())->toBe(2);

    $this->owner->tokens()->latest('id')->first()->delete();
    expect(PushDevice::query()->sole()->token)->toBe('phone-abc_123456789012');

    $this->withToken($token)->putJson(route('api.v1.me.push-device.update'), ['token' => 'https://elsewhere.test', 'platform' => 'android'])
        ->assertJsonValidationErrors('token');
});

it('pushes to the person’s phones in their language, and drops a phone without the app', function () {
    fakeFirebase(['old-phone_123456789012' => [404, 'UNREGISTERED'], 'busy-phone_12345678901' => [400, 'INVALID_ARGUMENT']]);
    $this->member->forceFill(['locale' => 'ar'])->save();
    signInPhone($this->member, 'old-phone_123456789012');
    signInPhone($this->member, 'busy-phone_12345678901');
    signInPhone($this->member);

    Sanctum::actingAs($this->owner);
    $this->patchJson(route('api.v1.tasks.update', $this->task), ['assignee_ids' => [$this->member->id]], $this->headers)->assertOk();

    Http::assertSent(fn ($request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/taskora-test/messages:send'
        && $request->hasHeader('Authorization', 'Bearer google-says-yes')
        && $request['message']['fid'] === 'phone-abc_123456789012'
        && $request['message']['notification']['title'] === $this->company->name
        && str_contains($request['message']['notification']['body'], 'أسند')
        && $request['message']['data'] === ['type' => 'task.assigned', 'company' => $this->company->slug, 'task_id' => (string) $this->task->id, 'project_key' => 'VTX', 'number' => (string) $this->task->number]);

    // One sign-in to Google serves them all.
    Http::assertSentCount(4);
    expect(PushDevice::query()->orderBy('id')->pluck('token')->all())->toBe(['busy-phone_12345678901', 'phone-abc_123456789012']);
});

it('pushes chat messages under the sender’s name', function () {
    fakeFirebase();
    signInPhone($this->member);

    inCompany($this->company, function () {
        $chat = app(StartChat::class)->direct($this->owner, $this->member->id);
        app(SendMessage::class)->handle($chat, $this->owner, ['body' => 'Lunch?']);
    });

    Http::assertSent(fn ($request) => str_ends_with($request->url(), ':send')
        && $request['message']['notification'] === ['title' => $this->owner->name, 'body' => 'Lunch?']
        && $request['message']['android']['notification']['channel_id'] === 'chat');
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
