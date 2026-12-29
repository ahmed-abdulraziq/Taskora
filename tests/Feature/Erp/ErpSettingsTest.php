<?php

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\ErpSettings;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/ErpHelpers.php';

/*
| Turning the ERP on, who sees it, its settings, the catalogue and the
| clients' registered details.
*/

it('is off until an Owner or Admin turns it on, and keeps everything when turned off', function () {
    [$owner, $company] = memberOf();
    [$member] = memberOf($company, CompanyRole::Member);

    $this->actingAs($owner)->get(route('erp.index', $company))->assertNotFound();
    $this->get(route('erp.settings', $company))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('settings.enabled', false)->where('currentCompany.erp', null));
    $this->actingAs($member)->post(route('erp.enable', $company))->assertForbidden();

    $this->actingAs($owner)->post(route('erp.enable', $company))->assertRedirect();
    $this->get(route('erp.index', $company))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('currentCompany.erp.profit', true)->has('overview.months', 6));
    inCompany($company, fn () => CatalogItem::query()->create(['kind' => 'service', 'name' => 'Design', 'price' => '100']));

    $this->post(route('erp.disable', $company))->assertRedirect(route('erp.settings', $company));
    $this->get(route('erp.items.index', $company))->assertNotFound();
    $this->post(route('erp.enable', $company));

    expect(CatalogItem::query()->count())->toBe(1)
        ->and(ErpSettings::query()->count())->toBe(1)
        ->and(AuditLog::query()->orderBy('id')->pluck('action')->all())->toBe(['erp.enabled', 'erp.disabled', 'erp.enabled'])
        // The ready roles (accountant and HR) are added once, not each time.
        ->and(CustomRole::query()->count())->toBe(2);
});

it('starts with the country’s currency and tax rate', function (string $country, string $currency, string $rate) {
    [$owner, $company] = memberOf();
    $company->update(['country' => $country]);

    $this->actingAs($owner)->post(route('erp.enable', $company));

    expect(ErpSettings::query()->firstOrFail())->currency->toBe($currency)->tax_rate->toBe($rate)->tax_registered->toBeFalse();
})->with([['SA', 'SAR', '15.00'], ['EG', 'EGP', '14.00']]);

it('shows each role its own part', function () {
    [$owner, $company] = erpCompany();
    $pages = [
        'erp.index' => [CompanyRole::Owner, CompanyRole::Admin],
        'erp.quotes.index' => [CompanyRole::Owner, CompanyRole::Admin],
        'erp.statements.builder' => [CompanyRole::Owner, CompanyRole::Admin],
        'erp.rates.index' => [CompanyRole::Owner, CompanyRole::Admin],
        'erp.clients.index' => [CompanyRole::Owner, CompanyRole::Admin],
        'erp.expenses.index' => [CompanyRole::Owner, CompanyRole::Admin, CompanyRole::Manager, CompanyRole::Member],
        'erp.profit.index' => [CompanyRole::Owner],
    ];

    foreach (CompanyRole::cases() as $role) {
        [$user] = memberOf($company, $role);

        foreach ($pages as $page => $allowed) {
            $status = $this->actingAs($user)->get(route($page, $company))->getStatusCode();
            $expected = match (true) {
                in_array($role, $allowed, true) => 200,
                // Guests can't even tell that it's on.
                $role === CompanyRole::Guest => 404,
                // Everyone else starts at their own expenses.
                $page === 'erp.index' => 302,
                default => 403,
            };
            expect($status)->toBe($expected, "{$role->value} on {$page}");
        }
    }
});

it('gives the ready accountant role the whole ERP', function () {
    [$owner, $company] = erpCompany();
    [$user] = memberOf($company, CompanyRole::Member);
    $role = CustomRole::withoutGlobalScopes()->where('company_id', $company->id)->oldest('id')->firstOrFail();
    $member = $company->memberships()->where('user_id', $user->id)->firstOrFail();

    $this->actingAs($owner)->patch(route('members.update', [$company, $member]), ['role' => 'member', 'custom_role_id' => $role->id])->assertSessionHasNoErrors();
    $this->actingAs($user)->get(route('erp.profit.index', $company))->assertOk();
    $this->get(route('erp.quotes.index', $company))->assertOk();
    $this->get(route('erp.settings', $company))->assertOk();
    // Not the switch: that stays with whoever runs the company.
    $this->post(route('erp.disable', $company))->assertForbidden();
});

it('stops an Admin from giving anyone what they can’t see themselves', function () {
    [$owner, $company] = erpCompany();
    [$admin] = memberOf($company, CompanyRole::Admin);
    [$user] = memberOf($company, CompanyRole::Member);
    $role = CustomRole::withoutGlobalScopes()->where('company_id', $company->id)->oldest('id')->firstOrFail();
    $member = $company->memberships()->where('user_id', $user->id)->firstOrFail();

    $this->actingAs($admin)->patch(route('members.update', [$company, $member]), ['role' => 'member', 'custom_role_id' => $role->id])->assertSessionHasErrors('role');
    $this->post(route('roles.store', $company), ['name' => 'Spy', 'permissions' => [CompanyPermission::ErpFinance->value]])->assertSessionHasErrors('permissions');
    // Renaming a role that already has it is fine.
    $this->put(route('roles.update', [$company, $role]), ['name' => 'Books', 'permissions' => $role->permissions])->assertSessionHasNoErrors();
    // Nor can an Admin open profit to project leads and lead one.
    $this->put(route('erp.settings.update', $company), ['leads_see_profit' => true, 'payment_days' => 10])->assertSessionHasNoErrors();

    expect(ErpSettings::query()->firstOrFail())->leads_see_profit->toBeFalse()->payment_days->toBe(10);
});

it('saves the company’s registered details and keeps the currency once money is in', function () {
    [$owner, $company] = erpCompany();

    $this->actingAs($owner)->put(route('erp.settings.update', $company), [
        'currency' => 'EGP', 'tax_registered' => true, 'tax_rate' => 14,
        'legal' => ['legal_name' => ' شركة النور ', 'tax_number' => '310122393500003', 'city' => '', 'country' => 'sa'],
    ])->assertSessionHasNoErrors();

    $settings = ErpSettings::query()->firstOrFail();
    expect($settings->currency)->toBe('EGP')
        ->and($settings->legal)->toBe(['legal_name' => 'شركة النور', 'tax_number' => '310122393500003', 'country' => 'SA']);

    erpDraft($company, $owner, null);
    $this->put(route('erp.settings.update', $company), ['currency' => 'SAR'])->assertSessionHasErrors('currency');
    $this->put(route('erp.settings.update', $company), ['legal' => ['secret' => 'x']])->assertSessionHasErrors('legal');
});

it('keeps a catalogue', function () {
    [$owner, $company] = erpCompany();
    $this->actingAs($owner);

    $this->post(route('erp.items.store', $company), ['kind' => 'product', 'name' => 'Laptop', 'price' => '3500.50', 'unit' => 'pc', 'tax_rate' => ''])->assertSessionHasNoErrors();
    $item = CatalogItem::query()->firstOrFail();
    expect($item)->price->toBe('3500.50')->tax_rate->toBeNull();

    $this->post(route('erp.items.store', $company), ['kind' => 'product', 'name' => 'Bad', 'price' => '1.234'])->assertSessionHasErrors('price');
    $this->patch(route('erp.items.update', [$company, $item]), ['kind' => 'product', 'name' => 'Laptop 14', 'price' => '3600'])->assertSessionHasNoErrors();
    $this->post(route('erp.items.archive', [$company, $item]), ['archived' => true]);
    $this->get(route('erp.items.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('items.0.name', 'Laptop 14')->where('items.0.archived', true));
    $this->delete(route('erp.items.destroy', [$company, $item]));
    expect(CatalogItem::query()->count())->toBe(0);
});

it('keeps a client’s registered details and what it owes', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    erpIssued($company, $owner, $client);

    $this->actingAs($owner)->put(route('erp.clients.update', [$company, $client]), ['legal' => ['legal_name' => 'Acme LLC'], 'payment_days' => 14])->assertSessionHasNoErrors();
    $this->get(route('erp.clients.index', $company))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('clients.0.legal.legal_name', 'Acme LLC')
        ->where('clients.0.payment_days', 14)
        ->where('clients.0.outstanding', '1000.00')
        ->where('clients.0.overdue', '0.00'));
});
