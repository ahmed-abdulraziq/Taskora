<?php

use App\Domain\Collaboration\Actions\RemindDueTasks;
use App\Domain\Collaboration\Actions\SendNotificationDigests;
use App\Domain\Collaboration\Events\ProjectChanged;
use App\Domain\Collaboration\Models\Activity;
use App\Domain\Collaboration\Models\Comment;
use App\Domain\Collaboration\Notifications\NotificationDigest;
use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Collaboration\Support\ProjectChannels;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    [$this->owner, $this->company] = memberOf();
    $this->member = joinCompany(User::factory()->create(['name' => 'Mona Member']), $this->company);
    $this->viewer = joinCompany(User::factory()->create(['name' => 'Vera Viewer']), $this->company);
    $this->outsider = joinCompany(User::factory()->create(['name' => 'Omar Outsider']), $this->company);

    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->member);
    addToProject($this->project, $this->viewer, ProjectRole::Viewer);
    $this->task = makeTask($this->project, $this->owner, ['title' => 'Ship the beta']);
});

/**
 * Posts a comment on a task and returns it.
 *
 * @param  array<int, int>  $mentions
 */
function commentOn(Task $task, User $by, string $body, array $mentions = []): Comment
{
    test()->actingAs($by)->post(route('tasks.comments.store', [$task->company, $task]), [
        'body' => $body,
        'mention_ids' => $mentions,
    ])->assertSessionHasNoErrors();

    return Comment::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

/**
 * The person's work notifications of one type, newest first.
 *
 * @return Collection<int, DatabaseNotification>
 */
function notificationsOf(User $user, string $type): Collection
{
    return $user->notifications()->where('type', $type)->get();
}

it('posts comments with mentions that notify only people on the project', function () {
    $comment = commentOn($this->task, $this->owner, 'مراجعة please @Mona', [$this->member->id, $this->outsider->id, $this->owner->id]);

    expect($comment->task_id)->toBe($this->task->id)
        ->and($comment->mentions()->pluck('users.id')->all())->toBe([$this->member->id])
        ->and(notificationsOf($this->member, 'comment.mentioned'))->toHaveCount(1)
        ->and(notificationsOf($this->member, 'comment.mentioned')->first()->data)->toMatchArray([
            'company_id' => $this->company->id,
            'project_key' => 'VTX',
            'number' => $this->task->number,
            'by' => $this->owner->name,
        ])
        ->and(notificationsOf($this->outsider, 'comment.mentioned'))->toHaveCount(0)
        ->and(notificationsOf($this->owner, 'comment.mentioned'))->toHaveCount(0);

    $this->actingAs($this->member)
        ->get(route('projects.show', [$this->company, $this->project]).'?task='.$this->task->ref)
        ->assertInertia(fn ($page) => $page
            ->where('drawer.canComment', true)
            ->where('drawer.comments.0.body', 'مراجعة please @Mona')
            ->where('drawer.comments.0.mentions.0.id', $this->member->id)
            ->where('drawer.comments.0.can.edit', false)
            ->where('drawer.activity.0.event', 'comment.created'));
});

it('keeps comments with files and refuses empty ones', function () {
    $this->actingAs($this->member)->post(route('tasks.comments.store', [$this->company, $this->task]), [
        'body' => '',
        'files' => [UploadedFile::fake()->createWithContent('spec.pdf', 'pdf')],
    ])->assertSessionHasNoErrors();

    $comment = Comment::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    expect($comment->files()->pluck('name')->all())->toBe(['spec.pdf'])
        ->and($comment->files()->first()->task_id)->toBe($this->task->id);

    $this->actingAs($this->member)->post(route('tasks.comments.store', [$this->company, $this->task]), ['body' => '  '])
        ->assertSessionHasErrors('body');
});

it('lets authors edit their comments, marked as edited, and managers remove any', function () {
    $comment = commentOn($this->task, $this->member, 'First draft');

    $this->actingAs($this->viewer)->patch(route('comments.update', [$this->company, $comment]), ['body' => 'Hijack'])->assertForbidden();
    $this->actingAs($this->owner)->patch(route('comments.update', [$this->company, $comment]), ['body' => 'Hijack'])->assertForbidden();

    $this->actingAs($this->member)->patch(route('comments.update', [$this->company, $comment]), [
        'body' => 'Second draft @Vera',
        'mention_ids' => [$this->viewer->id],
    ])->assertSessionHasNoErrors();

    expect($comment->fresh()->body)->toBe('Second draft @Vera')
        ->and($comment->fresh()->edited_at)->not->toBeNull()
        ->and(notificationsOf($this->viewer, 'comment.mentioned'))->toHaveCount(1);

    // The same mention again does not notify twice.
    $this->actingAs($this->member)->patch(route('comments.update', [$this->company, $comment]), [
        'body' => 'Third draft @Vera',
        'mention_ids' => [$this->viewer->id],
    ]);
    expect(notificationsOf($this->viewer, 'comment.mentioned'))->toHaveCount(1);

    $this->actingAs($this->viewer)->delete(route('comments.destroy', [$this->company, $comment]))->assertForbidden();
    $this->actingAs($this->owner)->delete(route('comments.destroy', [$this->company, $comment]))->assertRedirect();
    expect(Comment::query()->withoutGlobalScopes()->whereKey($comment->id)->exists())->toBeFalse();
});

it('lets viewers comment but closes comments on archived projects and to outsiders', function () {
    commentOn($this->task, $this->viewer, 'Looks good');

    $this->actingAs($this->outsider)->post(route('tasks.comments.store', [$this->company, $this->task]), ['body' => 'Hi'])
        ->assertForbidden();

    $this->actingAs($this->owner)->post(route('projects.archive', [$this->company, $this->project]));

    $this->actingAs($this->member)->post(route('tasks.comments.store', [$this->company, $this->task]), ['body' => 'Late'])
        ->assertForbidden();
    $this->actingAs($this->member)->post(route('projects.comments.store', [$this->company, $this->project]), ['body' => 'Late'])
        ->assertForbidden();
});

it('logs every change to a task, in words both languages can show', function () {
    $statuses = TaskStatus::withoutGlobalScopes()->where('project_id', $this->project->id)->orderBy('position')->get()->keyBy(fn ($s) => $s->category->value);
    $this->actingAs($this->owner)->post(route('projects.labels.store', [$this->company, $this->project]), ['name' => 'urgent', 'color' => 'red']);
    $label = $this->project->labels()->withoutGlobalScopes()->sole();

    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $this->task]), [
        'title' => 'Ship the beta now',
        'priority' => 'high',
        'due_on' => '2027-01-10',
        'assignee_ids' => [$this->member->id],
        'label_ids' => [$label->id],
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('tasks.move', [$this->company, $this->task]), ['status_id' => $statuses['done']->id])->assertSessionHasNoErrors();

    $log = Activity::query()->withoutGlobalScopes()->where('task_id', $this->task->id)->orderBy('id')->get();

    expect($log->pluck('event')->all())->toContain(
        ActivityLog::TASK_CREATED, ActivityLog::TASK_FIELD, ActivityLog::TASK_ASSIGNED, ActivityLog::TASK_LABELS, ActivityLog::TASK_STATUS,
    )
        ->and($log->every(fn (Activity $a) => $a->user_id === $this->owner->id))->toBeTrue()
        ->and($log->firstWhere('event', ActivityLog::TASK_STATUS)->properties)->toMatchArray(['from' => 'To do', 'to' => 'Done'])
        ->and($log->firstWhere('event', ActivityLog::TASK_ASSIGNED)->properties)->toMatchArray(['users' => ['Mona Member']])
        ->and($log->firstWhere('event', ActivityLog::TASK_LABELS)->properties)->toMatchArray(['added' => ['urgent']])
        ->and($log->where('event', ActivityLog::TASK_FIELD)->pluck('properties.field')->all())->toContain('title', 'priority', 'due_on');

    $this->actingAs($this->owner)
        ->get(route('projects.activity', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page
            ->component('projects/show')
            ->where('view', 'activity')
            ->where('activity.items.0.event', ActivityLog::TASK_STATUS)
            ->where('activity.items.0.task.ref', $this->task->ref)
            ->where('tasks', []));
});

it('notifies people when they are assigned, but not when they assign themselves', function () {
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $this->task]), [
        'assignee_ids' => [$this->member->id, $this->owner->id],
    ])->assertSessionHasNoErrors();

    expect(notificationsOf($this->member, 'task.assigned'))->toHaveCount(1)
        ->and(notificationsOf($this->owner, 'task.assigned'))->toHaveCount(0);

    // Staying assigned is not news.
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $this->task]), [
        'assignee_ids' => [$this->member->id],
    ]);
    expect(notificationsOf($this->member, 'task.assigned'))->toHaveCount(1);
});

it('reminds assignees once when a task is due soon, and again for a new date', function () {
    // A Wednesday: reminders go out on work days only.
    $this->travelTo(Carbon::parse('2026-12-16 09:00', 'Africa/Cairo'));
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $this->task]), [
        'assignee_ids' => [$this->member->id],
        'due_on' => today()->addDay()->toDateString(),
    ]);
    $later = makeTask($this->project, $this->owner, ['title' => 'Later', 'due_on' => today()->addDays(5)->toDateString()]);
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $later]), ['assignee_ids' => [$this->member->id]]);

    expect(app(RemindDueTasks::class)->handle())->toBe(1)
        ->and(notificationsOf($this->member, 'task.due_soon'))->toHaveCount(1)
        ->and(app(RemindDueTasks::class)->handle())->toBe(0);

    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $this->task]), ['due_on' => today()->toDateString()]);
    expect(app(RemindDueTasks::class)->handle())->toBe(1);
});

it('emails one digest of what stays unread, as each person chose', function () {
    $second = makeTask($this->project, $this->owner, ['title' => 'Write the docs']);
    commentOn($this->task, $this->owner, 'Over to you @Mona', [$this->member->id]);
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $second]), ['assignee_ids' => [$this->member->id, $this->viewer->id]]);

    $this->actingAs($this->viewer)->put(route('notification-settings.update'), [
        'assigned' => ['app' => true, 'mail' => false],
        'mentioned' => ['app' => true, 'mail' => true],
        'due_soon' => ['app' => true, 'mail' => true],
        'meeting' => ['app' => true, 'mail' => true],
        'repository' => ['app' => true, 'mail' => false],
    ])->assertSessionHasNoErrors();

    Notification::fake();
    expect(app(SendNotificationDigests::class)->handle())->toBe(0);

    $this->travel(11)->minutes();
    expect(app(SendNotificationDigests::class)->handle())->toBe(1);

    Notification::assertSentTo($this->member, NotificationDigest::class, fn (NotificationDigest $digest) => count($digest->items) === 2
        // Sentences, not the names of missing translations.
        && ! str_contains(implode(' ', $digest->toMail($this->member)->introLines), 'collaboration.mail'));
    Notification::assertNotSentTo($this->viewer, NotificationDigest::class);

    expect(app(SendNotificationDigests::class)->handle())->toBe(0);
});

it('saves notification choices, with email only when the app one is on', function () {
    $this->actingAs($this->member)->put(route('notification-settings.update'), [
        'assigned' => ['app' => false, 'mail' => true],
        'mentioned' => ['app' => true, 'mail' => false],
        'due_soon' => ['app' => true, 'mail' => true],
        'meeting' => ['app' => false, 'mail' => false],
        'repository' => ['app' => true, 'mail' => false],
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->member)->get(route('notification-settings.edit'))
        ->assertInertia(fn ($page) => $page
            ->component('settings/notifications')
            ->where('preferences.assigned', ['app' => false, 'mail' => false])
            ->where('preferences.mentioned', ['app' => true, 'mail' => false])
            ->where('preferences.meeting', ['app' => false, 'mail' => false]));

    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $this->task]), ['assignee_ids' => [$this->member->id]]);
    expect(notificationsOf($this->member, 'task.assigned'))->toHaveCount(0);
});

it('keeps the bell to the current company and opens what a notification is about', function () {
    [$otherOwner, $other] = memberOf();
    joinCompany($this->member, $other);
    $elsewhere = makeProject($other, $otherOwner, ['key' => 'ELS']);
    addToProject($elsewhere, $this->member);
    $foreign = makeTask($elsewhere, $otherOwner);

    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $this->task]), ['assignee_ids' => [$this->member->id]]);
    $this->actingAs($otherOwner)->patch(route('tasks.update', [$other, $foreign]), ['assignee_ids' => [$this->member->id]]);

    $here = $this->member->notifications()->where('data->company_id', $this->company->id)->sole();
    $there = $this->member->notifications()->where('data->company_id', $other->id)->sole();

    $this->actingAs($this->member)->get(route('notifications.index', $this->company))
        ->assertInertia(fn ($page) => $page
            ->component('notifications/index')
            ->where('notificationsUnread', 1)
            ->has('notifications.items', 1)
            ->where('notifications.items.0.id', $here->id));

    $this->actingAs($this->member)->post(route('notifications.open', [$this->company, $there->id]))->assertNotFound();
    $this->actingAs($this->member)->post(route('notifications.open', [$this->company, $here->id]))
        ->assertRedirectContains('task='.$this->task->ref);
    expect($here->fresh()->read_at)->not->toBeNull()
        ->and($there->fresh()->read_at)->toBeNull();

    $this->actingAs($this->member)->post(route('notifications.read-all', $this->company))->assertRedirect();
    expect($there->fresh()->read_at)->toBeNull();
});

it('lets only people who can see a project listen to it', function () {
    $channels = app(ProjectChannels::class);
    [$stranger] = memberOf();
    $admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);

    expect($channels->project($this->member, $this->company->id, $this->project->id))->toBeTrue()
        ->and($channels->project($this->viewer, $this->company->id, $this->project->id))->toBeTrue()
        ->and($channels->project($admin, $this->company->id, $this->project->id))->toBeTrue()
        ->and($channels->project($this->outsider, $this->company->id, $this->project->id))->toBeFalse()
        ->and($channels->project($stranger, $this->company->id, $this->project->id))->toBeFalse();
});

it('announces a project’s changes once per request', function () {
    Event::fake([ProjectChanged::class]);

    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $this->task]), [
        'title' => 'Renamed',
        'priority' => 'urgent',
        'assignee_ids' => [$this->member->id],
    ])->assertSessionHasNoErrors();

    Event::assertDispatchedTimes(ProjectChanged::class, 1);
    Event::assertDispatched(ProjectChanged::class, function (ProjectChanged $event) {
        $channels = collect($event->broadcastOn())->map(fn ($c) => $c->name)->all();

        return $channels === ["private-company.{$this->company->id}.project.{$this->project->id}"]
            && in_array('task', $event->kinds, true)
            && $event->taskIds === [$this->task->id];
    });
});

it('shows the project’s files, members and discussion in their own tabs', function () {
    $this->actingAs($this->owner)->post(route('tasks.attachments.store', [$this->company, $this->task]), [
        'files' => [UploadedFile::fake()->createWithContent('plan.pdf', 'plan')],
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->member)->post(route('projects.comments.store', [$this->company, $this->project]), ['body' => 'Kick-off on Sunday'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->member)->get(route('projects.files', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page
            ->where('view', 'files')
            ->where('files.files.0.name', 'plan.pdf')
            ->where('files.files.0.task.ref', $this->task->ref)
            ->where('discussion', null));

    $this->actingAs($this->member)->get(route('projects.members', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page->where('view', 'members')->has('project.members', 3));

    $this->actingAs($this->viewer)->get(route('projects.activity', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page
            ->where('discussion.0.body', 'Kick-off on Sunday')
            ->where('can.comment', true)
            ->where('activity.items.0.event', ActivityLog::COMMENTED));
});
