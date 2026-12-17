<?php

use App\Models\User;

it('answers the ping', function () {
    $this->getJson('/api/v1/ping')
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'version' => 'v1']);
});

it('issues a token for valid credentials', function () {
    $user = User::factory()->create();

    $response = $this->postJson(route('api.v1.auth.token.store'), [
        'email' => $user->email,
        'password' => 'password',
        'device_name' => 'Pixel 9',
    ]);

    $response->assertCreated()
        ->assertJsonPath('user.email', $user->email)
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'locale', 'direction']]);

    expect($user->tokens()->count())->toBe(1);

    $this->withToken($response->json('token'))
        ->getJson(route('api.v1.me.show'))
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

it('refuses wrong credentials with a translated message', function () {
    $user = User::factory()->create();

    $this->withHeader('Accept-Language', 'ar')
        ->postJson(route('api.v1.auth.token.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
            'device_name' => 'Pixel 9',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'بيانات الدخول غير مطابقة لسجلاتنا.');
});

it('revokes the current token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('Pixel 9')->plainTextToken;

    $this->withToken($token)
        ->deleteJson(route('api.v1.auth.token.destroy'))
        ->assertNoContent();

    expect($user->tokens()->count())->toBe(0);
});

it('requires a token for the user endpoints', function () {
    $this->getJson(route('api.v1.me.show'))->assertUnauthorized();
});
