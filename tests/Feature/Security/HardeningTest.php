<?php

use App\Models\User;
use App\Support\ProductionCheck;
use Illuminate\Support\Facades\Artisan;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

/**
 * A user with two-factor sign-in turned on, and their secret.
 *
 * @return array{0: User, 1: string}
 */
function twoFactorUser(): array
{
    $secret = app(Google2FA::class)->generateSecretKey();
    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['recovery-one', 'recovery-two'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return [$user, $secret];
}

function tokenRequest(User $user, array $extra = []): array
{
    return ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 9', ...$extra];
}

// H1: two-factor sign-in on the mobile token.

it('asks for the two-factor code before giving a token', function () {
    [$user] = twoFactorUser();

    $this->postJson(route('api.v1.auth.token.store'), tokenRequest($user))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');

    expect($user->tokens()->count())->toBe(0);
});

it('gives a token with a correct code and refuses a wrong one', function () {
    [$user, $secret] = twoFactorUser();

    $this->postJson(route('api.v1.auth.token.store'), tokenRequest($user, ['code' => '000000']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');

    $this->postJson(route('api.v1.auth.token.store'), tokenRequest($user, ['code' => app(Google2FA::class)->getCurrentOtp($secret)]))
        ->assertCreated()
        ->assertJsonStructure(['token', 'expires_at', 'user']);
});

it('takes a recovery code once', function () {
    [$user] = twoFactorUser();

    $this->postJson(route('api.v1.auth.token.store'), tokenRequest($user, ['recovery_code' => 'recovery-one']))
        ->assertCreated();

    $this->postJson(route('api.v1.auth.token.store'), tokenRequest($user, ['recovery_code' => 'recovery-one']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('recovery_code');
});

it('gives no token to an unverified email', function () {
    $user = User::factory()->unverified()->create();

    $this->postJson(route('api.v1.auth.token.store'), tokenRequest($user))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('slows down guessing per email', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $ignored) {
        $this->postJson(route('api.v1.auth.token.store'), tokenRequest($user, ['password' => 'wrong']))->assertUnprocessable();
    }

    $this->postJson(route('api.v1.auth.token.store'), tokenRequest($user))->assertTooManyRequests();
});

// H2: tokens expire, and can be signed out from Settings > Devices.

it('gives tokens an end date and drops them after it', function () {
    $user = User::factory()->create();

    $token = $this->postJson(route('api.v1.auth.token.store'), tokenRequest($user))->json('token');
    $this->withToken($token)->getJson(route('api.v1.me.show'))->assertOk();

    $this->travel(61)->days();
    app('auth')->forgetGuards();

    $this->withToken($token)->getJson(route('api.v1.me.show'))->assertUnauthorized();
});

it('lists devices and signs them out', function () {
    $user = User::factory()->create();
    $phone = $user->createToken('Pixel 9');
    $user->createToken('iPad');

    $this->actingAs($user)
        ->get(route('devices.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/devices')->has('devices', 2));

    $this->actingAs($user)->delete(route('devices.destroy', $phone->accessToken->id))->assertRedirect();
    expect($user->tokens()->pluck('name')->all())->toBe(['iPad']);

    $this->actingAs($user)->delete(route('devices.destroy-all'))->assertRedirect();
    expect($user->tokens()->count())->toBe(0);
});

it('does not sign out someone else’s device', function () {
    $user = User::factory()->create();
    $theirs = User::factory()->create()->createToken('Their phone');

    $this->actingAs($user)->delete(route('devices.destroy', $theirs->accessToken->id))->assertNotFound();
});

it('lists and revokes devices over the API', function () {
    $user = User::factory()->create();
    $current = $user->createToken('Pixel 9');
    $other = $user->createToken('iPad');

    $this->withToken($current->plainTextToken)
        ->getJson(route('api.v1.me.devices.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonFragment(['name' => 'Pixel 9', 'current' => true]);

    $this->withToken($current->plainTextToken)
        ->deleteJson(route('api.v1.me.devices.destroy', $other->accessToken->id))
        ->assertNoContent();

    expect($user->tokens()->count())->toBe(1);
});

// H3: security headers.

it('sends security headers and a content security policy on pages', function () {
    $response = $this->get('/');

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Permissions-Policy');

    $csp = (string) $response->headers->get('Content-Security-Policy');
    expect($csp)->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'self'")
        ->toContain("object-src 'none'")
        ->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9]+'/");

    // The inline theme script carries the same nonce.
    preg_match("/'nonce-([A-Za-z0-9]+)'/", $csp, $m);
    expect($response->getContent())->toContain('nonce="'.$m[1].'"');
});

it('sends HSTS only over HTTPS', function () {
    $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
});

it('adds headers to API answers too, without a page policy', function () {
    $this->getJson('/api/v1/ping')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeaderMissing('Content-Security-Policy');
});

// H4: production settings check.

it('fails the production check with development settings', function () {
    config(['app.env' => 'local', 'app.debug' => true, 'session.secure' => false, 'mail.default' => 'log']);

    $result = app(ProductionCheck::class)->run();

    expect($result['errors'])->not->toBeEmpty();
    expect(Artisan::call('taskora:prod-check'))->toBe(1);
});

it('passes the production check with safe settings', function () {
    config([
        'app.env' => 'production',
        'app.debug' => false,
        'app.url' => 'https://taskora.example.com',
        'session.secure' => true,
        'session.http_only' => true,
        'logging.default' => 'single',
        'logging.channels.single.level' => 'warning',
        'mail.default' => 'smtp',
        'cache.default' => 'database',
        'sanctum.expiration' => 86400,
    ]);

    expect(app(ProductionCheck::class)->run()['errors'])->toBe([]);
    expect(Artisan::call('taskora:prod-check'))->toBe(0);
});
