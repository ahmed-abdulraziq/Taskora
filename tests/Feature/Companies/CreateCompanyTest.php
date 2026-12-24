<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('lets a verified user register a company and become its owner', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('companies.store'), ['name' => 'Acme Software', 'timezone' => 'Africa/Cairo'])
        ->assertRedirect(route('company.dashboard', 'acme-software'));

    $company = Company::where('slug', 'acme-software')->firstOrFail();

    expect($company->membershipFor($user)->role)->toBe(CompanyRole::Owner)
        ->and($user->fresh()->current_company_id)->toBe($company->id);
});

it('does not let anyone create a company before verifying their email', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->post(route('companies.store'), ['name' => 'Acme'])
        ->assertRedirect(route('verification.notice'));

    expect(Company::count())->toBe(0);
});

it('gives Arabic names a usable slug and never reuses one', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('companies.store'), ['name' => 'شركة النور']);
    $this->actingAs($user)->post(route('companies.store'), ['name' => 'شركة الأمل']);

    $slugs = Company::pluck('slug');

    expect($slugs)->toHaveCount(2)
        ->and($slugs->unique())->toHaveCount(2)
        ->and($slugs->every(fn ($slug) => preg_match('/^[a-z0-9-]+$/', $slug) === 1))->toBeTrue();
});

it('refuses slugs that clash with the app’s own pages', function (string $slug) {
    $this->actingAs(User::factory()->create())
        ->post(route('companies.store'), ['name' => 'Acme', 'slug' => $slug])
        ->assertSessionHasErrors('slug');
})->with(['settings', 'dashboard', 'api', 'Bad Slug', '-acme']);

it('caps how many companies one person can own', function () {
    config(['taskora.limits.companies_per_user' => 2]);
    $user = User::factory()->create();

    foreach (['One', 'Two'] as $name) {
        $this->actingAs($user)->post(route('companies.store'), ['name' => $name])->assertSessionHasNoErrors();
    }

    $this->actingAs($user)
        ->post(route('companies.store'), ['name' => 'Three'])
        ->assertSessionHasErrors('name');

    expect(Company::count())->toBe(2);
});

it('shows onboarding with the invitations waiting for the user', function () {
    $user = User::factory()->create();
    $company = Company::factory()->create();
    $company->invitations()->create([
        'email' => $user->email,
        'role' => 'member',
        'token_hash' => str_repeat('a', 64),
        'expires_at' => now()->addDay(),
    ]);

    $this->actingAs($user)
        ->get(route('onboarding'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('companies/create')
            ->has('invitations', 1)
            ->where('invitations.0.company.name', $company->name));
});

it('lets owners and admins edit the company profile', function () {
    [$owner, $company] = memberOf();

    $this->actingAs($owner)
        ->post(route('company.update', $company), [
            'name' => 'Renamed',
            'timezone' => 'Asia/Riyadh',
            'work_week' => [7, 1, 2, 3, 4],
        ])
        ->assertSessionHasNoErrors();

    expect($company->fresh())
        ->name->toBe('Renamed')
        ->timezone->toBe('Asia/Riyadh');
});

it('keeps the work week as numbers when the form sends text', function () {
    [$owner, $company] = memberOf();

    $this->actingAs($owner)
        ->post(route('company.update', $company), [
            'name' => $company->name,
            'work_week' => ['6', '7', '1'],
        ])
        ->assertSessionHasNoErrors();

    expect(json_decode($company->fresh()->getRawOriginal('work_week')))->toBe([6, 7, 1]);

    $this->actingAs($owner)
        ->get(route('company.edit', $company))
        ->assertInertia(fn ($page) => $page->where('company.work_week', [6, 7, 1]));
});

it('reads a work week that was already saved as text', function () {
    [, $company] = memberOf();
    DB::table('companies')->where('id', $company->id)->update(['work_week' => '["6","7"]']);

    expect($company->fresh()->work_week)->toBe([6, 7]);
});

it('hides company settings from members', function () {
    [$member, $company] = memberOf(role: CompanyRole::Member);

    $this->actingAs($member)->get(route('company.edit', $company))->assertForbidden();
    $this->actingAs($member)->post(route('company.update', $company), ['name' => 'X'])->assertForbidden();
});
