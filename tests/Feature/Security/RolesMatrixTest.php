<?php

use App\Domain\Companies\Enums\CompanyPermission as P;
use App\Domain\Companies\Enums\CompanyRole;

/*
| H6: who may do what. The first test pins the whole permission table, so
| any change to a role shows up here and has to be made on purpose. The
| others check that the pages behind those permissions agree.
*/

it('keeps the permission table as agreed', function () {
    $table = collect(CompanyRole::cases())->mapWithKeys(fn (CompanyRole $role) => [
        $role->value => collect($role->permissions())->map(fn (P $p) => $p->value)->sort()->values()->all(),
    ])->all();

    expect($table)->toBe([
        'owner' => collect(P::cases())->map(fn (P $p) => $p->value)->sort()->values()->all(),
        'admin' => collect([
            'company.update', 'members.view', 'members.invite', 'members.manage', 'departments.manage',
            'projects.create', 'projects.view-all', 'projects.manage-all', 'projects.delete', 'teams.manage',
            'reports.view', 'usage.view', 'timesheets.manage', 'files.manage', 'meetings.manage', 'chat.manage',
            'audit.view', 'clients.manage', 'hiring.manage', 'market.manage', 'requests.manage', 'handbook.manage', 'assets.manage', 'erp.sales', 'erp.stock', 'erp.expenses', 'erp.people',
        ])->sort()->values()->all(),
        'manager' => collect(['members.view', 'members.invite', 'projects.create', 'teams.manage', 'reports.view', 'clients.manage'])->sort()->values()->all(),
        'member' => ['members.view'],
        'guest' => [],
    ]);
});

it('keeps company deletion, export and ownership with the Owner', function () {
    foreach (CompanyRole::cases() as $role) {
        expect($role->can(P::DeleteCompany))->toBe($role === CompanyRole::Owner)
            ->and($role->can(P::ExportData))->toBe($role === CompanyRole::Owner)
            ->and($role->can(P::TransferOwnership))->toBe($role === CompanyRole::Owner)
            ->and($role->canAssign(CompanyRole::Owner))->toBeFalse();
    }
});

dataset('pages', [
    'company settings' => ['company.edit', ['owner', 'admin']],
    'members' => ['members.index', ['owner', 'admin', 'manager', 'member']],
    'departments' => ['departments.index', ['owner', 'admin', 'manager', 'member']],
    'file administration' => ['files.admin.index', ['owner', 'admin']],
    'audit log' => ['audit.index', ['owner', 'admin']],
    'clients' => ['clients.index', ['owner', 'admin', 'manager']],
    'assets' => ['assets.index', ['owner', 'admin', 'manager', 'member']],
    'handbook' => ['handbook.index', ['owner', 'admin', 'manager', 'member']],
    'requests' => ['requests.index', ['owner', 'admin', 'manager', 'member']],
    'jobs' => ['hiring.index', ['owner', 'admin']],
]);

it('opens each page only for the roles allowed', function (string $route, array $allowed) {
    [, $company] = memberOf();

    foreach (CompanyRole::cases() as $role) {
        [$user] = memberOf($company, $role);

        $this->actingAs($user)
            ->get(route($route, $company))
            ->assertStatus(in_array($role->value, $allowed, true) ? 200 : 403);
    }
})->with('pages');

it('lets only Owners and Admins set the default meeting place', function () {
    [, $company] = memberOf();

    foreach (CompanyRole::cases() as $role) {
        [$user] = memberOf($company, $role);

        $response = $this->actingAs($user)->post(route('meetings.settings', $company), ['provider' => 'in_person']);

        in_array($role, [CompanyRole::Owner, CompanyRole::Admin], true)
            ? $response->assertRedirect()
            : $response->assertForbidden();
    }
});
