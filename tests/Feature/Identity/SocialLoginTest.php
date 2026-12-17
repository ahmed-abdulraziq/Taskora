<?php

use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Models\SocialAccount;
use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

function fakeSocialUser(string $provider, array $attributes, array $raw = []): void
{
    $user = (new SocialiteUser)->setRaw($raw)->map([
        'id' => $attributes['id'] ?? '123',
        'name' => $attributes['name'] ?? 'Sara Ahmed',
        'email' => $attributes['email'] ?? 'sara@example.com',
        'avatar' => $attributes['avatar'] ?? 'https://example.com/a.png',
    ]);

    $driver = Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('user')->andReturn($user);
    Socialite::shouldReceive('driver')->with($provider)->andReturn($driver);
}

beforeEach(function () {
    config([
        'services.google.client_id' => 'gid', 'services.google.client_secret' => 'gsecret',
        'services.microsoft.client_id' => 'mid', 'services.microsoft.client_secret' => 'msecret',
    ]);
});

it('hides providers that are not set up', function () {
    config(['services.google.client_id' => null]);

    expect(SocialProvider::enabled())->toBe([SocialProvider::Microsoft]);
    $this->get(route('social.redirect', 'google'))->assertNotFound();
    $this->get(route('login'))->assertInertia(fn ($page) => $page->where('socialProviders', [['key' => 'microsoft', 'label' => 'Microsoft']]));
});

it('sends the user to Google', function () {
    $this->get(route('social.redirect', 'google'))->assertRedirectContains('accounts.google.com');
});

it('sends the user to Microsoft', function () {
    $this->get(route('social.redirect', 'microsoft'))->assertRedirectContains('login.microsoftonline.com/common/oauth2/v2.0/authorize');
});

it('creates an account on the first Google sign-in, already verified', function () {
    fakeSocialUser('google', ['email' => 'Sara@Example.com'], ['email_verified' => true]);

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard'));

    $user = User::sole();
    expect($user->email)->toBe('sara@example.com')
        ->and($user->name)->toBe('Sara Ahmed')
        ->and($user->avatar_url)->toBe('https://example.com/a.png')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->hasPassword())->toBeFalse()
        ->and($user->socialAccounts()->sole()->provider)->toBe(SocialProvider::Google);
    $this->assertAuthenticatedAs($user);
});

it('links Google to an existing account with the same verified email', function () {
    $existing = User::factory()->create(['email' => 'sara@example.com']);
    fakeSocialUser('google', [], ['email_verified' => true]);

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard'));

    expect(User::count())->toBe(1)
        ->and($existing->socialAccounts()->count())->toBe(1);
    $this->assertAuthenticatedAs($existing);
});

it('does not take over an account when Google has not verified the email', function () {
    User::factory()->create(['email' => 'sara@example.com']);
    fakeSocialUser('google', [], ['email_verified' => false]);

    $this->get(route('social.callback', 'google'))->assertRedirect(route('login'))->assertSessionHasErrors('social');
    $this->assertGuest();
});

it('asks Microsoft users with an existing email to link from settings', function () {
    User::factory()->create(['email' => 'sara@example.com']);
    fakeSocialUser('microsoft', []);

    $this->get(route('social.callback', 'microsoft'))->assertRedirect(route('login'))->assertSessionHasErrors('social');
    $this->assertGuest();
});

it('signs in again with an account that is already linked, whatever its email now', function () {
    $user = User::factory()->create();
    SocialAccount::create(['user_id' => $user->id, 'provider' => 'microsoft', 'provider_user_id' => 'ms-1']);
    fakeSocialUser('microsoft', ['id' => 'ms-1', 'email' => 'changed@example.com']);

    $this->get(route('social.callback', 'microsoft'))->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

it('makes new Microsoft users verify their email', function () {
    fakeSocialUser('microsoft', ['email' => 'new@contoso.com']);

    $this->get(route('social.callback', 'microsoft'));

    expect(User::sole()->hasVerifiedEmail())->toBeFalse();
});

it('links an account from settings while signed in', function () {
    $user = User::factory()->create(['email' => 'me@example.com']);
    fakeSocialUser('microsoft', ['id' => 'ms-9', 'email' => 'me@work.com']);

    $this->actingAs($user)->get(route('social.callback', 'microsoft'))->assertRedirect(route('connected-accounts.edit'));

    expect($user->socialAccounts()->sole()->email)->toBe('me@work.com');
});

it('refuses to link an account that belongs to someone else', function () {
    $owner = User::factory()->create();
    SocialAccount::create(['user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);
    fakeSocialUser('google', ['id' => 'g-1']);

    $this->actingAs(User::factory()->create())
        ->get(route('social.callback', 'google'))
        ->assertSessionHasErrors('social');
});

it('does not let a user disconnect their only way to sign in', function () {
    $user = User::factory()->create(['password' => null]);
    SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1']);

    $this->actingAs($user)->delete(route('connected-accounts.destroy', 'google'))->assertSessionHasErrors('social');
    expect($user->socialAccounts()->count())->toBe(1);

    $user->forceFill(['password' => 'a-new-password'])->save();
    $this->actingAs($user)->delete(route('connected-accounts.destroy', 'google'))->assertSessionHasNoErrors();
    expect($user->socialAccounts()->count())->toBe(0);
});

it('lets a Google-only user set a password without a current one', function () {
    $user = User::factory()->create(['password' => null]);

    $this->actingAs($user)->get(route('security.edit'))->assertOk();
    $this->actingAs($user)
        ->put(route('user-password.update'), ['password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->hasPassword())->toBeTrue();
});

it('shows connected accounts in settings', function () {
    $user = User::factory()->create();
    SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g', 'email' => 'me@gmail.com']);

    $this->actingAs($user)
        ->get(route('connected-accounts.edit'))
        ->assertInertia(fn ($page) => $page
            ->component('settings/connected-accounts')
            ->where('providers.0.linked', true)
            ->where('providers.0.email', 'me@gmail.com')
            ->where('providers.1.linked', false));
});
