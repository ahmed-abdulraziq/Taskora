<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\AccessRequest;
use App\Domain\Files\Models\File;
use App\Domain\Files\Notifications\AccessRequested;
use App\Domain\Files\Notifications\AccessReviewed;
use App\Domain\Files\Notifications\ItemShared;
use App\Domain\Files\Support\FolderRoots;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Notification::fake();
    [$this->owner, $this->company] = memberOf();
    $this->member = joinCompany(User::factory()->create(), $this->company);
    $this->project = makeProject($this->company, $this->owner);
    $this->projectRoot = inCompany($this->company, fn () => app(FolderRoots::class)->project($this->project));
});

/**
 * Shares a file with an outside email and returns the link from the email.
 */
function shareOutside($test, File $file, array $extra = []): string
{
    $test->actingAs($test->owner)->post(route('files.shares.store', [$test->company, 'file', $file->id]), [
        'email' => 'client@example.com', 'level' => 'view', ...$extra,
    ])->assertSessionHasNoErrors();

    $link = null;
    Notification::assertSentOnDemand(ItemShared::class, function (ItemShared $n, array $channels, AnonymousNotifiable $notifiable) use (&$link) {
        $link = $n->url;

        return $notifiable->routes['mail'] === 'client@example.com';
    });

    return $link;
}

it('shares with an outside email through a link that expires', function () {
    $file = upload($this->projectRoot, $this->owner, 'proposal.pdf', '%PDF-1.4 proposal');
    $link = shareOutside($this, $file, ['expires_at' => now()->addDay()->toDateString()]);

    $grant = AccessGrant::withoutGlobalScopes()->sole();
    expect($grant->user_id)->toBeNull()
        ->and($grant->email)->toBe('client@example.com')
        ->and($link)->not->toContain($grant->token_hash);

    auth()->logout();

    $this->get($link)->assertOk()->assertInertia(fn ($page) => $page
        ->component('files/shared')
        ->where('files.0.name', 'proposal.pdf'));

    $token = basename(parse_url($link, PHP_URL_PATH));
    $this->get(route('files.shared.download', [$token, $file->id]))->assertRedirect();

    $this->travel(2)->days();
    $this->get($link)->assertStatus(410);
});

it('refuses edit rights for outside emails and stops links when sharing outside is off', function () {
    $file = upload($this->projectRoot, $this->owner, 'proposal.pdf');

    $this->actingAs($this->owner)->post(route('files.shares.store', [$this->company, 'file', $file->id]), [
        'email' => 'client@example.com', 'level' => 'edit',
    ])->assertSessionHasErrors('level');

    $link = shareOutside($this, $file);

    $this->actingAs($this->member)->post(route('files.admin.settings', $this->company), ['external_sharing' => false])->assertForbidden();
    $this->actingAs($this->owner)->post(route('files.admin.settings', $this->company), ['external_sharing' => false])->assertSessionHasNoErrors();

    auth()->logout();
    $this->get($link)->assertStatus(410);

    $this->actingAs($this->owner)->post(route('files.shares.store', [$this->company, 'file', $file->id]), [
        'email' => 'someone@example.com', 'level' => 'view',
    ])->assertSessionHasErrors('email');
});

it('shares an email that belongs to a member with the member', function () {
    $file = upload($this->projectRoot, $this->owner, 'proposal.pdf');

    $this->actingAs($this->owner)->post(route('files.shares.store', [$this->company, 'file', $file->id]), [
        'email' => strtoupper($this->member->email), 'level' => 'edit',
    ])->assertSessionHasNoErrors();

    expect(AccessGrant::withoutGlobalScopes()->sole()->user_id)->toBe($this->member->id)
        ->and(levelOf($this->member, $file))->toBe('edit');
    Notification::assertSentTo($this->member, ItemShared::class);
});

it('keeps an outside link inside the shared folder', function () {
    $shared = subfolder($this->projectRoot, $this->owner, 'Deliverables');
    $inside = upload($shared, $this->owner, 'final.pdf');
    $outside = upload($this->projectRoot, $this->owner, 'internal.pdf');

    $this->actingAs($this->owner)->post(route('files.shares.store', [$this->company, 'folder', $shared->id]), ['email' => 'client@example.com', 'level' => 'view']);
    $link = null;
    Notification::assertSentOnDemand(ItemShared::class, function (ItemShared $n) use (&$link) {
        $link = $n->url;

        return true;
    });
    $token = basename(parse_url($link, PHP_URL_PATH));
    auth()->logout();

    $this->get(route('files.shared.download', [$token, $inside->id]))->assertRedirect();
    $this->get(route('files.shared.download', [$token, $outside->id]))->assertNotFound();
});

it('lets someone ask for access and the project lead approve it', function () {
    $file = upload($this->projectRoot, $this->owner, 'roadmap.pdf');

    expect(levelOf($this->member, $file))->toBeNull();

    $this->actingAs($this->member)->post(route('files.requests.store', [$this->company, 'file', $file->id]), [
        'level' => 'view', 'message' => 'For the client call',
    ])->assertSessionHasNoErrors();

    $request = AccessRequest::withoutGlobalScopes()->sole();
    Notification::assertSentTo($this->owner, AccessRequested::class);

    $this->actingAs($this->owner)->get(route('approvals.index', $this->company))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('accessRequests.0.id', $request->id)->where('accessRequests.0.item.name', 'roadmap.pdf'));

    // Someone who doesn't manage the file can't decide.
    $other = joinCompany(User::factory()->create(), $this->company);
    $this->actingAs($other)->post(route('files.requests.approve', [$this->company, $request]))->assertForbidden();

    $this->actingAs($this->owner)->post(route('files.requests.approve', [$this->company, $request]))->assertSessionHasNoErrors();

    expect($request->fresh()->status->value)->toBe('approved')
        ->and(levelOf($this->member, $file))->toBe('view');
    Notification::assertSentTo($this->member, AccessReviewed::class);
});

it('lets a reviewer reject a request', function () {
    $file = upload($this->projectRoot, $this->owner, 'roadmap.pdf');
    $this->actingAs($this->member)->post(route('files.requests.store', [$this->company, 'file', $file->id]), ['level' => 'edit']);
    $request = AccessRequest::withoutGlobalScopes()->sole();

    $this->actingAs($this->owner)->post(route('files.requests.reject', [$this->company, $request]))->assertSessionHasNoErrors();

    expect($request->fresh()->status->value)->toBe('rejected')
        ->and(levelOf($this->member, $file))->toBeNull();

    $this->actingAs($this->owner)->post(route('files.requests.approve', [$this->company, $request]))->assertSessionHasErrors('request');
});

it('doesn\'t take requests for access someone already has', function () {
    $file = upload(companyRoot($this->company), $this->owner, 'handbook.pdf');

    $this->actingAs($this->member)->post(route('files.requests.store', [$this->company, 'file', $file->id]), ['level' => 'view'])
        ->assertSessionHasErrors('level');
});

it('shows the Approvals menu with the number of waiting requests', function () {
    $file = upload($this->projectRoot, $this->owner, 'roadmap.pdf');
    $this->actingAs($this->member)->post(route('files.requests.store', [$this->company, 'file', $file->id]), ['level' => 'view']);

    $this->actingAs($this->owner)->get(route('files.index', $this->company))
        ->assertInertia(fn ($page) => $page->where('approvals.pending', 1));

    $this->actingAs($this->member)->get(route('files.index', $this->company))
        ->assertInertia(fn ($page) => $page->where('approvals', null));
});

it('attaches files to a task in the project folder, with the project\'s access', function () {
    $task = makeTask($this->project, $this->owner);
    addToProject($this->project, $this->member);
    $outsider = joinCompany(User::factory()->create(), $this->company);

    $this->actingAs($this->member)->post(route('tasks.attachments.store', [$this->company, $task]), [
        'files' => [UploadedFile::fake()->createWithContent('mockup.png', 'png')],
    ])->assertSessionHasNoErrors();

    $file = File::withoutGlobalScopes()->sole();

    expect($file->task_id)->toBe($task->id)
        ->and($file->folder->name)->toBe('VTX-1')
        ->and($file->folder->parent_id)->toBe($this->projectRoot->id)
        ->and(levelOf($this->owner, $file))->toBe('manage')
        ->and(levelOf($outsider, $file))->toBeNull();

    $this->actingAs($this->member)->get(route('projects.show', [$this->company, $this->project, 'task' => 'VTX-1']))
        ->assertInertia(fn ($page) => $page->where('drawer.attachments.0.name', 'mockup.png'));

    $this->actingAs($outsider)->post(route('tasks.attachments.store', [$this->company, $task]), [
        'files' => [UploadedFile::fake()->createWithContent('x.png', 'x')],
    ])->assertForbidden();

    $this->actingAs($this->member, 'sanctum')->withHeaders(companyHeaders($this->company))
        ->getJson(route('api.v1.tasks.attachments.index', $task->id))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'mockup.png');
});

it('lets a Guest share nothing and see only what is named', function () {
    $guest = joinCompany(User::factory()->create(), $this->company, CompanyRole::Guest);
    $file = upload($this->projectRoot, $this->owner, 'brief.pdf');
    $this->actingAs($this->owner)->post(route('files.shares.store', [$this->company, 'file', $file->id]), ['user_id' => $guest->id, 'level' => 'view']);

    $this->actingAs($guest)->post(route('files.shares.store', [$this->company, 'file', $file->id]), ['user_id' => $this->member->id, 'level' => 'view'])
        ->assertForbidden();
});
