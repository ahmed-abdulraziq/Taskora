<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Projects\Actions\CalculateProjectProgress;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    [$this->owner, $this->company] = memberOf();
    $this->project = makeProject($this->company, $this->owner);
    $this->statuses = TaskStatus::withoutGlobalScopes()->where('project_id', $this->project->id)->orderBy('position')->get()->keyBy(fn ($s) => $s->category->value);
});

it('numbers tasks per project and finds them by reference', function () {
    $this->actingAs($this->owner)->post(route('tasks.store', [$this->company, $this->project]), ['title' => 'First'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('tasks.store', [$this->company, $this->project]), ['title' => 'Second'])->assertSessionHasNoErrors();
    $other = makeProject($this->company, $this->owner, ['key' => 'OTH']);
    $otherTask = makeTask($other, $this->owner);

    expect(Task::withoutGlobalScopes()->where('project_id', $this->project->id)->orderBy('number')->pluck('number')->all())->toBe([1, 2])
        ->and($otherTask->number)->toBe(1);

    $this->actingAs($this->owner, 'sanctum')->withHeader('X-Company', $this->company->slug)
        ->getJson(route('api.v1.tasks.show', 'VTX-2'))
        ->assertOk()
        ->assertJsonPath('data.title', 'Second')
        ->assertJsonPath('data.ref', 'VTX-2')
        ->assertJsonPath('data.status.category', 'todo');
});

it('sets completed_at when a task enters a done status and clears it when it leaves', function () {
    $task = makeTask($this->project, $this->owner);

    $this->actingAs($this->owner)->post(route('tasks.move', [$this->company, $task]), ['status_id' => $this->statuses['done']->id])->assertSessionHasNoErrors();
    expect($task->fresh()->completed_at)->not->toBeNull();

    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $task]), ['status_id' => $this->statuses['in_progress']->id])->assertSessionHasNoErrors();
    expect($task->fresh()->completed_at)->toBeNull();
});

it('calculates progress from story points, or from task counts without points', function () {
    $a = makeTask($this->project, $this->owner);
    makeTask($this->project, $this->owner);
    makeTask($this->project, $this->owner);
    makeTask($this->project, $this->owner);
    $this->actingAs($this->owner)->post(route('tasks.complete', [$this->company, $a]));

    expect($this->project->fresh()->progress)->toBe(25);

    // With points: 3 of 3 + 1 = 75%.
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $a]), ['story_points' => 3]);
    $b = Task::withoutGlobalScopes()->where('project_id', $this->project->id)->where('number', 2)->sole();
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $b]), ['story_points' => 1]);

    expect($this->project->fresh()->progress)->toBe(75)
        ->and(app(CalculateProjectProgress::class)->handle($this->project->id))->toBe(75);
});

it('leaves subtasks out of progress and allows only one level', function () {
    $parent = makeTask($this->project, $this->owner);
    $this->actingAs($this->owner)->post(route('tasks.store', [$this->company, $this->project]), ['title' => 'Sub', 'parent_id' => $parent->id])
        ->assertSessionHasNoErrors();
    $sub = $parent->subtasks()->withoutGlobalScopes()->sole();

    $this->actingAs($this->owner)->post(route('tasks.complete', [$this->company, $sub]));
    expect($this->project->fresh()->progress)->toBe(0)
        ->and($parent->fresh()->completed_at)->toBeNull();

    $this->actingAs($this->owner)->post(route('tasks.store', [$this->company, $this->project]), ['title' => 'Too deep', 'parent_id' => $sub->id])
        ->assertSessionHasErrors('parent_id');

    $other = makeProject($this->company, $this->owner, ['key' => 'OTH']);
    $this->actingAs($this->owner)->post(route('tasks.store', [$this->company, $other]), ['title' => 'Wrong project', 'parent_id' => $parent->id])
        ->assertSessionHasErrors('parent_id');
});

it('refuses circular dependencies and marks blocked tasks', function () {
    $a = makeTask($this->project, $this->owner, ['title' => 'A']);
    $b = makeTask($this->project, $this->owner, ['title' => 'B']);
    $c = makeTask($this->project, $this->owner, ['title' => 'C']);

    $this->actingAs($this->owner)->post(route('tasks.dependencies.store', [$this->company, $a]), ['depends_on_id' => $b->id])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('tasks.dependencies.store', [$this->company, $b]), ['depends_on_id' => $c->id])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('tasks.dependencies.store', [$this->company, $c]), ['depends_on_id' => $a->id])->assertSessionHasErrors('depends_on_id');
    $this->actingAs($this->owner)->post(route('tasks.dependencies.store', [$this->company, $a]), ['depends_on_id' => $a->id])->assertSessionHasErrors('depends_on_id');

    expect($a->fresh()->isBlocked())->toBeTrue();
    $this->actingAs($this->owner)->post(route('tasks.complete', [$this->company, $b]));
    expect($a->fresh()->isBlocked())->toBeFalse();

    $this->actingAs($this->owner)->delete(route('tasks.dependencies.destroy', [$this->company, $a, $b]))->assertRedirect();
    expect($a->blockers()->count())->toBe(0);
});

it('assigns company members, adding them to the project, and refuses strangers', function () {
    $dev = joinCompany(User::factory()->create(), $this->company);
    $stranger = User::factory()->create();
    $task = makeTask($this->project, $this->owner);

    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $task]), ['assignee_ids' => [$stranger->id]])
        ->assertSessionHasErrors('assignee_ids');
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $task]), ['assignee_ids' => [$dev->id]])
        ->assertSessionHasNoErrors();

    expect($task->assignees()->pluck('users.id')->all())->toBe([$dev->id])
        ->and($this->project->roleOf($dev)?->value)->toBe('member');
});

it('only accepts labels and statuses of the task’s own project', function () {
    $other = makeProject($this->company, $this->owner, ['key' => 'OTH']);
    $foreignStatus = TaskStatus::withoutGlobalScopes()->where('project_id', $other->id)->first();
    $task = makeTask($this->project, $this->owner);

    $this->actingAs($this->owner)->post(route('projects.labels.store', [$this->company, $other]), ['name' => 'urgent', 'color' => 'red']);
    $foreignLabel = $other->labels()->withoutGlobalScopes()->sole();

    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $task]), ['status_id' => $foreignStatus->id])->assertSessionHasErrors('status_id');
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $task]), ['label_ids' => [$foreignLabel->id]])->assertSessionHasErrors('label_ids');
});

it('moves tasks on the board and keeps the column order', function () {
    $todo = $this->statuses['todo'];
    $doing = $this->statuses['in_progress'];
    $a = makeTask($this->project, $this->owner, ['status_id' => $doing->id, 'title' => 'A']);
    $b = makeTask($this->project, $this->owner, ['status_id' => $doing->id, 'title' => 'B']);
    $c = makeTask($this->project, $this->owner, ['status_id' => $todo->id, 'title' => 'C']);

    $this->actingAs($this->owner)->post(route('tasks.move', [$this->company, $c]), ['status_id' => $doing->id, 'index' => 1])->assertSessionHasNoErrors();

    $order = Task::withoutGlobalScopes()->where('status_id', $doing->id)->orderBy('position')->pluck('title')->all();
    expect($order)->toBe(['A', 'C', 'B']);
});

it('needs a target before deleting a status with tasks, and keeps one done status', function () {
    $task = makeTask($this->project, $this->owner, ['status_id' => $this->statuses['review']->id]);

    $this->actingAs($this->owner)->delete(route('projects.statuses.destroy', [$this->company, $this->project, $this->statuses['review']]))
        ->assertSessionHasErrors('move_to');
    $this->actingAs($this->owner)->delete(route('projects.statuses.destroy', [$this->company, $this->project, $this->statuses['review']]), ['move_to' => $this->statuses['done']->id])
        ->assertSessionHasNoErrors();

    expect($task->fresh()->status_id)->toBe($this->statuses['done']->id)
        ->and($task->fresh()->completed_at)->not->toBeNull();

    $this->actingAs($this->owner)->patch(route('projects.statuses.update', [$this->company, $this->project, $this->statuses['done']]), ['name' => 'Done', 'color' => 'green', 'category' => 'todo'])
        ->assertSessionHasErrors('category');
    $this->actingAs($this->owner)->delete(route('projects.statuses.destroy', [$this->company, $this->project, $this->statuses['done']]), ['move_to' => $this->statuses['todo']->id])
        ->assertSessionHasErrors('status');
});

it('groups my tasks into overdue, today, upcoming and done', function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Africa/Cairo'));
    $me = $this->owner;
    $late = makeTask($this->project, $me, ['title' => 'Late', 'due_on' => '2026-12-10', 'assignee_ids' => [$me->id]]);
    makeTask($this->project, $me, ['title' => 'Now', 'due_on' => '2026-12-17', 'assignee_ids' => [$me->id]]);
    makeTask($this->project, $me, ['title' => 'Later', 'assignee_ids' => [$me->id]]);
    $done = makeTask($this->project, $me, ['title' => 'Finished', 'assignee_ids' => [$me->id]]);
    makeTask($this->project, $me, ['title' => 'Not mine']);
    $this->actingAs($me)->post(route('tasks.complete', [$this->company, $done]));

    $this->actingAs($me, 'sanctum')->withHeader('X-Company', $this->company->slug)
        ->getJson(route('api.v1.my-tasks.index'))
        ->assertOk()
        ->assertJsonPath('data.overdue.0.title', 'Late')
        ->assertJsonPath('data.overdue.0.is_overdue', true)
        ->assertJsonPath('data.today.0.title', 'Now')
        ->assertJsonPath('data.upcoming.0.title', 'Later')
        ->assertJsonPath('data.done.0.title', 'Finished')
        ->assertJsonCount(1, 'data.upcoming');

    expect($late->fresh()->completed_at)->toBeNull();
});

it('does not let viewers or non-members touch tasks', function () {
    $viewer = joinCompany(User::factory()->create(), $this->company);
    $outsider = joinCompany(User::factory()->create(), $this->company, CompanyRole::Member);
    $this->actingAs($this->owner)->post(route('projects.members.store', [$this->company, $this->project]), ['user_id' => $viewer->id, 'role' => 'viewer']);
    $task = makeTask($this->project, $this->owner);

    $this->actingAs($viewer)->patch(route('tasks.update', [$this->company, $task]), ['title' => 'x'])->assertForbidden();
    $this->actingAs($outsider)->patch(route('tasks.update', [$this->company, $task]), ['title' => 'x'])->assertForbidden();
    $this->actingAs($outsider, 'sanctum')->withHeader('X-Company', $this->company->slug)
        ->getJson(route('api.v1.tasks.show', $task->id))
        ->assertForbidden();
});

it('runs the whole task flow through the API', function () {
    $api = fn () => $this->actingAs($this->owner, 'sanctum')->withHeader('X-Company', $this->company->slug);

    $id = $api()->postJson(route('api.v1.projects.tasks.store', 'VTX'), ['title' => 'From mobile', 'priority' => 'high', 'type' => 'bug'])
        ->assertCreated()
        ->assertJsonPath('data.ref', 'VTX-1')
        ->json('data.id');

    $api()->getJson(route('api.v1.projects.tasks.index', ['project' => 'VTX', 'type' => 'bug']))
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $api()->postJson(route('api.v1.tasks.move', $id), ['status_id' => $this->statuses['done']->id])
        ->assertOk()
        ->assertJsonPath('data.is_done', true);

    $api()->getJson(route('api.v1.projects.show', 'VTX'))
        ->assertOk()
        ->assertJsonPath('data.progress', 100)
        ->assertJsonCount(4, 'data.statuses');

    $api()->deleteJson(route('api.v1.tasks.destroy', $id))->assertNoContent();
});

it('renders the project pages with the task drawer', function () {
    $task = makeTask($this->project, $this->owner, ['title' => 'Drawer task']);

    $this->actingAs($this->owner)->get(route('company.dashboard', $this->company))
        ->assertInertia(fn ($page) => $page->component('dashboard')->has('projects', 1)->missing('tasks')->has('teams')
            ->loadDeferredProps(fn ($reload) => $reload->has('tasks', 1)));

    $this->actingAs($this->owner)->get(route('projects.board', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page->component('projects/show')->where('view', 'board')->where('can.edit', true));

    $this->actingAs($this->owner)->get(route('projects.settings', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page->component('projects/settings')->has('statuses', 4));

    $this->actingAs($this->owner)->get(route('projects.show', [$this->company, $this->project]).'?task='.$task->ref)
        ->assertInertia(fn ($page) => $page->where('drawer.task.title', 'Drawer task')->where('drawer.canEdit', true));

    $this->actingAs($this->owner)->get(route('my-tasks.index', $this->company).'?task=NOPE-1')
        ->assertInertia(fn ($page) => $page->component('my-tasks')->where('drawer.missing', true));
});
