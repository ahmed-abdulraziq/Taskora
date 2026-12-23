<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

function registration(string $email, array $extra = []): array
{
    return ['name' => 'Test', 'email' => $email, 'password' => 'password', 'password_confirmation' => 'password', 'terms' => '1', ...$extra];
}

it('limits sign-ups from one address', function () {
    config(['taskora.rate_limits.register_per_minute' => 2]);

    foreach (['a', 'b'] as $n) {
        $this->post(route('register.store'), registration("$n@example.com"));
        auth()->logout();
    }

    $this->post(route('register.store'), registration('c@example.com'))->assertSessionHasErrors('email');
    expect(User::count())->toBe(2);
});

it('needs the CAPTCHA once Turnstile is set up', function () {
    config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret']);
    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()
        ->push(['success' => false])
        ->push(['success' => true]),
    ]);

    $this->post(route('register.store'), registration('a@example.com'))->assertSessionHasErrors('cf-turnstile-response');
    $this->post(route('register.store'), registration('a@example.com', ['cf-turnstile-response' => 'bad']))->assertSessionHasErrors('cf-turnstile-response');
    $this->post(route('register.store'), registration('a@example.com', ['cf-turnstile-response' => 'good']))->assertSessionHasNoErrors();

    $this->assertAuthenticated();
});

it('shares the Turnstile site key only when it is set up', function () {
    $this->get(route('register'))->assertInertia(fn ($page) => $page->where('turnstileSiteKey', null));

    config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret']);
    $this->get(route('register'))->assertInertia(fn ($page) => $page->where('turnstileSiteKey', 'site'));
});

it('temporarily locks out repeated wrong passwords', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $i) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
    }

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
    $this->assertGuest();
});
