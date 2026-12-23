<?php

use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Support\AppSignIn;
use App\Domain\Identity\Support\SignInMethod;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/*
| The phone app signs in through the browser (T-702): the web's own
| sign-in, then a one-time code that only the app that asked can use.
*/

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->verifier = Str::random(64);
    $this->ask = ['challenge' => AppSignIn::challenge($this->verifier), 'redirect' => AppSignIn::REDIRECT, 'state' => Str::random(24)];
});

/** The code in the link back to the app. */
function codeFrom(TestResponse $response): string
{
    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

    return $query['code'];
}

function swap(string $code, string $verifier): TestResponse
{
    app('auth')->forgetGuards();

    return test()->postJson(route('api.v1.auth.browser'), ['code' => $code, 'verifier' => $verifier, 'device_name' => 'Pixel']);
}

it('sends guests to sign in, then asks before going back to the app', function () {
    $this->get(route('app-sign-in.show', $this->ask))->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'password'])
        ->assertRedirect(route('app-sign-in.show', $this->ask));

    $this->get(route('app-sign-in.show', $this->ask))
        ->assertInertia(fn ($page) => $page->component('auth/app-sign-in')->where('account.email', $this->user->email));

    $back = $this->post(route('app-sign-in.store'), $this->ask)->assertRedirectContains('taskora://signed-in?code=');
    expect($back->headers->get('Location'))->toContain('state='.$this->ask['state']);

    $code = codeFrom($back);
    $token = swap($code, $this->verifier)->assertCreated()->assertJsonPath('user.email', $this->user->email)->json('token');
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(route('api.v1.me.show'))->assertOk();

    // A code is good once.
    swap($code, $this->verifier)->assertJsonValidationErrors('code');
});

it('gives nothing for a code without the app’s own secret, or a late one', function () {
    $code = AppSignIn::code($this->user, SignInMethod::PASSWORD, $this->ask['challenge']);
    swap($code, Str::random(64))->assertJsonValidationErrors('code');
    swap($code, $this->verifier)->assertJsonValidationErrors('code');

    $late = AppSignIn::code($this->user, SignInMethod::PASSWORD, $this->ask['challenge']);
    $this->travel(3)->minutes();
    swap($late, $this->verifier)->assertJsonValidationErrors('code');
});

it('remembers the provider, for companies that require one', function () {
    $code = AppSignIn::code($this->user, SocialProvider::Google->value, $this->ask['challenge']);
    swap($code, $this->verifier)->assertCreated();

    expect($this->user->tokens()->sole()->abilities)->toBe(['*', 'via:google']);
});

it('goes back to nothing but the app', function (array $change) {
    $ask = [...$this->ask, ...$change];

    $this->actingAs($this->user)->get(route('app-sign-in.show', $ask))->assertStatus(400);
    $this->actingAs($this->user)->post(route('app-sign-in.store'), $ask)->assertStatus(400);
})->with([
    'another address' => [['redirect' => 'https://evil.example.com']],
    'a longer one' => [['redirect' => 'taskora://signed-in.evil']],
    'no challenge' => [['challenge' => '']],
    'a list' => [['state' => ['a']]],
]);

it('takes Expo Go’s address only while developing', function () {
    expect(AppSignIn::allows('exp://192.168.1.5:8081/--/signed-in'))->toBeTrue();
    app()->detectEnvironment(fn () => 'production');
    expect(AppSignIn::allows('exp://192.168.1.5:8081/--/signed-in'))->toBeFalse();
});

it('lets the person come back as someone else', function () {
    $this->actingAs($this->user)->post(route('app-sign-in.change'), $this->ask)->assertRedirect(route('app-sign-in.show', $this->ask));
    $this->assertGuest();
});

it('refuses a suspended account', function () {
    $code = AppSignIn::code($this->user, SignInMethod::PASSWORD, $this->ask['challenge']);
    $this->user->forceFill(['suspended_at' => now()])->save();
    swap($code, $this->verifier)->assertJsonValidationErrors('code');
});
