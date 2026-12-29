<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\CustomRole;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
| T-509: the company's own roles (a Member plus chosen permissions), the
| permissions table and the admin panel for Owners and Admins.
*/

beforeEach(function () {
    [$this->owner, $this->company] = memberOf();
    $this->manager = joinCompany(User::factory()->create(), $this->company, CompanyRole::Manager);
    $this->member = joinCompany(User::factory()->create(['name' => 'Amal Accountant']), $this->company);
});

function accountant(): CustomRole
{
    test()->actingAs(test()->owner)->post(route('roles.store', test()->company), [
        'name' => 'Accountant',
        'description' => 'Reports and time',
        'permissions' => ['reports.view', 'timesheets.manage'],
    ])->assertSessionHasNoErrors();

    return inCompany(test()->company, fn () => CustomRole::query()->where('name', 'Accountant')->firstOrFail());
}

it('adds roles with work permissions only, and unique names', function () {
    $role = accountant();

    expect($role->permissions)->toBe(['reports.view', 'timesheets.manage'])
        ->and($role->created_by)->toBe($this->owner->id);

    $this->actingAs($this->owner)->post(route('roles.store', $this->company), [
        'name' => 'accountant', 'permissions' => [],
    ])->assertSessionHasErrors('name');
    $this->actingAs($this->owner)->post(route('roles.store', $this->company), [
        'name' => 'Boss', 'permissions' => ['members.manage'],
    ])->assertSessionHasErrors('permissions.0');
    $this->actingAs($this->manager)->post(route('roles.store', $this->company), [
        'name' => 'Sneaky', 'permissions' => ['audit.view'],
    ])->assertForbidden();

    $this->actingAs($this->owner)->get(route('roles.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page->component('companies/roles')
            ->where('roles.0.name', 'Accountant')
            ->where('roles.0.members', 0)
            ->has('builtIn', 5)
            ->where('permissions.0.value', 'company.update')
            ->where('permissions.0.grantable', false));
    $this->actingAs($this->manager)->get(route('roles.index', $this->company))->assertForbidden();

    expect(AuditLog::withoutGlobalScopes()->where('action', 'role.created')->exists())->toBeTrue();
});

it('gives a member the role’s permissions on top of the Member role', function () {
    $role = accountant();
    $membership = $this->company->membershipFor($this->member);

    $this->actingAs($this->member)->get(route('reports.index', $this->company))->assertForbidden();

    // Only Owners and Admins hand roles out.
    $this->actingAs($this->manager)->patch(route('members.update', [$this->company, $membership]), ['custom_role_id' => $role->id])
        ->assertForbidden();
    $this->actingAs($this->owner)->patch(route('members.update', [$this->company, $membership]), ['custom_role_id' => $role->id])
        ->assertSessionHasNoErrors();

    expect($membership->fresh()->custom_role_id)->toBe($role->id)
        ->and($membership->fresh()->role)->toBe(CompanyRole::Member);
    $this->actingAs($this->member)->get(route('reports.index', $this->company))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('currentCompany.permissions', fn ($p) => collect($p)->contains('timesheets.manage')));
    $log = AuditLog::withoutGlobalScopes()->where('action', 'member.role_changed')->latest('id')->first();
    expect($log?->data)->toMatchArray(['from' => 'member', 'to' => 'Accountant']);

    // Editing the role changes what they may do at once.
    $this->actingAs($this->owner)->put(route('roles.update', [$this->company, $role]), [
        'name' => 'Accountant', 'permissions' => ['timesheets.manage'],
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->member)->get(route('reports.index', $this->company))->assertForbidden();

    // A custom role goes with the Member role only.
    $this->actingAs($this->owner)->patch(route('members.update', [$this->company, $membership]), ['role' => 'admin', 'custom_role_id' => $role->id])
        ->assertSessionHasErrors('role');
    $this->actingAs($this->owner)->patch(route('members.update', [$this->company, $membership]), ['role' => 'guest', 'custom_role_id' => null])
        ->assertSessionHasNoErrors();
    expect($membership->fresh()->custom_role_id)->toBeNull();

    // Another company's role can't be given.
    [$otherOwner, $other] = memberOf();
    $foreign = inCompany($other, fn () => CustomRole::query()->create(['name' => 'Elsewhere', 'permissions' => ['audit.view']]));
    $this->actingAs($this->owner)->patch(route('members.update', [$this->company, $membership]), ['custom_role_id' => $foreign->id])
        ->assertSessionHasErrors('role');
});

it('sends members back to the Member role when their role is deleted', function () {
    $role = accountant();
    $membership = $this->company->membershipFor($this->member);
    $this->actingAs($this->owner)->patch(route('members.update', [$this->company, $membership]), ['custom_role_id' => $role->id]);

    $this->actingAs($this->owner)->delete(route('roles.destroy', [$this->company, $role]))->assertSessionHasNoErrors();

    expect($membership->fresh()->custom_role_id)->toBeNull()
        ->and(inCompany($this->company, fn () => CustomRole::query()->count()))->toBe(0)
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'role.deleted')->value('data'))->toMatchArray(['name' => 'Accountant', 'members' => 1]);
});

it('shows the admin panel to Owners and Admins only', function () {
    accountant();
    $admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);

    $this->actingAs($admin)->get(route('company.admin', $this->company))
        ->assertInertia(fn (Assert $page) => $page->component('companies/admin')
            ->where('people.active', 4)
            ->where('roles.0.name', 'Accountant')
            ->where('security.join_policy', 'off')
            ->has('usage.members')
            ->where('recent.0.action', fn ($label) => is_string($label) && $label !== ''));

    $this->actingAs($this->manager)->get(route('company.admin', $this->company))->assertForbidden();
    $this->actingAs($this->member)->get(route('company.admin', $this->company))->assertForbidden();
});
