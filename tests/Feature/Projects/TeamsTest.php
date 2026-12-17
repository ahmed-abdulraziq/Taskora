<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

it('shows each member’s open and overdue tasks', function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Africa/Cairo'));
    [$owner, $company] = memberOf();
    $dev = joinCompany(User::factory()->create(), $company);
    $project = makeProject($company, $owner);
    makeTask($project, $owner, ['assignee_ids' => [$dev->id], 'due_on' => '2026-12-01']);
    makeTask($project, $owner, ['assignee_ids' => [$dev->id]]);

    $this->actingAs($owner)->get(route('teams.index', $company))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('teams/index')
            ->where('members', fn ($members) => collect($members)->firstWhere('id', $dev->id)['open'] === 2
                && collect($members)->firstWhere('id', $dev->id)['overdue'] === 1));
});

it('lets managers manage teams but not members', function () {
    [$manager, $company] = memberOf(role: CompanyRole::Manager);
    $member = joinCompany(User::factory()->create(), $company);

    $this->actingAs($manager)->post(route('teams.store', $company), ['name' => 'QA', 'lead_user_id' => $member->id])
        ->assertSessionHasNoErrors();
    $team = $company->teams()->sole();

    expect($team->users()->pluck('users.id')->all())->toBe([$member->id]);

    $this->actingAs($member)->post(route('teams.store', $company), ['name' => 'Rogue'])->assertForbidden();
    $this->actingAs($member)->delete(route('teams.destroy', [$company, $team]))->assertForbidden();
});

it('refuses team members from outside the company', function () {
    [$owner, $company] = memberOf();
    $stranger = User::factory()->create();

    $this->actingAs($owner)->post(route('teams.store', $company), ['name' => 'Mixed', 'member_ids' => [$stranger->id]])
        ->assertSessionHasErrors('member_ids');
});
