<?php

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\Membership;
use App\Models\User;

function membership($company, $user): Membership
{
    return $company->memberships()->where('user_id', $user->id)->firstOrFail();
}

it('gives each role the right permissions', function () {
    expect(CompanyRole::Owner->can(CompanyPermission::DeleteCompany))->toBeTrue()
        ->and(CompanyRole::Admin->can(CompanyPermission::DeleteCompany))->toBeFalse()
        ->and(CompanyRole::Admin->can(CompanyPermission::ManageMembers))->toBeTrue()
        ->and(CompanyRole::Manager->can(CompanyPermission::InviteMembers))->toBeTrue()
        ->and(CompanyRole::Manager->can(CompanyPermission::ManageMembers))->toBeFalse()
        ->and(CompanyRole::Member->can(CompanyPermission::InviteMembers))->toBeFalse()
        ->and(CompanyRole::Member->can(CompanyPermission::CreateProjects))->toBeFalse()
        ->and(CompanyRole::Guest->permissions())->toBe([]);

    expect(ProjectRole::Viewer->canEdit())->toBeFalse()
        ->and(ProjectRole::Member->canEdit())->toBeTrue()
        ->and(ProjectRole::Lead->canManage())->toBeTrue();
});

it('hides the member list from guests', function () {
    [$guest, $company] = memberOf(role: CompanyRole::Guest);

    $this->actingAs($guest)->get(route('members.index', $company))->assertForbidden();
});

it('does not let members invite or manage anyone', function () {
    [$member, $company] = memberOf(role: CompanyRole::Member);
    [$other] = memberOf($company, CompanyRole::Guest);

    $this->actingAs($member)
        ->post(route('invitations.store', $company), ['email' => 'new@example.com', 'role' => 'member'])
        ->assertForbidden();
    $this->actingAs($member)
        ->patch(route('members.update', [$company, membership($company, $other)]), ['role' => 'member'])
        ->assertForbidden();
    $this->actingAs($member)
        ->delete(route('members.destroy', [$company, membership($company, $other)]))
        ->assertForbidden();
});

it('lets managers invite members and guests but not admins', function () {
    [$manager, $company] = memberOf(role: CompanyRole::Manager);

    $this->actingAs($manager)
        ->post(route('invitations.store', $company), ['email' => 'dev@example.com', 'role' => 'member'])
        ->assertSessionHasNoErrors();
    $this->actingAs($manager)
        ->post(route('invitations.store', $company), ['email' => 'boss@example.com', 'role' => 'admin'])
        ->assertSessionHasErrors('role');
});

it('lets admins change roles below their own, never the owner’s', function () {
    [$admin, $company] = memberOf(role: CompanyRole::Admin);
    [$member] = memberOf($company, CompanyRole::Member);
    $owner = $company->memberships()->create(['user_id' => User::factory()->create()->id, 'role' => 'owner', 'status' => 'active']);

    $this->actingAs($admin)
        ->patch(route('members.update', [$company, membership($company, $member)]), ['role' => 'manager'])
        ->assertSessionHasNoErrors();
    expect(membership($company, $member)->role)->toBe(CompanyRole::Manager);

    $this->actingAs($admin)
        ->patch(route('members.update', [$company, $owner]), ['role' => 'member'])
        ->assertSessionHasErrors('role');
    $this->actingAs($admin)
        ->delete(route('members.destroy', [$company, $owner]))
        ->assertSessionHasErrors('member');
    $this->actingAs($admin)
        ->patch(route('members.update', [$company, membership($company, $member)]), ['role' => 'owner'])
        ->assertSessionHasErrors('role');

    expect($owner->fresh()->role)->toBe(CompanyRole::Owner);
});

it('does not let the last owner leave', function () {
    [$owner, $company] = memberOf();

    $this->actingAs($owner)
        ->delete(route('members.destroy', [$company, membership($company, $owner)]))
        ->assertSessionHasErrors('member');

    expect($company->ownerCount())->toBe(1);
});

it('lets a member leave the company', function () {
    [, $company] = memberOf();
    [$member] = memberOf($company, CompanyRole::Member);

    $this->actingAs($member)
        ->delete(route('members.destroy', [$company, membership($company, $member)]))
        ->assertRedirect(route('dashboard'));

    expect($company->membershipFor($member))->toBeNull();
});

it('transfers ownership, and the old owner becomes admin', function () {
    [$owner, $company] = memberOf();
    [$admin] = memberOf($company, CompanyRole::Admin);

    $this->actingAs($owner)
        ->post(route('members.transfer', [$company, membership($company, $admin)]))
        ->assertSessionHasNoErrors();

    expect(membership($company, $admin)->role)->toBe(CompanyRole::Owner)
        ->and(membership($company, $owner)->role)->toBe(CompanyRole::Admin);
});

it('stops reporting-line loops and self-management', function () {
    [$owner, $company] = memberOf();
    [$a] = memberOf($company, CompanyRole::Member);
    [$b] = memberOf($company, CompanyRole::Member);

    $this->actingAs($owner)->patch(route('members.update', [$company, membership($company, $a)]), ['manager_id' => $a->id])
        ->assertSessionHasErrors('manager_id');

    $this->actingAs($owner)->patch(route('members.update', [$company, membership($company, $b)]), ['manager_id' => $a->id])
        ->assertSessionHasNoErrors();
    $this->actingAs($owner)->patch(route('members.update', [$company, membership($company, $a)]), ['manager_id' => $b->id])
        ->assertSessionHasErrors('manager_id');
});

it('shares the user’s role and permissions with the page', function () {
    [$manager, $company] = memberOf(role: CompanyRole::Manager);

    $this->actingAs($manager)
        ->get(route('members.index', $company))
        ->assertInertia(fn ($page) => $page
            ->component('companies/members')
            ->where('currentCompany.role', 'manager')
            ->where('assignableRoles', ['member', 'guest'])
            ->where('can.manage', false)
            ->where('can.invite', true));
});
