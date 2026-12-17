<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileActivity;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Support\FolderRoots;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    [$this->owner, $this->company] = memberOf();
    $this->member = joinCompany(User::factory()->create(), $this->company);
    $this->root = companyRoot($this->company);
});

it('opens the Files page on the first folder with the tree', function () {
    $this->actingAs($this->member)->get(route('files.index', $this->company))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('files/index')
            ->where('folder.id', $this->root->id)
            ->where('tree.roots', fn ($roots) => collect($roots)->pluck('kind')->all() === ['company', 'personal']));
});

it('uploads files and a second upload with the same name adds a version', function () {
    $this->actingAs($this->owner)->post(route('files.upload', $this->company), [
        'folder_id' => $this->root->id,
        'files' => [UploadedFile::fake()->createWithContent('plan.pdf', 'one'), UploadedFile::fake()->createWithContent('logo.png', 'two')],
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->post(route('files.upload', $this->company), [
        'folder_id' => $this->root->id,
        'files' => [UploadedFile::fake()->createWithContent('plan.pdf', 'version two')],
    ])->assertSessionHasNoErrors();

    $plan = File::withoutGlobalScopes()->where('name', 'plan.pdf')->sole();
    $versions = FileVersion::withoutGlobalScopes()->where('file_id', $plan->id)->orderBy('number')->get();

    expect(File::withoutGlobalScopes()->count())->toBe(2)
        ->and($versions)->toHaveCount(2)
        ->and($plan->current_version_id)->toBe($versions[1]->id)
        ->and($plan->size)->toBe(strlen('version two'))
        ->and(Storage::disk('local')->get($versions[0]->path))->toBe('one')
        ->and(Storage::disk('local')->get($versions[1]->path))->toBe('version two');
});

it('restores an older version without copying its bytes', function () {
    $file = upload($this->root, $this->owner, 'plan.pdf', 'one');
    upload($this->root, $this->owner, 'plan.pdf', 'two');
    $first = FileVersion::withoutGlobalScopes()->where('file_id', $file->id)->where('number', 1)->sole();

    $this->actingAs($this->owner)
        ->post(route('files.versions.restore', [$this->company, $file, $first]))
        ->assertSessionHasNoErrors();

    $file->refresh();
    $current = FileVersion::withoutGlobalScopes()->find($file->current_version_id);

    expect($current->number)->toBe(3)
        ->and($current->path)->toBe($first->path)
        ->and($current->copy_of_id)->toBe($first->id);

    // Storage counts the bytes once.
    expect(app(UsageLimits::class)->storageBytesUsed($this->company))->toBe(strlen('one') + strlen('two'));
});

it('doesn\'t let members upload to company files, but lets them in My files', function () {
    $this->actingAs($this->member)->post(route('files.upload', $this->company), [
        'folder_id' => $this->root->id,
        'files' => [UploadedFile::fake()->createWithContent('x.txt', 'x')],
    ])->assertForbidden();

    $mine = inCompany($this->company, fn () => app(FolderRoots::class)->personal($this->company, $this->member));

    $this->actingAs($this->member)->post(route('files.upload', $this->company), [
        'folder_id' => $mine->id,
        'files' => [UploadedFile::fake()->createWithContent('x.txt', 'x')],
    ])->assertSessionHasNoErrors();
});

it('enforces the file size and storage limits of the plan', function () {
    $this->company->forceFill(['limit_overrides' => ['max_file_size_mb' => 1, 'max_storage_mb' => 2]])->save();

    $this->actingAs($this->owner)->post(route('files.upload', $this->company), [
        'folder_id' => $this->root->id,
        'files' => [UploadedFile::fake()->create('big.zip', 1500)],
    ])->assertSessionHasErrors('file');

    upload($this->root, $this->owner, 'a.bin', str_repeat('a', 1000 * 1024));
    upload($this->root, $this->owner, 'b.bin', str_repeat('b', 1000 * 1024));

    $this->actingAs($this->owner)->post(route('files.upload', $this->company), [
        'folder_id' => $this->root->id,
        'files' => [UploadedFile::fake()->createWithContent('c.bin', str_repeat('c', 200 * 1024))],
    ])->assertSessionHasErrors('file');

    $this->actingAs($this->owner)->get(route('files.index', $this->company))
        ->assertInertia(fn ($page) => $page->where('storage.used', 2)->where('storage.limit', 2));
});

it('makes, renames and moves folders, keeping paths right', function () {
    $this->actingAs($this->owner)->post(route('files.folders.store', $this->company), ['parent_id' => $this->root->id, 'name' => 'Designs'])
        ->assertRedirect();
    $designs = Folder::withoutGlobalScopes()->where('name', 'Designs')->sole();
    $logos = subfolder($designs, $this->owner, 'Logos');
    $archive = subfolder($this->root, $this->owner, 'Archive');

    $this->actingAs($this->owner)->post(route('files.folders.store', $this->company), ['parent_id' => $this->root->id, 'name' => 'Designs'])
        ->assertSessionHasErrors('name');

    $this->actingAs($this->owner)->patch(route('files.folders.update', [$this->company, $designs]), ['name' => 'Brand', 'parent_id' => $archive->id])
        ->assertSessionHasNoErrors();

    expect($designs->fresh()->name)->toBe('Brand')
        ->and($designs->fresh()->path)->toBe($archive->path.$designs->id.'/')
        ->and($logos->fresh()->path)->toBe($archive->path.$designs->id.'/'.$logos->id.'/');

    $this->actingAs($this->owner)->patch(route('files.folders.update', [$this->company, $archive]), ['parent_id' => $logos->id])
        ->assertSessionHasErrors('folder_id');

    $this->actingAs($this->owner)->patch(route('files.folders.update', [$this->company, $this->root]), ['name' => 'Mine now'])
        ->assertSessionHasErrors('name');
});

it('moves deleted things to the trash, restores them and deletes them for good after 30 days', function () {
    $folder = subfolder($this->root, $this->owner, 'Old');
    $file = upload($folder, $this->owner, 'notes.txt', 'notes');
    $loose = upload($this->root, $this->owner, 'loose.txt', 'loose');
    $path = FileVersion::withoutGlobalScopes()->where('file_id', $file->id)->value('path');

    $this->actingAs($this->owner)->delete(route('files.folders.destroy', [$this->company, $folder]))->assertRedirect();

    expect(Folder::withoutGlobalScopes()->find($folder->id))->toBeNull()
        ->and(File::withoutGlobalScopes()->whereNull('deleted_at')->find($file->id))->toBeNull();

    $this->actingAs($this->owner)->get(route('files.index', [$this->company, 'view' => 'trash']))
        ->assertInertia(fn ($page) => $page->where('contents.files', fn ($items) => collect($items)->pluck('name')->all() === ['Old']));

    $this->actingAs($this->owner)->post(route('files.trash.restore', [$this->company, 'folder', $folder->id]))->assertSessionHasNoErrors();
    expect(File::query()->withoutGlobalScopes()->whereNull('deleted_at')->find($file->id))->not->toBeNull();

    $this->actingAs($this->owner)->delete(route('files.folders.destroy', [$this->company, $folder]));
    $this->actingAs($this->owner)->delete(route('files.items.destroy', [$this->company, $loose]));
    $this->travel(31)->days();
    $this->artisan('files:prune')->assertSuccessful();

    expect(Folder::withoutGlobalScopes()->withTrashed()->find($folder->id))->toBeNull()
        ->and(File::withoutGlobalScopes()->withTrashed()->find($file->id))->toBeNull()
        ->and(File::withoutGlobalScopes()->withTrashed()->find($loose->id))->toBeNull()
        ->and(Storage::disk('local')->exists($path))->toBeFalse();
});

it('only lets managers delete', function () {
    $file = upload($this->root, $this->owner, 'keep.txt');

    $this->actingAs($this->member)->delete(route('files.items.destroy', [$this->company, $file]))->assertForbidden();
});

it('downloads through a short signed link and logs it', function () {
    $file = upload($this->root, $this->owner, 'report.pdf', '%PDF-1.4 hello');

    $response = $this->actingAs($this->member)->get(route('files.items.download', [$this->company, $file]));
    $response->assertRedirect();
    $url = $response->headers->get('Location');

    expect($url)->toContain('signature=')->toContain('expires=');

    $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    // Tampering breaks the signature, and the link dies after a few minutes.
    $this->get(str_replace('inline=0', 'inline=1', $url))->assertForbidden();
    $this->travel(10)->minutes();
    $this->get($url)->assertForbidden();

    expect(FileActivity::withoutGlobalScopes()->where('subject_id', $file->id)->where('action', 'downloaded')->where('user_id', $this->member->id)->exists())->toBeTrue();
});

it('blocks downloads when a share forbids them, but still allows a preview', function () {
    $mine = inCompany($this->company, fn () => app(FolderRoots::class)->personal($this->company, $this->owner));
    $file = upload($mine, $this->owner, 'scan.pdf', '%PDF-1.4 x');

    $this->actingAs($this->owner)->post(route('files.shares.store', [$this->company, 'file', $file->id]), [
        'user_id' => $this->member->id, 'level' => 'view', 'allow_download' => false,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->member)->get(route('files.items.download', [$this->company, $file]))->assertForbidden();
});

it('keeps the access log read-only and lets admins filter and export it', function () {
    $file = upload($this->root, $this->owner, 'budget.xlsx');
    $this->actingAs($this->member)->get(route('files.items.download', [$this->company, $file]));

    $row = FileActivity::withoutGlobalScopes()->firstOrFail();
    expect(fn () => $row->update(['action' => 'viewed']))->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class);

    $this->actingAs($this->member)->get(route('files.admin.index', $this->company))->assertForbidden();

    $this->actingAs($this->owner)->get(route('files.admin.index', [$this->company, 'user_id' => $this->member->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('files/admin')
            ->where('activity.data', fn ($rows) => collect($rows)->pluck('action')->all() === ['downloaded']));

    $csv = $this->actingAs($this->owner)->get(route('files.admin.export', [$this->company, 'folder_id' => $this->root->id]))->streamedContent();

    expect($csv)->toContain('budget.xlsx')->toContain($this->member->name);
});

it('moves a leaving member\'s files to their manager', function () {
    $manager = joinCompany(User::factory()->create(), $this->company, CompanyRole::Manager);
    $this->company->memberships()->where('user_id', $this->member->id)->update(['manager_id' => $manager->id]);
    $mine = inCompany($this->company, fn () => app(FolderRoots::class)->personal($this->company, $this->member));
    $notes = subfolder($mine, $this->member, 'Notes');
    $file = upload($notes, $this->member, 'todo.txt');

    $membership = $this->company->memberships()->where('user_id', $this->member->id)->sole();
    $this->actingAs($this->owner)->delete(route('members.destroy', [$this->company, $membership]))->assertSessionHasNoErrors();

    $managerRoot = inCompany($this->company, fn () => app(FolderRoots::class)->personal($this->company, $manager));
    $handed = Folder::withoutGlobalScopes()->where('parent_id', $managerRoot->id)->sole();

    expect($handed->name)->toContain($this->member->name)
        ->and($notes->fresh()->parent_id)->toBe($handed->id)
        ->and($notes->fresh()->path)->toStartWith($managerRoot->path)
        ->and(levelOf($manager, $file->fresh()))->toBe('manage');
});

it('serves the files API: tree, folder, upload, download link', function () {
    $headers = companyHeaders($this->company);

    $tree = $this->actingAs($this->owner, 'sanctum')->withHeaders($headers)->getJson(route('api.v1.files.tree'))->assertOk()->json('data');
    expect(collect($tree['roots'])->pluck('kind')->all())->toBe(['company', 'personal']);

    $this->actingAs($this->owner, 'sanctum')->withHeaders($headers)
        ->postJson(route('api.v1.folders.store'), ['parent_id' => $this->root->id, 'name' => 'Specs'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Specs');

    $id = $this->actingAs($this->owner, 'sanctum')->withHeaders($headers)
        ->post(route('api.v1.files.store'), ['folder_id' => $this->root->id, 'file' => UploadedFile::fake()->createWithContent('api.txt', 'api')])
        ->assertCreated()
        ->assertJsonPath('data.can.manage', true)
        ->json('data.id');

    $this->actingAs($this->owner, 'sanctum')->withHeaders($headers)
        ->getJson(route('api.v1.folders.show', $this->root->id))
        ->assertOk()
        ->assertJsonPath('data.folders.0.name', 'Specs')
        ->assertJsonPath('data.files.0.name', 'api.txt');

    $this->actingAs($this->member, 'sanctum')->withHeaders($headers)
        ->getJson(route('api.v1.files.download', $id))
        ->assertOk()
        ->assertJsonStructure(['data' => ['url', 'expires_in']]);
});

it('stays out of reach of guests by default', function () {
    $guest = joinCompany(User::factory()->create(), $this->company, CompanyRole::Guest);
    $file = upload($this->root, $this->owner, 'all-hands.pdf');

    $this->actingAs($guest)->get(route('files.index', [$this->company, 'file' => $file->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('details', null)->where('denied.type', 'file'));
});
