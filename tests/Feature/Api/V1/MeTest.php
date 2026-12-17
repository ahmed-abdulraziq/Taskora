<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('returns the signed-in user', function () {
    $user = User::factory()->create(['locale' => 'en']);
    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.me.show'))
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.locale', 'en')
        ->assertJsonPath('data.direction', 'ltr')
        ->assertJsonMissingPath('data.password');
});

it('updates the language through the same action as the web app', function () {
    $user = User::factory()->create(['locale' => 'en']);
    Sanctum::actingAs($user);

    $this->patchJson(route('api.v1.me.locale.update'), ['locale' => 'ar'])
        ->assertOk()
        ->assertJsonPath('data.locale', 'ar')
        ->assertJsonPath('data.direction', 'rtl');

    expect($user->fresh()->locale)->toBe('ar');
});

it('validates the language', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->patchJson(route('api.v1.me.locale.update'), ['locale' => 'de'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('locale');
});
