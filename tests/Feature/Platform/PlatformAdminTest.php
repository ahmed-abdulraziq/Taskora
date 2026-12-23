<?php

use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Platform\Models\PlatformAuditLog;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/*
| T-605: the platform admin panel. Super admins only, with two-factor
| sign-in and the password confirmed; every change is logged. T-604: an
| admin can raise one company's limits.
*/

function superAdmin(): User
{
    return User::factory()->create()->forceFill([
        'super_admin_at' => now(),
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt('[]'),
        'two_factor_confirmed_at' => now(),
    ]);
}

function asSuperAdmin(User $admin): TestCase
{
    $admin->save();

    return test()->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
}

it('is hidden from everyone but super admins, who need two-factor sign-in and their password', function () {
    [$owner] = memberOf();
    $admin = superAdmin();
    $admin->forceFill(['two_factor_confirmed_at' => null])->save();
    $this->actingAs($admin)->get(route('platform.overview'))->assertRedirect(route('security.edit'));

    $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($admin->fresh())->get(route('platform.overview'))->assertRedirect(route('password.confirm'));

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])->get(route('platform.overview'))->assertNotFound();

    asSuperAdmin($admin)->get(route('platform.overview'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/overview')
            ->where('metrics.companies', 1)
            ->where('metrics.people', 2));
});

it('is granted and taken away from the command line, and that is logged', function () {
    $user = User::factory()->create(['email' => 'ops@example.com']);

    $this->artisan('taskora:super-admin', ['email' => 'ops@example.com'])->assertSuccessful();
    expect($user->fresh()->isSuperAdmin())->toBeTrue();

    $this->artisan('taskora:super-admin', ['email' => 'ops@example.com', '--revoke' => true])->assertSuccessful();
    expect($user->fresh()->isSuperAdmin())->toBeFalse()
        ->and(PlatformAuditLog::query()->pluck('action')->all())->toBe(['admin.granted', 'admin.revoked']);

    $this->artisan('taskora:super-admin', ['email' => 'nobody@example.com'])->assertFailed();
});

it('lists companies and raises one company’s limits', function () {
    $admin = superAdmin();
    [$owner, $company] = memberOf();
    $company->forceFill(['name' => 'Nile Digital'])->save();
    memberOf();

    asSuperAdmin($admin)->get(route('platform.companies.index', ['q' => 'nile']))
        ->assertInertia(fn (Assert $page) => $page->component('platform/companies')
            ->has('companies', 1)
            ->where('companies.0.name', 'Nile Digital')
            ->where('companies.0.owner.email', $owner->email)
            ->where('companies.0.members', 1));

    asSuperAdmin($admin)->get(route('platform.companies.show', $company->id))
        ->assertInertia(fn (Assert $page) => $page->component('platform/company')
            ->where('usage.members.used', 1)
            ->where('plan.max_members', 50));

    asSuperAdmin($admin)->put(route('platform.companies.limits', $company->id), ['max_members' => 200, 'max_projects' => null, 'max_storage_mb' => 0])
        ->assertSessionHasErrors('max_storage_mb');
    asSuperAdmin($admin)->put(route('platform.companies.limits', $company->id), ['max_members' => 200, 'max_projects' => null])
        ->assertSessionHasNoErrors();

    expect(app(UsageLimits::class)->limitsFor($company->fresh())['max_members'])->toBe(200)
        ->and(PlatformAuditLog::query()->sole()->only(['action', 'subject_type', 'subject_id', 'data']))->toBe([
            'action' => 'company.limits', 'subject_type' => 'company', 'subject_id' => $company->id,
            'data' => ['from' => [], 'to' => ['max_members' => 200]],
        ]);

    asSuperAdmin($admin)->put(route('platform.companies.limits', $company->id), []);
    expect($company->fresh()->limit_overrides)->toBeNull();
});

it('suspends a company for everyone in it, with nothing deleted', function () {
    $admin = superAdmin();
    [$owner, $company] = memberOf();
    $member = joinCompany(User::factory()->create(), $company);

    asSuperAdmin($admin)->post(route('platform.companies.suspend', $company->id), ['reason' => ''])->assertSessionHasErrors('reason');
    asSuperAdmin($admin)->post(route('platform.companies.suspend', $company->id), ['reason' => 'Sending spam invitations'])
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)->get(route('company.dashboard', $company->slug))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('companies/suspended')->where('company', $company->name));
    $this->actingAs($member, 'sanctum')->getJson('/api/v1/projects', companyHeaders($company))->assertForbidden();

    asSuperAdmin($admin)->delete(route('platform.companies.restore', $company->id))->assertSessionHasNoErrors();
    $this->actingAs($owner)->get(route('company.dashboard', $company->slug))->assertOk();

    expect(PlatformAuditLog::query()->pluck('action')->all())->toBe(['company.suspended', 'company.restored'])
        ->and(PlatformAuditLog::query()->first()->data)->toBe(['reason' => 'Sending spam invitations']);
});

it('suspends an account: signed out everywhere and kept out until restored', function () {
    $admin = superAdmin();
    [$user, $company] = memberOf();
    $user->createToken('Pixel 9');

    asSuperAdmin($admin)->post(route('platform.users.suspend', $admin->id), ['reason' => 'Testing'])->assertSessionHasErrors('reason');
    asSuperAdmin($admin)->post(route('platform.users.suspend', $user->id), ['reason' => 'Abuse'])->assertSessionHasNoErrors();

    expect($user->fresh()->suspended_at)->not->toBeNull()
        ->and($user->tokens()->count())->toBe(0);

    $this->actingAs($user->fresh())->get(route('company.dashboard', $company->slug))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('platform.suspended_account')]);
    $this->assertGuest('web');
    $this->postJson(route('api.v1.auth.token.store'), ['email' => $user->email, 'password' => 'password', 'device_name' => 'Pixel 9'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');

    asSuperAdmin($admin)->get(route('platform.users.index', ['status' => 'suspended']))
        ->assertInertia(fn (Assert $page) => $page->component('platform/users')->has('users', 1)->where('users.0.id', $user->id));

    asSuperAdmin($admin)->delete(route('platform.users.restore', $user->id))->assertSessionHasNoErrors();
    $this->actingAs($user->fresh())->get(route('company.dashboard', $company->slug))->assertOk();

    asSuperAdmin($admin)->get(route('platform.log'))
        ->assertInertia(fn (Assert $page) => $page->component('platform/log')
            ->where('entries.0.action', 'user.restored')
            ->where('entries.1.action', 'user.suspended')
            ->where('entries.1.subject', $user->name.' <'.$user->email.'>'));
});

it('notes when people were last active, once an hour at most', function () {
    [$user, $company] = memberOf();

    $this->actingAs($user)->get(route('company.dashboard', $company->slug))->assertOk();
    $first = $user->fresh()->last_active_at;
    expect($first)->not->toBeNull();

    $this->travel(20)->minutes();
    $this->actingAs($user->fresh())->get(route('company.dashboard', $company->slug));
    expect($user->fresh()->last_active_at->equalTo($first))->toBeTrue();

    $this->travel(2)->hours();
    $this->actingAs($user->fresh())->get(route('company.dashboard', $company->slug));
    expect($user->fresh()->last_active_at->greaterThan($first))->toBeTrue();
});
