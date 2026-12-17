<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('sends guests to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

it('sends a user without a company to onboarding', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding'));
});

it('opens the company the user last worked in', function () {
    [$user, $first] = memberOf();
    $second = Company::factory()->create();
    $second->memberships()->create(['user_id' => $user->id, 'role' => CompanyRole::Member, 'status' => 'active']);
    $user->forceFill(['current_company_id' => $second->id])->save();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('company.dashboard', $second));
});

it('shows the company dashboard to its members', function () {
    [$user, $company] = memberOf();

    $this->actingAs($user)
        ->get(route('company.dashboard', $company))
        ->assertOk();
});
