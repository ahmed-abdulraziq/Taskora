<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

it('lists the user’s companies with their role', function () {
    [$user, $company] = memberOf(role: CompanyRole::Manager);
    memberOf();

    $this->actingAs($user, 'sanctum')
        ->getJson(route('api.v1.companies.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', $company->slug)
        ->assertJsonPath('data.0.role', 'manager');
});

it('creates a company from the app', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson(route('api.v1.companies.store'), ['name' => 'Nile Apps'])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'nile-apps')
        ->assertJsonPath('data.role', 'owner');
});

it('works inside the company named in X-Company', function () {
    Notification::fake();
    [$user, $company] = memberOf();

    $this->actingAs($user, 'sanctum')
        ->withHeader('X-Company', $company->slug)
        ->getJson(route('api.v1.members.index'))
        ->assertOk()
        ->assertJsonPath('data.0.user.email', $user->email);

    $this->actingAs($user, 'sanctum')
        ->withHeader('X-Company', $company->slug)
        ->postJson(route('api.v1.invitations.store'), ['email' => 'dev@example.com', 'role' => 'member'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'dev@example.com');
});

it('needs the X-Company header for company endpoints', function () {
    [$user] = memberOf();

    $this->actingAs($user, 'sanctum')->getJson(route('api.v1.members.index'))->assertNotFound();
});

it('answers permission errors in the requested language', function () {
    [$user, $company] = memberOf(role: CompanyRole::Member);

    $this->actingAs($user, 'sanctum')
        ->withHeaders(['X-Company' => $company->slug, 'Accept-Language' => 'en'])
        ->postJson(route('api.v1.invitations.store'), ['email' => 'x@example.com', 'role' => 'guest'])
        ->assertForbidden();

    $this->actingAs($user, 'sanctum')
        ->withHeaders(['X-Company' => $company->slug, 'Accept-Language' => 'en'])
        ->postJson(route('api.v1.companies.store'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});
