<?php

use App\Domain\Collaboration\Models\Activity;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\GitHub\Models\GitHubConnection;
use App\Domain\GitHub\Models\GitHubLink;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

/*
| T-505: each company's own GitHub sends pushes and pull requests, signed
| with the company's secret; those that name a task are linked to it, and
| a merged pull request can move its tasks.
*/

beforeEach(function () {
    [$this->owner, $this->company] = memberOf();
    $this->admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);
    $this->member = joinCompany(User::factory()->create(), $this->company);
    $this->guest = joinCompany(User::factory()->create(), $this->company, CompanyRole::Guest);

    $this->project = makeProject($this->company, $this->owner, ['name' => 'Website', 'key' => 'WEB']);
    addToProject($this->project, $this->member);
    addToProject($this->project, $this->guest);
    $this->task = makeTask($this->project, $this->owner, ['title' => 'Sign-in page']);
    $this->other = makeTask($this->project, $this->owner, ['title' => 'Footer']);
    $this->done = TaskStatus::withoutGlobalScopes()->where('project_id', $this->project->id)->where('category', 'done')->value('id');
});

/**
 * Turns GitHub on for the company and returns its secret.
 */
function turnOnGitHub(User $by): string
{
    $response = test()->actingAs($by)->post(route('integrations.github.enable', test()->company))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('githubSecret');
    $secret = session(SessionKey::FLASH_DATA)['githubSecret'] ?? null;
    expect($secret)->toBeString()->toHaveLength(40);

    return $secret;
}

function githubHook(): GitHubConnection
{
    return GitHubConnection::withoutGlobalScopes()->where('company_id', test()->company->id)->firstOrFail();
}

/**
 * Sends a delivery the way GitHub does.
 *
 * @param  array<string, mixed>  $payload
 */
function deliver(string $event, array $payload, string $secret, ?string $hook = null, ?string $id = null): TestResponse
{
    $body = json_encode($payload);

    return test()->call('POST', route('webhooks.github', ['hook' => $hook ?? githubHook()->hook_id]), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_GITHUB_EVENT' => $event,
        'HTTP_X_GITHUB_DELIVERY' => $id ?? (string) Str::uuid(),
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret),
    ], $body);
}

/**
 * @return array<string, mixed>
 */
function pullRequest(int $number, string $title, array $pr = [], string $action = 'opened'): array
{
    return [
        'action' => $action,
        'number' => $number,
        'repository' => ['full_name' => 'acme/website'],
        'pull_request' => [
            'number' => $number,
            'title' => $title,
            'body' => null,
            'html_url' => "https://github.com/acme/website/pull/{$number}",
            'state' => 'open',
            'draft' => false,
            'merged' => false,
            'user' => ['login' => 'mona'],
            'head' => ['ref' => 'feature/sign-in'],
            'updated_at' => '2026-12-20T10:00:00Z',
            ...$pr,
        ],
    ];
}

it('lets Owners and Admins turn GitHub on, with a secret shown once', function () {
    $secret = turnOnGitHub($this->admin);
    $hook = githubHook();

    expect($hook->secret)->toBe($secret)
        ->and($hook->getAttributes()['secret'])->not->toContain($secret)
        ->and($hook->hook_id)->toMatch('/^[a-z0-9]{32}$/');

    $this->actingAs($this->owner)->get(route('integrations.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page
            ->where('github.saved', true)
            ->where('github.enabled', true)
            ->where('github.webhook_url', route('webhooks.github', ['hook' => $hook->hook_id]))
            ->missing('github.secret'));
    expect(json_encode($this->actingAs($this->owner)->get(route('integrations.index', $this->company))->viewData('page')))->not->toContain($secret);

    // A second "turn on" makes no new secret.
    $this->actingAs($this->owner)->post(route('integrations.github.enable', $this->company))->assertInertiaFlashMissing('githubSecret');
    expect(githubHook()->secret)->toBe($secret);

    foreach ([$this->member, $this->guest] as $user) {
        $this->actingAs($user)->post(route('integrations.github.enable', $this->company))->assertForbidden();
        $this->actingAs($user)->post(route('integrations.github.rotate', $this->company))->assertForbidden();
        $this->actingAs($user)->delete(route('integrations.github.destroy', $this->company))->assertForbidden();
    }

    expect(AuditLog::query()->withoutGlobalScopes()->where('action', 'integration.updated')->where('data->service', 'github')->exists())->toBeTrue()
        ->and(json_encode(AuditLog::query()->withoutGlobalScopes()->pluck('data')))->not->toContain($secret);
});

it('reads only deliveries signed with the company’s current secret', function () {
    $secret = turnOnGitHub($this->owner);
    $payload = pullRequest(7, 'WEB-1: sign-in page');

    deliver('pull_request', $payload, 'wrong-secret')->assertStatus(401);
    deliver('pull_request', $payload, $secret, hook: str_repeat('a', 32))->assertNotFound();
    expect(GitHubLink::withoutGlobalScopes()->count())->toBe(0);

    // GitHub has no session: the address is signed, not CSRF-protected
    // (the CSRF check is off in tests, so this checks the route itself).
    expect(Route::getRoutes()->getByName('webhooks.github')->excludedMiddleware())->toContain(PreventRequestForgery::class);

    deliver('ping', ['zen' => 'Keep it simple.', 'repository' => ['full_name' => 'acme/website']], $secret)->assertOk()->assertJson(['message' => 'pong']);

    // GitHub sends a delivery again if it didn't hear back: read once.
    deliver('pull_request', $payload, $secret, id: 'delivery-1')->assertOk()->assertJson(['tasks' => 1]);
    deliver('pull_request', $payload, $secret, id: 'delivery-1')->assertOk()->assertJson(['message' => 'Already handled.']);

    // A new secret: the old one stops working at once.
    $this->actingAs($this->owner)->post(route('integrations.github.rotate', $this->company))->assertSessionHasNoErrors();
    deliver('pull_request', $payload, $secret)->assertStatus(401);
    deliver('pull_request', $payload, githubHook()->secret)->assertOk();

    // Paused: refused.
    $this->actingAs($this->owner)->post(route('integrations.github.pause', $this->company));
    deliver('pull_request', $payload, githubHook()->secret)->assertNotFound();

    expect(githubHook())->last_event->toBe('pull_request')->last_repository->toBe('acme/website');
});

it('links pull requests and commits that name a task, in this company only', function () {
    $secret = turnOnGitHub($this->owner);

    // Another company with a WEB project of its own.
    [$stranger, $theirs] = memberOf();
    $theirProject = makeProject($theirs, $stranger, ['key' => 'WEB']);
    $theirTask = makeTask($theirProject, $stranger);

    deliver('pull_request', pullRequest(12, 'Sign-in page', ['body' => 'Fixes web-1 and WEB-999', 'head' => ['ref' => 'feature/WEB-2-footer'], 'draft' => true]), $secret)
        ->assertJson(['tasks' => 2]);

    deliver('push', [
        'ref' => 'refs/heads/main',
        'repository' => ['full_name' => 'acme/website'],
        'commits' => [
            ['id' => str_repeat('a1', 20), 'message' => "WEB-1 tidy the form\n\nLonger text", 'url' => 'https://github.com/acme/website/commit/a1', 'author' => ['name' => 'Mona', 'username' => 'mona'], 'timestamp' => '2026-12-20T09:00:00+02:00'],
            ['id' => str_repeat('b2', 20), 'message' => 'Unrelated', 'url' => 'https://github.com/acme/website/commit/b2', 'author' => ['name' => 'Mona'], 'timestamp' => '2026-12-20T09:05:00+02:00'],
            ['id' => 'not-a-sha', 'message' => 'WEB-1', 'url' => 'javascript:alert(1)'],
        ],
    ], $secret)->assertJson(['tasks' => 1]);

    $links = GitHubLink::withoutGlobalScopes()->orderBy('id')->get();
    expect($links)->toHaveCount(3)
        ->and($links->pluck('task_id')->all())->toBe([$this->task->id, $this->other->id, $this->task->id])
        ->and($links->pluck('company_id')->unique()->all())->toBe([$this->company->id])
        ->and($links[0])->kind->value->toBe('pull_request')->state->toBe('draft')->external_id->toBe('12')->author->toBe('mona')
        ->and($links[2])->kind->value->toBe('commit')->title->toBe('WEB-1 tidy the form')->branch->toBe('main');
    expect(GitHubLink::withoutGlobalScopes()->where('task_id', $theirTask->id)->exists())->toBeFalse();

    // Edited: updated, not linked twice.
    deliver('pull_request', pullRequest(12, 'Sign-in page, ready', ['body' => 'Fixes WEB-1', 'head' => ['ref' => 'feature/WEB-2-footer']], 'ready_for_review'), $secret);
    expect(GitHubLink::withoutGlobalScopes()->count())->toBe(3)
        ->and(GitHubLink::withoutGlobalScopes()->first())->state->toBe('open')->title->toBe('Sign-in page, ready');

    // Staff see them in the drawer; Guests don't.
    $drawer = fn (User $user) => $this->actingAs($user)
        ->get(route('projects.show', [$this->company, $this->project]).'?task='.$this->task->ref)
        ->viewData('page')['props']['drawer'];

    expect($drawer($this->member)['github'])->toHaveCount(2)
        ->and($drawer($this->member)['github'][0])->toMatchArray(['kind' => 'pull_request', 'number' => 12, 'repository' => 'acme/website', 'state' => 'open'])
        ->and($drawer($this->member)['github'][1])->toMatchArray(['kind' => 'commit', 'sha' => 'a1a1a1a'])
        ->and($drawer($this->guest)['github'])->toBe([])
        ->and(collect($drawer($this->member)['activity'])->where('event', 'github.linked')->first()['properties'])
        ->toMatchArray(['via' => 'github', 'repository' => 'acme/website']);
});

it('moves a merged pull request’s tasks to the status the project picked', function () {
    $secret = turnOnGitHub($this->owner);

    // Only one of the project's own statuses can be picked.
    $foreign = TaskStatus::withoutGlobalScopes()->where('project_id', '!=', $this->project->id)->value('id')
        ?? TaskStatus::withoutGlobalScopes()->where('project_id', makeProject($this->company, $this->owner, ['key' => 'APP'])->id)->value('id');
    $this->actingAs($this->owner)->patch(route('projects.update', [$this->company, $this->project]), ['github_merge_status_id' => $foreign])
        ->assertSessionHasErrors('github_merge_status_id');
    $this->actingAs($this->owner)->patch(route('projects.update', [$this->company, $this->project]), ['github_merge_status_id' => $this->done])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->get(route('projects.settings', [$this->company, $this->project]))
        ->assertInertia(fn (Assert $page) => $page->where('githubConnected', true)->where('project.github_merge_status_id', $this->done));

    deliver('pull_request', pullRequest(30, 'WEB-1 sign-in'), $secret);
    // The title loses the reference before the merge; the task still moves.
    deliver('pull_request', pullRequest(30, 'Sign-in', [
        'state' => 'closed', 'merged' => true, 'merged_at' => '2026-12-21T12:00:00Z',
    ], 'closed'), $secret)->assertJson(['tasks' => 1]);

    $task = Task::query()->withoutGlobalScopes()->find($this->task->id);
    expect($task->status_id)->toBe($this->done)
        ->and($task->completed_at)->not->toBeNull()
        ->and(GitHubLink::withoutGlobalScopes()->first()->state)->toBe('merged');

    $events = Activity::query()->withoutGlobalScopes()->where('task_id', $this->task->id)->orderBy('id')->get();
    expect($events->pluck('event')->all())->toContain('github.merged', 'task.status')
        ->and($events->firstWhere('event', 'task.status')->properties['via'] ?? null)->toBe('github')
        ->and($events->firstWhere('event', 'task.status')->user_id)->toBeNull();

    // Closed without merging: nothing moves.
    deliver('pull_request', pullRequest(31, 'WEB-2 footer', ['state' => 'closed'], 'closed'), $secret);
    expect(Task::query()->withoutGlobalScopes()->find($this->other->id)->status_id)->not->toBe($this->done);
});

it('leaves tasks where they are when the project picked no status', function () {
    $secret = turnOnGitHub($this->owner);
    $before = $this->task->status_id;

    deliver('pull_request', pullRequest(40, 'WEB-1', ['state' => 'closed', 'merged' => true], 'closed'), $secret)->assertOk();

    expect(Task::query()->withoutGlobalScopes()->find($this->task->id)->status_id)->toBe($before)
        ->and(GitHubLink::withoutGlobalScopes()->first()->state)->toBe('merged');

    // Removing GitHub keeps the links; its address stops answering.
    $hook = githubHook()->hook_id;
    $this->actingAs($this->owner)->delete(route('integrations.github.destroy', $this->company))->assertSessionHasNoErrors();
    expect(GitHubLink::withoutGlobalScopes()->count())->toBe(1);
    deliver('pull_request', pullRequest(41, 'WEB-1'), $secret, hook: $hook)->assertNotFound();
});
