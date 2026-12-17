<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\ScopedToCompany;
use App\Models\User;

beforeEach(function () {
    [$this->user, $this->mine] = memberOf();
    [$this->stranger, $this->other] = memberOf();
});

it('answers 404 to anyone outside the company', function () {
    $this->actingAs($this->user)->get(route('company.dashboard', $this->other))->assertNotFound();
    $this->actingAs($this->user)->get(route('members.index', $this->other))->assertNotFound();
});

it('answers 404 to deactivated members', function () {
    $this->mine->memberships()->where('user_id', $this->user->id)->update(['status' => 'deactivated']);

    $this->actingAs($this->user)->get(route('company.dashboard', $this->mine))->assertNotFound();
});

it('never reaches another company’s records through its own URL', function () {
    $theirs = Department::factory()->for($this->other)->create();
    $theirMember = $this->other->memberships()->first();
    $theirInvite = Invitation::factory()->for($this->other)->create();

    $this->actingAs($this->user)
        ->patch(route('departments.update', [$this->mine, $theirs]), ['name' => 'Hacked'])
        ->assertNotFound();
    $this->actingAs($this->user)
        ->delete(route('departments.destroy', [$this->mine, $theirs]))
        ->assertNotFound();
    $this->actingAs($this->user)
        ->patch(route('members.update', [$this->mine, $theirMember]), ['role' => 'guest'])
        ->assertNotFound();
    $this->actingAs($this->user)
        ->delete(route('invitations.destroy', [$this->mine, $theirInvite]))
        ->assertNotFound();

    expect($theirs->fresh()->name)->not->toBe('Hacked')
        ->and($theirMember->fresh()->role)->toBe(CompanyRole::Owner)
        ->and(Invitation::withoutGlobalScopes()->find($theirInvite->id))->not->toBeNull();
});

it('scopes every query on company models to the current company', function () {
    Department::factory()->for($this->mine)->count(2)->create();
    Department::factory()->for($this->other)->count(3)->create();

    app(CurrentCompany::class)->set($this->mine);

    expect(Department::count())->toBe(2)
        ->and(Department::pluck('company_id')->unique()->all())->toBe([$this->mine->id]);
});

it('fills in the company on create and refuses to save into another one', function () {
    app(CurrentCompany::class)->set($this->mine);

    $department = Department::create(['name' => 'QA']);
    expect($department->company_id)->toBe($this->mine->id);

    expect(fn () => Department::create(['name' => 'Sneaky', 'company_id' => $this->other->id]))
        ->toThrow(LogicException::class);
});

it('runs queued work inside the company it was dispatched for', function () {
    Department::factory()->for($this->other)->create();

    $seen = (new ScopedToCompany($this->other->id))->handle(new stdClass, fn () => Department::pluck('company_id')->all());

    expect($seen)->toBe([$this->other->id])
        ->and(app(CurrentCompany::class)->check())->toBeFalse();
});

it('drops queued work whose company no longer exists', function () {
    $ran = false;
    $id = $this->other->id;
    $this->other->forceDelete();

    (new ScopedToCompany($id))->handle(new stdClass, function () use (&$ran) {
        $ran = true;
    });

    expect($ran)->toBeFalse();
});

it('lists only the user’s own companies in the switcher', function () {
    $this->actingAs($this->user)
        ->get(route('company.dashboard', $this->mine))
        ->assertInertia(fn ($page) => $page
            ->has('companies', 1)
            ->where('companies.0.slug', $this->mine->slug));
});

it('keeps another company out of reach on the API', function () {
    $token = $this->user->createToken('phone')->plainTextToken;

    $this->withToken($token)
        ->withHeader('X-Company', $this->other->slug)
        ->getJson(route('api.v1.members.index'))
        ->assertNotFound();
});

it('does not leak a company to users who were only invited', function () {
    $invited = User::factory()->create();
    Invitation::factory()->for($this->mine)->create(['email' => $invited->email]);

    $this->actingAs($invited)->get(route('company.dashboard', $this->mine))->assertNotFound();
});

it('keeps company routes for verified users only', function () {
    $unverified = User::factory()->unverified()->create();
    $company = Company::factory()->withMember($unverified)->create();

    $this->actingAs($unverified)->get(route('company.dashboard', $company))->assertRedirect(route('verification.notice'));
});
