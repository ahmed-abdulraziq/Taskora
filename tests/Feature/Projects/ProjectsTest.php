<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use App\Models\User;

it('creates a project with the default statuses and its creator as lead', function () {
    [$owner, $company] = memberOf();

    $this->actingAs($owner)
        ->post(route('projects.store', $company), ['name' => 'Vortex', 'key' => 'vtx', 'color' => 'teal'])
        ->assertRedirect(route('projects.show', [$company, 'VTX']));

    $project = Project::withoutGlobalScopes()->where('key', 'VTX')->sole();
    $statuses = TaskStatus::withoutGlobalScopes()->where('project_id', $project->id)->orderBy('position')->get();

    expect($project->company_id)->toBe($company->id)
        ->and($statuses->pluck('category.value')->all())->toBe(['todo', 'in_progress', 'review', 'done'])
        ->and($statuses->first()->name)->toBe(__('projects.default_statuses.todo', [], $company->locale))
        ->and($project->roleOf($owner)?->value)->toBe('lead');
});

it('keeps project keys unique inside a company only', function () {
    [$owner, $company] = memberOf();
    [$otherOwner, $other] = memberOf();
    makeProject($company, $owner);

    $this->actingAs($owner)->post(route('projects.store', $company), ['name' => 'Again', 'key' => 'VTX'])
        ->assertSessionHasErrors('key');
    $this->actingAs($otherOwner)->post(route('projects.store', $other), ['name' => 'Theirs', 'key' => 'VTX'])
        ->assertSessionHasNoErrors();
});

it('enforces the project limit, and archiving frees a place', function () {
    [$owner, $company] = memberOf();
    $company->forceFill(['limit_overrides' => ['max_projects' => 1]])->save();
    $first = makeProject($company, $owner);

    $this->actingAs($owner)->post(route('projects.store', $company), ['name' => 'Two', 'key' => 'TWO'])
        ->assertSessionHasErrors('name');

    $this->actingAs($owner)->post(route('projects.archive', [$company, $first]))->assertRedirect();
    expect($first->fresh()->archived_at)->not->toBeNull();

    $this->actingAs($owner)->post(route('projects.store', $company), ['name' => 'Two', 'key' => 'TWO'])
        ->assertSessionHasNoErrors();

    // Bringing the archived one back would go over the limit.
    $this->actingAs($owner)->delete(route('projects.restore', [$company, $first]))->assertSessionHasErrors('name');
});

it('lets owners, admins and managers create projects, but not members or guests', function (CompanyRole $role, bool $allowed) {
    [$user, $company] = memberOf(role: $role);

    $response = $this->actingAs($user)->post(route('projects.store', $company), ['name' => 'P', 'key' => 'PRJ']);

    $allowed ? $response->assertSessionHasNoErrors()->assertRedirect() : $response->assertForbidden();
})->with([
    [CompanyRole::Owner, true],
    [CompanyRole::Admin, true],
    [CompanyRole::Manager, true],
    [CompanyRole::Member, false],
    [CompanyRole::Guest, false],
]);

it('shows members and guests only the projects they were added to', function () {
    [$owner, $company] = memberOf();
    $member = joinCompany(User::factory()->create(), $company);
    $guest = joinCompany(User::factory()->create(), $company, CompanyRole::Guest);
    $admin = joinCompany(User::factory()->create(), $company, CompanyRole::Admin);

    $open = makeProject($company, $owner, ['key' => 'OPN']);
    $hidden = makeProject($company, $owner, ['key' => 'HID']);
    $this->actingAs($owner)->post(route('projects.members.store', [$company, $open]), ['user_id' => $member->id, 'role' => 'member']);
    $this->actingAs($owner)->post(route('projects.members.store', [$company, $open]), ['user_id' => $guest->id, 'role' => 'viewer']);

    foreach ([$member, $guest] as $user) {
        $this->actingAs($user)->get(route('projects.show', [$company, $open]))->assertOk();
        $this->actingAs($user)->get(route('projects.show', [$company, $hidden]))->assertForbidden();
    }

    $this->actingAs($admin)->get(route('projects.show', [$company, $hidden]))->assertOk();

    $this->actingAs($member, 'sanctum')->withHeader('X-Company', $company->slug)
        ->getJson(route('api.v1.projects.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.key', 'OPN');
});

it('keeps guests read-only, even with a higher project role', function () {
    [$owner, $company] = memberOf();
    $guest = joinCompany(User::factory()->create(), $company, CompanyRole::Guest);
    $project = makeProject($company, $owner);

    $this->actingAs($owner)->post(route('projects.members.store', [$company, $project]), ['user_id' => $guest->id, 'role' => 'member'])
        ->assertSessionHasErrors('role');
    $this->actingAs($owner)->post(route('projects.members.store', [$company, $project]), ['user_id' => $guest->id, 'role' => 'viewer'])
        ->assertSessionHasNoErrors();

    $this->actingAs($guest)->post(route('tasks.store', [$company, $project]), ['title' => 'Sneaky'])->assertForbidden();
});

it('lets only owners and admins delete a project, and project leads manage it', function () {
    [$owner, $company] = memberOf();
    $manager = joinCompany(User::factory()->create(), $company, CompanyRole::Manager);
    $member = joinCompany(User::factory()->create(), $company);
    $project = makeProject($company, $manager);
    $this->actingAs($owner)->post(route('projects.members.store', [$company, $project]), ['user_id' => $member->id, 'role' => 'member']);

    $this->actingAs($member)->patch(route('projects.update', [$company, $project]), ['name' => 'Renamed'])->assertForbidden();
    $this->actingAs($manager)->patch(route('projects.update', [$company, $project]), ['name' => 'Renamed'])->assertSessionHasNoErrors();
    $this->actingAs($manager)->delete(route('projects.destroy', [$company, $project]))->assertForbidden();
    $this->actingAs($owner)->delete(route('projects.destroy', [$company, $project]))->assertRedirect(route('projects.index', $company));

    expect(Project::withoutGlobalScopes()->find($project->id))->toBeNull();
});

it('keeps at least one lead on a project', function () {
    [$owner, $company] = memberOf();
    $project = makeProject($company, $owner);

    $this->actingAs($owner)->patch(route('projects.members.update', [$company, $project, $owner]), ['role' => 'member'])
        ->assertSessionHasErrors('role');
    $this->actingAs($owner)->delete(route('projects.members.destroy', [$company, $project, $owner]))
        ->assertSessionHasErrors('user_id');
});

it('makes archived projects read-only', function () {
    [$owner, $company] = memberOf();
    $project = makeProject($company, $owner);
    $this->actingAs($owner)->post(route('projects.archive', [$company, $project]));

    $this->actingAs($owner)->post(route('tasks.store', [$company, $project]), ['title' => 'Late'])->assertForbidden();
});

it('never reaches another company’s project, even with the same key', function () {
    [$owner, $company] = memberOf();
    [$stranger, $other] = memberOf();
    makeProject($company, $owner, ['key' => 'ABC']);
    $theirs = makeProject($other, $stranger, ['key' => 'XYZ']);
    $twin = makeProject($other, $stranger, ['key' => 'ABC', 'name' => 'Twin']);

    $this->actingAs($owner)->get(route('projects.show', [$company, 'XYZ']))->assertNotFound();
    $this->actingAs($owner)->patch(route('projects.update', [$company, 'XYZ']), ['name' => 'Hacked'])->assertNotFound();

    $this->actingAs($owner, 'sanctum')->withHeader('X-Company', $company->slug)
        ->getJson(route('api.v1.projects.show', 'ABC'))
        ->assertOk()
        ->assertJsonPath('data.name', 'Vortex');
    $this->actingAs($owner, 'sanctum')->withHeader('X-Company', $company->slug)
        ->getJson(route('api.v1.projects.show', 'XYZ'))
        ->assertNotFound();

    expect($theirs->fresh()->name)->toBe('Vortex')->and($twin->fresh()->name)->toBe('Twin');
});

it('puts whole teams on a project', function () {
    [$owner, $company] = memberOf();
    $dev = joinCompany(User::factory()->create(), $company);
    $client = joinCompany(User::factory()->create(), $company, CompanyRole::Guest);

    $this->actingAs($owner)->post(route('teams.store', $company), ['name' => 'Frontend', 'member_ids' => [$dev->id, $client->id]])
        ->assertSessionHasNoErrors();
    $team = $company->teams()->sole();

    $project = makeProject($company, $owner);
    $this->actingAs($owner)->patch(route('projects.update', [$company, $project]), ['team_ids' => [$team->id]])
        ->assertSessionHasNoErrors();

    expect($project->roleOf($dev)?->value)->toBe('member')
        ->and($project->roleOf($client)?->value)->toBe('viewer')
        ->and($project->teams()->pluck('teams.id')->all())->toBe([$team->id]);
});
