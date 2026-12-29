<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\JoinRequest;
use App\Domain\Companies\Notifications\JoinApproved;
use App\Domain\Companies\Notifications\JoinRequested;
use App\Domain\Companies\Support\DnsTxtLookup;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

/*
| T-119: a company verifies its email domain with a DNS TXT record; people
| on that domain then join by themselves or ask to.
| T-121: a company can require Google or Microsoft sign-in, and two-factor
| for password sign-ins.
*/

beforeEach(function () {
    Notification::fake();
    // DNS answers the test controls: domain => TXT records.
    $this->dns = new class extends DnsTxtLookup
    {
        /** @var array<string, list<string>> */
        public array $records = [];

        public function records(string $domain): array
        {
            return $this->records[$domain] ?? [];
        }
    };
    app()->instance(DnsTxtLookup::class, $this->dns);

    [$this->owner, $this->company] = memberOf();
    $this->company->forceFill(['domain' => 'acme.test'])->save();
    $this->admin = joinCompany(User::factory()->create(['email' => 'adel@acme.test']), $this->company, CompanyRole::Admin);
});

function verifyAcme(): void
{
    $page = test()->actingAs(test()->owner)->get(route('company.security.edit', test()->company))->assertOk();
    $record = $page->viewData('page')['props']['security']['record'];
    test()->dns->records['acme.test'] = ['v=spf1 -all', $record];

    test()->actingAs(test()->owner)->post(route('company.security.verify', test()->company))->assertSessionHasNoErrors();
}

function newcomer(string $email = 'nora@acme.test'): User
{
    return User::factory()->unverified()->create(['email' => $email, 'name' => 'Nora New']);
}

function verifyEmail(User $user): void
{
    test()->actingAs($user)->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id, 'hash' => sha1($user->email),
    ]))->assertRedirect();
}

it('verifies a domain from its TXT record, once, and never a public one', function () {
    $this->actingAs($this->owner)->post(route('company.security.verify', $this->company))
        ->assertSessionHasErrors('domain');
    expect($this->company->fresh()->verified_domain)->toBeNull();

    verifyAcme();

    $company = $this->company->fresh();
    expect($company->verified_domain)->toBe('acme.test')
        ->and($company->domain_verified_at)->not->toBeNull()
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'company.domain_verified')->exists())->toBeTrue();

    // Another company can't verify the same domain, even with its own record.
    [$rival, $other] = memberOf();
    $other->forceFill(['domain' => 'acme.test'])->save();
    $page = $this->actingAs($rival)->get(route('company.security.edit', $other));
    $this->dns->records['acme.test'][] = $page->viewData('page')['props']['security']['record'];
    $this->actingAs($rival)->post(route('company.security.verify', $other))->assertSessionHasErrors('domain');

    // gmail.com is anyone's.
    $other->forceFill(['domain' => 'gmail.com'])->save();
    $this->actingAs($rival)->get(route('company.security.edit', $other))
        ->assertInertia(fn (Assert $page) => $page->where('security.public_domain', true)->where('security.record', null));
    $this->actingAs($rival)->post(route('company.security.verify', $other))->assertSessionHasErrors('domain');

    // Members can't see or change any of it; changing the domain undoes the check.
    $member = joinCompany(User::factory()->create(), $this->company);
    $this->actingAs($member)->get(route('company.security.edit', $this->company))->assertForbidden();
    $this->actingAs($this->owner)->post(route('company.update', $this->company), ['name' => $this->company->name, 'domain' => 'acme2.test', 'timezone' => 'UTC', 'locale' => 'en'])->assertSessionHasNoErrors();
    expect($this->company->fresh()->verified_domain)->toBeNull();
});

it('lets people on the verified domain join as Members by themselves', function () {
    verifyAcme();
    $this->actingAs($this->owner)->put(route('company.security.update', $this->company), [
        'join_policy' => 'auto', 'sso_provider' => null, 'two_factor_required' => false,
    ])->assertSessionHasNoErrors();

    $nora = newcomer();
    $outsider = newcomer('omar@elsewhere.test');
    verifyEmail($nora);
    verifyEmail($outsider);

    $membership = $this->company->membershipFor($nora);
    expect($membership?->role)->toBe(CompanyRole::Member)
        ->and($membership?->status)->toBe(MemberStatus::Active)
        ->and($nora->fresh()->current_company_id)->toBe($this->company->id)
        ->and($this->company->membershipFor($outsider))->toBeNull();

    // Someone who signed up before can join from the onboarding page;
    // the company isn't offered to anyone else.
    $early = User::factory()->create(['email' => 'early@acme.test']);
    $this->actingAs($early)->get(route('onboarding'))
        ->assertInertia(fn (Assert $page) => $page->where('domainCompanies.0.slug', $this->company->slug)->where('domainCompanies.0.policy', 'auto'));
    $this->actingAs($early)->post(route('companies.join', $this->company->slug))->assertRedirect(route('company.dashboard', $this->company));
    expect($this->company->membershipFor($early))->not->toBeNull();

    $this->actingAs($outsider)->get(route('onboarding'))->assertInertia(fn (Assert $page) => $page->where('domainCompanies', []));
    $this->actingAs($outsider)->post(route('companies.join', $this->company->slug))->assertNotFound();
});

it('sends a request that an Admin approves or rejects', function () {
    verifyAcme();
    $this->actingAs($this->owner)->put(route('company.security.update', $this->company), [
        'join_policy' => 'request', 'sso_provider' => null, 'two_factor_required' => false,
    ])->assertSessionHasNoErrors();

    $nora = newcomer();
    verifyEmail($nora);

    expect($this->company->membershipFor($nora))->toBeNull();
    Notification::assertSentTo([$this->owner, $this->admin], JoinRequested::class);
    $request = JoinRequest::withoutGlobalScopes()->where('user_id', $nora->id)->firstOrFail();

    // Asking again doesn't flood anyone.
    $this->actingAs($nora)->post(route('companies.join', $this->company->slug))->assertInertiaFlash('toast');
    expect(JoinRequest::withoutGlobalScopes()->count())->toBe(1);
    $this->actingAs($nora)->get(route('onboarding'))->assertInertia(fn (Assert $page) => $page->where('domainCompanies.0.requested', true));

    // Members can't answer it.
    $member = joinCompany(User::factory()->create(), $this->company);
    $this->actingAs($member)->post(route('join-requests.approve', [$this->company, $request]))->assertForbidden();

    $this->actingAs($this->admin)->get(route('members.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page->where('joinRequests.0.email', 'nora@acme.test'));
    $this->actingAs($this->admin)->post(route('join-requests.approve', [$this->company, $request]))->assertSessionHasNoErrors();

    expect($this->company->membershipFor($nora)?->status)->toBe(MemberStatus::Active)
        ->and($request->fresh()->status)->toBe('approved');
    Notification::assertSentTo($nora, JoinApproved::class);

    $this->actingAs($this->admin)->post(route('join-requests.reject', [$this->company, $request]))->assertSessionHasErrors('join_request');

    $omar = newcomer('omar@acme.test');
    verifyEmail($omar);
    $second = JoinRequest::withoutGlobalScopes()->where('user_id', $omar->id)->firstOrFail();
    $this->actingAs($this->admin)->post(route('join-requests.reject', [$this->company, $second]))->assertSessionHasNoErrors();
    expect($this->company->membershipFor($omar))->toBeNull()->and($second->fresh()->status)->toBe('rejected');
});

it('requires the company provider for everyone but guests from outside', function () {
    config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
    verifyAcme();

    // The admin's own Google account must be linked first.
    $this->actingAs($this->owner)->put(route('company.security.update', $this->company), [
        'join_policy' => 'off', 'sso_provider' => 'google', 'two_factor_required' => false,
    ])->assertSessionHasErrors('sso_provider');
    $this->owner->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'g-1', 'email' => $this->owner->email]);
    $this->actingAs($this->owner)->put(route('company.security.update', $this->company), [
        'join_policy' => 'off', 'sso_provider' => 'google', 'two_factor_required' => false,
    ])->assertSessionHasNoErrors();

    $member = joinCompany(User::factory()->create(['email' => 'mona@acme.test']), $this->company);
    $guest = joinCompany(User::factory()->create(['email' => 'client@outside.test']), $this->company, CompanyRole::Guest);

    $this->actingAs($member)->get(route('company.dashboard', $this->company))
        ->assertRedirect(route('company.sign-in-rules', $this->company));
    $this->actingAs($member)->get(route('company.sign-in-rules', $this->company))
        ->assertInertia(fn (Assert $page) => $page->component('companies/sign-in-rules')->where('rule', 'sso')->where('provider', 'Google'));
    $this->actingAs($member)->withSession(['auth_via' => 'google'])->get(route('company.dashboard', $this->company))->assertOk();
    $this->actingAs($guest)->get(route('company.dashboard', $this->company))->assertOk();

    // Signing in with Google from the page signs out first, then comes back.
    $this->actingAs($member)->post(route('company.sign-in-rules.provider', $this->company))
        ->assertRedirect(route('social.redirect', 'google'));
    $this->assertGuest('web');

    // Through the API, a token made with a password gets a 403 with a code.
    $this->actingAs($member, 'sanctum')->getJson('/api/v1/projects', companyHeaders($this->company))
        ->assertForbidden()->assertJsonPath('code', 'sso_required');
});

it('requires two-factor for password sign-ins and remembers how people signed in', function () {
    // Joining by domain needs a verified domain; the admin turns two-factor on for themselves first.
    $this->actingAs($this->owner)->put(route('company.security.update', $this->company), [
        'join_policy' => 'auto', 'sso_provider' => null, 'two_factor_required' => false,
    ])->assertSessionHasErrors('join_policy');
    $this->actingAs($this->owner)->put(route('company.security.update', $this->company), [
        'join_policy' => 'off', 'sso_provider' => null, 'two_factor_required' => true,
    ])->assertSessionHasErrors('two_factor_required');
    $this->owner->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($this->owner)->put(route('company.security.update', $this->company), [
        'join_policy' => 'off', 'sso_provider' => null, 'two_factor_required' => true,
    ])->assertSessionHasNoErrors();

    $member = joinCompany(User::factory()->create(['password' => 'Correct-Horse-Battery-9']), $this->company);

    auth()->guard('web')->logout();
    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'Correct-Horse-Battery-9']);
    $this->assertAuthenticatedAs($member);
    expect(session('auth_via'))->toBe('password')->and($member->fresh()->last_sign_in_via)->toBe('password');

    $this->get(route('company.dashboard', $this->company))->assertRedirect(route('company.sign-in-rules', $this->company));
    $this->get(route('company.sign-in-rules', $this->company))
        ->assertInertia(fn (Assert $page) => $page->where('rule', 'two_factor'));

    $member->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($member->fresh())->get(route('company.dashboard', $this->company))->assertOk();
    $this->get(route('company.sign-in-rules', $this->company))->assertRedirect(route('company.dashboard', $this->company));

    // Someone who came in with Google isn't asked for two-factor.
    $social = joinCompany(User::factory()->create(), $this->company);
    $this->actingAs($social)->withSession(['auth_via' => 'google'])->get(route('company.dashboard', $this->company))->assertOk();

    expect(AuditLog::withoutGlobalScopes()->where('action', 'company.sign_in_rules')->count())->toBe(1);
});

it('signs a Google user straight into a company that requires Google and lets their domain in', function () {
    config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
    verifyAcme();
    $this->owner->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'g-1', 'email' => $this->owner->email]);
    $this->actingAs($this->owner)->put(route('company.security.update', $this->company), [
        'join_policy' => 'auto', 'sso_provider' => 'google', 'two_factor_required' => false,
    ])->assertSessionHasNoErrors();
    auth()->guard('web')->logout();

    $remote = (new SocialiteUser)->setRaw(['email_verified' => true])->map([
        'id' => 'g-77', 'name' => 'Salma Sso', 'email' => 'salma@acme.test', 'avatar' => null,
    ]);
    $driver = Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('user')->andReturn($remote);
    Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

    $this->get(route('social.callback', 'google'))->assertRedirect(route('dashboard'));

    $salma = User::query()->where('email', 'salma@acme.test')->sole();
    expect($this->company->membershipFor($salma)?->status)->toBe(MemberStatus::Active)
        ->and($salma->last_sign_in_via)->toBe('google')
        ->and(session('auth_via'))->toBe('google');
    $this->get(route('company.dashboard', $this->company))->assertOk();
});
