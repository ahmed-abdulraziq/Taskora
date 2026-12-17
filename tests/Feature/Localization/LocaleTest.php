<?php

use App\Domain\Shared\Enums\Locale;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('defaults to Arabic and right-to-left', function () {
    // A browser language Taskora doesn't offer falls back to the default.
    $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9')
        ->get(route('home'))
        ->assertOk()
        ->assertSee('lang="ar"', false)
        ->assertSee('dir="rtl"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'ar')
            ->where('direction', 'rtl')
            ->where('locales', ['ar', 'en']));
});

it('follows the browser language when nothing was chosen', function () {
    $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
        ->get(route('home'))
        ->assertSee('dir="ltr"', false)
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
});

it('lets a guest switch language with a cookie', function () {
    $this->from(route('home'))
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect(route('home'))
        ->assertCookie('locale', 'en', encrypted: false);

    $this->withUnencryptedCookie('locale', 'en')
        ->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'en')
            ->where('direction', 'ltr'));
});

it('saves the language on the signed-in user', function () {
    $user = User::factory()->create(['locale' => null]);

    $this->actingAs($user)
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect();

    expect($user->fresh()->locale)->toBe('en');

    $this->actingAs($user->fresh())
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
});

it('prefers the saved language over the browser language', function () {
    $user = User::factory()->create(['locale' => 'ar']);

    $this->actingAs($user)
        ->withHeader('Accept-Language', 'en')
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'ar'));
});

it('rejects languages Taskora does not support', function () {
    $this->post(route('locale.update'), ['locale' => 'fr'])
        ->assertSessionHasErrors('locale');
});

it('translates validation messages into Arabic', function () {
    app()->setLocale('ar');

    expect(__('validation.required', ['attribute' => __('validation.attributes.email')]))
        ->toBe('البريد الإلكتروني مطلوب.');
});

it('knows the direction of every locale', function () {
    expect(Locale::Arabic->direction())->toBe('rtl')
        ->and(Locale::English->direction())->toBe('ltr')
        ->and(Locale::codes())->toBe(['ar', 'en']);
});
