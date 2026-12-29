<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Identity\Models\SocialAccount;
use App\Domain\Identity\Support\IdTokens;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;

/*
| T-106 / T-702: the mobile app signs in with the ID token from Google's
| or Microsoft's own sign-in. The token must be signed by the provider,
| fresh, and meant for one of Taskora's client IDs.
*/

beforeEach(function () {
    config([
        'services.google.client_id' => 'web-client.apps.googleusercontent.com',
        'services.google.client_secret' => 'secret',
        'services.google.mobile_client_ids' => 'ios-client.apps.googleusercontent.com, android-client.apps.googleusercontent.com',
        'services.microsoft.client_id' => 'ms-web-client',
        'services.microsoft.client_secret' => 'secret',
        'services.microsoft.tenant' => 'common',
    ]);

    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $this->privateKey);
    $rsa = openssl_pkey_get_details($key)['rsa'];
    $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    $jwks = ['keys' => [['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'k1', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])]]];

    Http::preventStrayRequests();
    Http::fake([
        IdTokens::KEYS['google'] => Http::response($jwks),
        IdTokens::KEYS['microsoft'] => Http::response($jwks),
    ]);
});

function googleIdToken(array $claims = []): string
{
    return JWT::encode([
        'iss' => 'https://accounts.google.com',
        'aud' => 'ios-client.apps.googleusercontent.com',
        'sub' => 'google-123',
        'email' => 'nour@example.com',
        'email_verified' => true,
        'name' => 'Nour',
        'iat' => now()->getTimestamp(),
        'exp' => now()->addHour()->getTimestamp(),
        ...$claims,
    ], test()->privateKey, 'RS256', 'k1');
}

it('signs in with a Google ID token, making the account like the web does', function () {
    $response = $this->postJson('/api/v1/auth/google', ['id_token' => googleIdToken(), 'device_name' => 'Pixel'])
        ->assertCreated()
        ->assertJsonPath('user.email', 'nour@example.com');

    $user = User::query()->where('email', 'nour@example.com')->firstOrFail();
    expect($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->last_sign_in_via)->toBe('google')
        ->and(SocialAccount::query()->where('provider', 'google')->value('provider_user_id'))->toBe('google-123')
        ->and($user->tokens()->first()->abilities)->toBe(['*', 'via:google']);

    $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk();

    // The same account next time, from the web client ID too.
    $this->postJson('/api/v1/auth/google', ['id_token' => googleIdToken(['aud' => 'web-client.apps.googleusercontent.com']), 'device_name' => 'iPad'])->assertCreated();
    expect(User::query()->count())->toBe(1);
});

it('refuses tokens that aren’t Taskora’s, are stale or are forged', function () {
    openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $forger);

    $bad = [
        googleIdToken(['aud' => 'someone-else.apps.googleusercontent.com']),
        googleIdToken(['iss' => 'https://evil.example.com']),
        googleIdToken(['exp' => now()->subMinutes(5)->getTimestamp()]),
        // Signed with someone else's key under the provider's key ID.
        JWT::encode(['iss' => 'https://accounts.google.com', 'aud' => 'ios-client.apps.googleusercontent.com', 'sub' => 'x', 'exp' => now()->addHour()->getTimestamp()], $forger, 'RS256', 'k1'),
        'not-a-token',
    ];

    foreach ($bad as $token) {
        $this->postJson('/api/v1/auth/google', ['id_token' => $token, 'device_name' => 'Pixel'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_token');
    }

    expect(User::query()->count())->toBe(0);
});

it('asks for the second factor when the account has it on', function () {
    $user = User::factory()->withTwoFactor()->create(['email' => 'nour@example.com']);

    $this->postJson('/api/v1/auth/google', ['id_token' => googleIdToken(), 'device_name' => 'Pixel'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
    expect($user->tokens()->count())->toBe(0);
});

it('signs in with a Microsoft ID token and meets a company’s Microsoft rule', function () {
    $tenant = '9188040d-6c67-4c5b-b112-36a304b66dad';
    $token = JWT::encode([
        'iss' => "https://login.microsoftonline.com/{$tenant}/v2.0",
        'tid' => $tenant,
        'aud' => 'ms-web-client',
        'oid' => 'ms-oid-1',
        'sub' => 'pairwise',
        'preferred_username' => 'sara@contoso.com',
        'name' => 'Sara',
        'iat' => now()->getTimestamp(),
        'exp' => now()->addHour()->getTimestamp(),
    ], $this->privateKey, 'RS256', 'k1');

    // A Microsoft email isn't trusted to take over an account, so the
    // person already has this one linked.
    $user = User::factory()->create(['email' => 'sara@contoso.com']);
    SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'microsoft', 'provider_user_id' => 'ms-oid-1', 'email' => 'sara@contoso.com']);
    [, $company] = memberOf();
    joinCompany($user, $company, CompanyRole::Member);
    $company->forceFill(['sso_provider' => 'microsoft'])->save();

    $microsoft = $this->postJson('/api/v1/auth/microsoft', ['id_token' => $token, 'device_name' => 'iPhone'])->assertCreated()->json('token');
    $password = $user->createToken('laptop')->plainTextToken;

    $this->withToken($microsoft)->withHeader('X-Company', $company->slug)->getJson('/api/v1/company')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($password)->withHeader('X-Company', $company->slug)->getJson('/api/v1/company')
        ->assertForbidden()->assertJsonPath('code', 'sso_required');
});

it('is off until the provider has a client ID', function () {
    config(['services.google.client_id' => null, 'services.google.mobile_client_ids' => null]);

    $this->postJson('/api/v1/auth/google', ['id_token' => googleIdToken(), 'device_name' => 'Pixel'])->assertNotFound();
    $this->postJson('/api/v1/auth/github', ['id_token' => 'x', 'device_name' => 'Pixel'])->assertNotFound();
});
