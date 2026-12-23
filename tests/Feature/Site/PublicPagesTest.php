<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

/*
| T-601: the landing page, with its description and both languages for
| search engines. T-602: the terms and privacy policy, accepted at sign-up.
*/

it('serves the landing page in both languages with its search engine tags', function () {
    $this->get('/?lang=en')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('welcome'))
        ->assertSee('<html lang="en" dir="ltr"', false)
        ->assertSee('<meta name="description" content="Run your company', false)
        ->assertSee('<link rel="canonical" href="'.url('/').'/?lang=en">', false)
        ->assertSee('<link rel="alternate" hreflang="ar" href="'.url('/').'/?lang=ar">', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/').'/">', false)
        ->assertSee('<title>Taskora: projects, tasks and time for your team, free</title>', false);

    $this->get('/?lang=ar')
        ->assertSee('<html lang="ar" dir="rtl"', false)
        ->assertSee('<link rel="canonical" href="'.url('/').'/?lang=ar">', false)
        ->assertSee('أدِر عمل شركتك من مكان واحد', false);
});

it('shows the terms and the privacy policy in each language', function () {
    config(['taskora.legal.contact' => 'legal@taskora.test']);

    $this->get('/terms?lang=en')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('legal/show')
            ->where('page', 'terms')
            ->where('html', fn (string $html) => str_contains($html, '<h1>Terms of Service</h1>')
                && str_contains($html, 'legal@taskora.test')
                && ! str_contains($html, '{contact}')));

    $this->get('/privacy?lang=ar')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('page', 'privacy')
            ->where('html', fn (string $html) => str_contains($html, '<h1>سياسة الخصوصية</h1>')));

    $this->get('/sitemap.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml')
        ->assertSee(url('/privacy').'?lang=ar', false);
});

it('asks for the terms at sign-up and records which version was accepted', function () {
    $data = ['name' => 'Nadia', 'email' => 'nadia@example.com', 'password' => 'password', 'password_confirmation' => 'password'];

    $this->post(route('register.store'), $data)->assertSessionHasErrors('terms');
    expect(User::query()->count())->toBe(0);

    $this->post(route('register.store'), [...$data, 'terms' => '1'])->assertSessionHasNoErrors();

    $user = User::query()->sole();
    expect($user->terms_accepted_at)->not->toBeNull()
        ->and($user->terms_version)->toBe(config('taskora.legal.version'));
});

it('records the terms for people who sign up with Google', function () {
    config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
    $remote = (new SocialiteUser)->setRaw(['email_verified' => true])->map([
        'id' => 'g-1', 'name' => 'Omar', 'email' => 'omar@example.com', 'avatar' => null,
    ]);
    $driver = Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('user')->andReturn($remote);
    Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

    $this->get(route('social.callback', 'google'))->assertRedirect();

    expect(User::query()->sole()->terms_version)->toBe(config('taskora.legal.version'));
});
