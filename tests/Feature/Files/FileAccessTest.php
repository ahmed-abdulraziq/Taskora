<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Department;
use App\Domain\Files\Enums\AccessLevel;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FolderRoots;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    [$this->owner, $this->company] = memberOf();
    $this->admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);
    $this->manager = joinCompany(User::factory()->create(), $this->company, CompanyRole::Manager);
    $this->member = joinCompany(User::factory()->create(), $this->company);
    $this->guest = joinCompany(User::factory()->create(), $this->company, CompanyRole::Guest);
});

it('gives every role its default level on company files', function () {
    $root = companyRoot($this->company);

    expect(levelOf($this->owner, $root))->toBe('manage')
        ->and(levelOf($this->admin, $root))->toBe('manage')
        ->and(levelOf($this->manager, $root))->toBe('view')
        ->and(levelOf($this->member, $root))->toBe('view')
        ->and(levelOf($this->guest, $root))->toBeNull();
});

it('lets department members edit and the head manage their department folder', function () {
    $department = Department::factory()->create(['company_id' => $this->company->id, 'head_user_id' => $this->manager->id]);
    $other = Department::factory()->create(['company_id' => $this->company->id]);
    $this->company->memberships()->where('user_id', $this->member->id)->update(['department_id' => $department->id]);
    $outsider = joinCompany(User::factory()->create(), $this->company);
    $this->company->memberships()->where('user_id', $outsider->id)->update(['department_id' => $other->id]);

    $root = inCompany($this->company, fn () => app(FolderRoots::class)->department($department));

    expect(levelOf($this->member, $root))->toBe('edit')
        ->and(levelOf($this->manager, $root))->toBe('manage')
        ->and(levelOf($this->admin, $root))->toBe('manage')
        ->and(levelOf($outsider, $root))->toBeNull()
        ->and(levelOf($this->guest, $root))->toBeNull();
});

it('follows project roles on project folders, and archived projects are read-only', function () {
    $project = makeProject($this->company, $this->owner);
    addToProject($project, $this->member);
    $viewer = addToProject($project, joinCompany(User::factory()->create(), $this->company), ProjectRole::Viewer);
    addToProject($project, $this->guest, ProjectRole::Viewer);
    $stranger = joinCompany(User::factory()->create(), $this->company);

    $root = inCompany($this->company, fn () => app(FolderRoots::class)->project($project));

    expect(levelOf($this->owner, $root))->toBe('manage')
        ->and(levelOf($this->member, $root))->toBe('edit')
        ->and(levelOf($viewer, $root))->toBe('view')
        // Managers see only the projects they are in, like everyone else.
        ->and(levelOf($this->manager, $root))->toBeNull()
        ->and(levelOf($stranger, $root))->toBeNull()
        // Guests only see what is shared with them by name.
        ->and(levelOf($this->guest, $root))->toBeNull();

    $project->forceFill(['archived_at' => now()])->save();

    expect(levelOf($this->member, $root))->toBe('view');
});

it('keeps My files to their owner, even from admins', function () {
    $mine = inCompany($this->company, fn () => app(FolderRoots::class)->personal($this->company, $this->member));

    expect(levelOf($this->member, $mine))->toBe('manage')
        ->and(levelOf($this->owner, $mine))->toBeNull()
        ->and(levelOf($this->admin, $mine))->toBeNull();
});

it('inherits access in subfolders and adds shares on top', function () {
    $root = companyRoot($this->company);
    $folder = subfolder($root, $this->owner, 'Policies');
    $deep = subfolder($folder, $this->owner, 'HR');
    $file = upload($deep, $this->owner, 'handbook.pdf');

    expect(levelOf($this->member, $file))->toBe('view');

    $this->actingAs($this->owner)
        ->post(route('files.shares.store', [$this->company, 'folder', $folder->id]), ['user_id' => $this->member->id, 'level' => 'edit'])
        ->assertSessionHasNoErrors();

    expect(levelOf($this->member, $deep))->toBe('edit')
        ->and(levelOf($this->member, $file))->toBe('edit')
        ->and(levelOf($this->member, $root))->toBe('view');
});

it('cuts inheritance at a locked folder: only the people named get in', function () {
    $root = companyRoot($this->company);
    $locked = subfolder($root, $this->admin, 'Salaries');
    $inside = upload($locked, $this->admin, 'payroll.xlsx');

    $this->actingAs($this->admin)
        ->post(route('files.restrict', [$this->company, 'folder', $locked->id]), ['restricted' => true])
        ->assertSessionHasNoErrors();

    $locked->refresh();

    // Whoever locked it keeps it; everyone else is out, the Owner included.
    expect(levelOf($this->admin, $locked))->toBe('manage')
        ->and(levelOf($this->admin, $inside))->toBe('manage')
        ->and(levelOf($this->member, $inside))->toBeNull()
        ->and(levelOf($this->owner, $locked))->toBeNull();

    // A share above the lock doesn't reach inside.
    $this->actingAs($this->admin)->post(route('files.shares.store', [$this->company, 'folder', $root->id]), ['user_id' => $this->member->id, 'level' => 'manage']);
    expect(levelOf($this->member, $inside))->toBeNull();

    // A share on the locked folder does.
    $this->actingAs($this->admin)->post(route('files.shares.store', [$this->company, 'folder', $locked->id]), ['user_id' => $this->member->id, 'level' => 'view']);
    expect(levelOf($this->member, $inside))->toBe('view');
});

it('hides locked files from listings, search and the API', function () {
    $root = companyRoot($this->company);
    upload($root, $this->owner, 'public-plan.pdf');
    $secret = upload($root, $this->owner, 'secret-plan.pdf');
    $this->actingAs($this->owner)->post(route('files.restrict', [$this->company, 'file', $secret->id]), ['restricted' => true]);

    $this->actingAs($this->member)->get(route('files.index', [$this->company, 'folder' => $root->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('files/index')
            ->where('contents.files', fn ($files) => collect($files)->pluck('name')->all() === ['public-plan.pdf']));

    $this->actingAs($this->member)->get(route('files.index', [$this->company, 'q' => 'plan']))
        ->assertInertia(fn ($page) => $page->where('contents.files', fn ($files) => collect($files)->pluck('name')->all() === ['public-plan.pdf']));

    $this->actingAs($this->member, 'sanctum')->withHeaders(companyHeaders($this->company))
        ->getJson(route('api.v1.files.index', ['q' => 'plan']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'public-plan.pdf');

    $this->actingAs($this->member, 'sanctum')->withHeaders(companyHeaders($this->company))
        ->getJson(route('api.v1.files.show', $secret->id))
        ->assertForbidden();

    $this->actingAs($this->member)->get(route('files.items.download', [$this->company, $secret]))->assertForbidden();
});

it('lets the Owner take back access to a locked folder, and audits it', function () {
    $locked = subfolder(companyRoot($this->company), $this->admin, 'Board');
    $this->actingAs($this->admin)->post(route('files.restrict', [$this->company, 'folder', $locked->id]), ['restricted' => true]);

    $this->actingAs($this->admin)->post(route('files.reclaim', [$this->company, 'folder', $locked->id]))->assertForbidden();
    $this->actingAs($this->owner)->post(route('files.reclaim', [$this->company, 'folder', $locked->id]))->assertSessionHasNoErrors();

    expect(levelOf($this->owner, $locked))->toBe('manage')
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'files.access_reclaimed')->where('user_id', $this->owner->id)->exists())->toBeTrue();
});

it('caps Guests at comment and shows them only what is shared by name', function () {
    $project = makeProject($this->company, $this->owner);
    addToProject($project, $this->guest, ProjectRole::Viewer);
    $root = inCompany($this->company, fn () => app(FolderRoots::class)->project($project));
    $brief = upload($root, $this->owner, 'brief.pdf');
    upload($root, $this->owner, 'internal.pdf');

    $this->actingAs($this->owner)
        ->post(route('files.shares.store', [$this->company, 'file', $brief->id]), ['user_id' => $this->guest->id, 'level' => 'edit'])
        ->assertSessionHasErrors('level');

    $this->actingAs($this->owner)
        ->post(route('files.shares.store', [$this->company, 'file', $brief->id]), ['user_id' => $this->guest->id, 'level' => 'comment'])
        ->assertSessionHasNoErrors();

    expect(levelOf($this->guest, $brief))->toBe('comment');

    $this->actingAs($this->guest)->get(route('files.index', $this->company))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tree.shared', fn ($shared) => collect($shared)->pluck('name')->all() === ['brief.pdf'])
            // The guest's only root is their own My files.
            ->where('tree.roots', fn ($roots) => collect($roots)->pluck('kind')->all() === ['personal']));
});

it('ends a Guest\'s shares in a project when they leave it', function () {
    $project = makeProject($this->company, $this->owner);
    addToProject($project, $this->guest, ProjectRole::Viewer);
    $root = inCompany($this->company, fn () => app(FolderRoots::class)->project($project));
    $brief = upload($root, $this->owner, 'brief.pdf');
    $this->actingAs($this->owner)->post(route('files.shares.store', [$this->company, 'file', $brief->id]), ['user_id' => $this->guest->id, 'level' => 'view']);

    expect(levelOf($this->guest, $brief))->toBe('view');

    $this->actingAs($this->owner)->delete(route('projects.members.destroy', [$this->company, $project, $this->guest]))->assertSessionHasNoErrors();

    expect(levelOf($this->guest, $brief))->toBeNull();
});

it('ignores shares after their end date', function () {
    $file = upload(companyRoot($this->company), $this->owner, 'offer.pdf');
    $mine = subfolder(inCompany($this->company, fn () => app(FolderRoots::class)->personal($this->company, $this->owner)), $this->owner, 'Drafts');
    $draft = upload($mine, $this->owner, 'draft.docx');

    $this->actingAs($this->owner)->post(route('files.shares.store', [$this->company, 'file', $draft->id]), [
        'user_id' => $this->member->id, 'level' => 'view', 'expires_at' => now()->addDays(2)->toDateString(),
    ])->assertSessionHasNoErrors();

    expect(levelOf($this->member, $draft))->toBe('view');

    $this->travel(3)->days();

    expect(levelOf($this->member, $draft))->toBeNull()
        ->and(levelOf($this->member, $file))->toBe('view');
});

it('refuses to share without manage rights', function () {
    $file = upload(companyRoot($this->company), $this->owner, 'offer.pdf');

    $this->actingAs($this->member)
        ->post(route('files.shares.store', [$this->company, 'file', $file->id]), ['user_id' => $this->manager->id, 'level' => 'edit'])
        ->assertForbidden();
});

it('can\'t reach another company\'s files', function () {
    [$stranger, $other] = memberOf();
    $file = upload(companyRoot($this->company), $this->owner, 'offer.pdf');

    expect(levelOf($stranger, $file))->toBeNull();

    $this->actingAs($stranger, 'sanctum')->withHeaders(companyHeaders($other))
        ->getJson(route('api.v1.files.show', $file->id))
        ->assertNotFound();
});

it('checks every role on every kind of folder through the policy', function (CompanyRole $role, array $expected) {
    $user = $role === CompanyRole::Owner ? $this->owner : joinCompany(User::factory()->create(), $this->company, $role);
    $project = makeProject($this->company, $this->owner);
    $department = Department::factory()->create(['company_id' => $this->company->id]);

    $roots = inCompany($this->company, fn () => [
        'company' => app(FolderRoots::class)->company($this->company),
        'department' => app(FolderRoots::class)->department($department),
        'project' => app(FolderRoots::class)->project($project),
        'others_personal' => app(FolderRoots::class)->personal($this->company, $this->member),
    ]);

    $levels = collect($roots)->map(fn (Folder $f) => levelOf($user, $f))->all();

    expect($levels)->toBe($expected);
})->with([
    'owner' => [CompanyRole::Owner, ['company' => 'manage', 'department' => 'manage', 'project' => 'manage', 'others_personal' => null]],
    'admin' => [CompanyRole::Admin, ['company' => 'manage', 'department' => 'manage', 'project' => 'manage', 'others_personal' => null]],
    'manager' => [CompanyRole::Manager, ['company' => 'view', 'department' => null, 'project' => null, 'others_personal' => null]],
    'member' => [CompanyRole::Member, ['company' => 'view', 'department' => null, 'project' => null, 'others_personal' => null]],
    'guest' => [CompanyRole::Guest, ['company' => null, 'department' => null, 'project' => null, 'others_personal' => null]],
]);

it('orders levels so each includes the ones below', function () {
    expect(AccessLevel::Manage->includes(AccessLevel::Edit))->toBeTrue()
        ->and(AccessLevel::Comment->includes(AccessLevel::Edit))->toBeFalse()
        ->and(AccessLevel::max(AccessLevel::View, AccessLevel::Edit))->toBe(AccessLevel::Edit)
        ->and(AccessLevel::min(AccessLevel::Manage, AccessLevel::Comment))->toBe(AccessLevel::Comment);
});
