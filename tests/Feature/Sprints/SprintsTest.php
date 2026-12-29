<?php

use App\Domain\Collaboration\Models\Activity;
use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Projects\Models\Project;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\Sprints\Models\SprintSnapshot;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    // Monday 4 January 2027, morning in Cairo.
    $this->travelTo(Carbon::parse('2027-01-04 09:00', 'Africa/Cairo'));
    Notification::fake();

    [$this->owner, $this->company] = memberOf();
    $this->lead = joinCompany(User::factory()->create(), $this->company);
    $this->member = joinCompany(User::factory()->create(), $this->company);
    $this->viewer = joinCompany(User::factory()->create(), $this->company);

    $this->project = makeProject($this->company, $this->lead);
    addToProject($this->project, $this->member);
    addToProject($this->project, $this->viewer, ProjectRole::Viewer);
});

/**
 * Plans a sprint through the app, as the project's Lead.
 */
function planSprint(Project $project, User $by, string $name = 'Sprint 1', string $from = '2027-01-04', string $to = '2027-01-15'): Sprint
{
    test()->actingAs($by)->post(route('projects.sprints.store', [$project->company, $project]), [
        'name' => $name,
        'goal' => 'Ship the beta',
        'starts_on' => $from,
        'ends_on' => $to,
    ])->assertRedirect()->assertSessionHasNoErrors();

    return Sprint::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

function doneStatus(Project $project): int
{
    return (int) $project->statuses()->where('category', 'done')->value('id');
}

it('lets Leads plan sprints and anyone who edits tasks fill them', function () {
    $this->actingAs($this->member)->post(route('projects.sprints.store', [$this->company, $this->project]), [
        'name' => 'Nope', 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-15',
    ])->assertForbidden();
    $this->actingAs($this->lead)->post(route('projects.sprints.store', [$this->company, $this->project]), [
        'name' => 'Backwards', 'starts_on' => '2027-01-15', 'ends_on' => '2027-01-04',
    ])->assertSessionHasErrors('ends_on');

    $sprint = planSprint($this->project, $this->lead);
    $a = makeTask($this->project, $this->lead, ['title' => 'Login', 'story_points' => 5]);
    $sub = makeTask($this->project, $this->lead, ['title' => 'Login form', 'parent_id' => $a->id]);
    $done = makeTask($this->project, $this->lead, ['title' => 'Old', 'status_id' => doneStatus($this->project)]);

    $this->actingAs($this->viewer)->post(route('projects.backlog.move', [$this->company, $this->project]), ['task_ids' => [$a->id], 'sprint_id' => $sprint->id])
        ->assertForbidden();
    $this->actingAs($this->member)->post(route('projects.backlog.move', [$this->company, $this->project]), ['task_ids' => [$a->id, $done->id], 'sprint_id' => $sprint->id])
        ->assertRedirect()->assertSessionHasNoErrors();

    // The subtask goes with its task; a done task stays where it was.
    expect($a->fresh()->sprint_id)->toBe($sprint->id)
        ->and($sub->fresh()->sprint_id)->toBe($sprint->id)
        ->and($done->fresh()->sprint_id)->toBeNull();

    // Another project's sprint can't be reached through this one.
    $other = makeProject($this->company, $this->owner, ['name' => 'Other', 'key' => 'OTH']);
    $foreign = planSprint($other, $this->owner, 'Theirs');
    $this->actingAs($this->owner)->patch(route('projects.sprints.update', [$this->company, $this->project, $foreign]), ['name' => 'X'])
        ->assertNotFound();
    $this->actingAs($this->member)->patch(route('tasks.update', [$this->company, $a]), ['sprint_id' => $foreign->id])
        ->assertSessionHasErrors('sprint_id');

    // Back to the backlog from the drawer, subtask and all.
    $this->actingAs($this->member)->patch(route('tasks.update', [$this->company, $a]), ['sprint_id' => null])->assertRedirect()->assertSessionHasNoErrors();
    expect($sub->fresh()->sprint_id)->toBeNull();

    expect(Activity::query()->withoutGlobalScopes()->where('task_id', $a->id)->where('event', ActivityLog::TASK_FIELD)->get()
        ->where('properties.field', 'sprint')->pluck('properties.to')->all())->toBe(['Sprint 1', null]);
});

it('runs one sprint at a time and moves unfinished work on when it ends', function () {
    $one = planSprint($this->project, $this->lead, 'Sprint 1', '2027-01-06', '2027-01-15');
    $two = planSprint($this->project, $this->lead, 'Sprint 2', '2027-01-18', '2027-01-29');
    $a = makeTask($this->project, $this->lead, ['title' => 'A', 'story_points' => 3, 'sprint_id' => $one->id]);
    $b = makeTask($this->project, $this->lead, ['title' => 'B', 'story_points' => 5, 'sprint_id' => $one->id]);
    $bSub = makeTask($this->project, $this->lead, ['title' => 'B sub', 'parent_id' => $b->id]);

    $this->actingAs($this->member)->post(route('projects.sprints.start', [$this->company, $this->project, $one]))->assertForbidden();
    $this->actingAs($this->lead)->post(route('projects.sprints.start', [$this->company, $this->project, $one]))->assertRedirect()->assertSessionHasNoErrors();

    $one->refresh();
    // It starts today, committed to what it held.
    expect($one->status)->toBe(SprintStatus::Active)
        ->and($one->starts_on->toDateString())->toBe('2027-01-04')
        ->and($one->committed_points)->toBe(8)
        ->and($one->committed_tasks)->toBe(2)
        ->and($bSub->fresh()->sprint_id)->toBe($one->id)
        ->and(SprintSnapshot::query()->withoutGlobalScopes()->where('sprint_id', $one->id)->count())->toBe(1);

    $this->actingAs($this->lead)->post(route('projects.sprints.start', [$this->company, $this->project, $two]))
        ->assertSessionHasErrors('sprint');
    $this->actingAs($this->lead)->delete(route('projects.sprints.destroy', [$this->company, $this->project, $one]))
        ->assertSessionHasErrors('sprint');

    // A new task can go straight into the running sprint.
    $this->actingAs($this->member)->post(route('tasks.store', [$this->company, $this->project]), ['title' => 'C', 'sprint_id' => $one->id])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($this->member)->post(route('tasks.complete', [$this->company, $a]));
    $this->actingAs($this->lead)->post(route('projects.sprints.complete', [$this->company, $this->project, $one]), ['move_to' => $two->id])
        ->assertRedirect()->assertSessionHasNoErrors();

    $one->refresh();
    expect($one->status)->toBe(SprintStatus::Completed)
        ->and($one->completed_points)->toBe(3)
        ->and($one->completed_tasks)->toBe(1)
        ->and($a->fresh()->sprint_id)->toBe($one->id)
        ->and($b->fresh()->sprint_id)->toBe($two->id)
        ->and($bSub->fresh()->sprint_id)->toBe($two->id)
        ->and(Task::query()->withoutGlobalScopes()->where('title', 'C')->value('sprint_id'))->toBe($two->id);

    // A completed sprint is history: no tasks go in, no edits.
    $this->actingAs($this->member)->patch(route('tasks.update', [$this->company, $b]), ['sprint_id' => $one->id])
        ->assertSessionHasErrors('sprint_id');
    $this->actingAs($this->lead)->patch(route('projects.sprints.update', [$this->company, $this->project, $one]), ['name' => 'Renamed'])
        ->assertSessionHasErrors('name');

    // Completing the next one with no sprint after it empties into the backlog.
    $this->actingAs($this->lead)->post(route('projects.sprints.start', [$this->company, $this->project, $two]))->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->lead)->post(route('projects.sprints.complete', [$this->company, $this->project, $two]))->assertRedirect()->assertSessionHasNoErrors();
    expect($b->fresh()->sprint_id)->toBeNull();

    $log = Activity::query()->withoutGlobalScopes()->where('event', ActivityLog::SPRINT)->orderBy('id')->get();
    expect($log->pluck('properties.action')->all())->toBe(['created', 'created', 'started', 'completed', 'started', 'completed'])
        ->and($log[3]->properties)->toMatchArray(['name' => 'Sprint 1', 'moved' => 2, 'to' => 'Sprint 2']);
});

it('refuses to start a sprint whose end has passed unless given a new end', function () {
    $sprint = planSprint($this->project, $this->lead, 'Late', '2026-12-14', '2026-12-25');

    $this->actingAs($this->lead)->post(route('projects.sprints.start', [$this->company, $this->project, $sprint]))
        ->assertSessionHasErrors('ends_on');
    $this->actingAs($this->lead)->post(route('projects.sprints.start', [$this->company, $this->project, $sprint]), ['ends_on' => '2027-01-15'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($sprint->fresh()->ends_on->toDateString())->toBe('2027-01-15');
});

it('deletes a planned sprint and returns its tasks to the backlog', function () {
    $sprint = planSprint($this->project, $this->lead);
    $task = makeTask($this->project, $this->lead, ['sprint_id' => $sprint->id]);

    $this->actingAs($this->lead)->delete(route('projects.sprints.destroy', [$this->company, $this->project, $sprint]))->assertRedirect();

    expect(Sprint::query()->withoutGlobalScopes()->whereKey($sprint->id)->exists())->toBeFalse()
        ->and($task->fresh()->sprint_id)->toBeNull();
});

it('shows the running sprint on the Board unless asked for every task', function () {
    $sprint = planSprint($this->project, $this->lead);
    $in = makeTask($this->project, $this->lead, ['title' => 'In', 'sprint_id' => $sprint->id]);
    $in2 = makeTask($this->project, $this->lead, ['title' => 'In too', 'sprint_id' => $sprint->id]);
    $out = makeTask($this->project, $this->lead, ['title' => 'Out']);

    // Planned only: the Board shows everything.
    $this->actingAs($this->member)->get(route('projects.board', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page->where('sprint', null)->has('tasks', 3));

    $this->actingAs($this->lead)->post(route('projects.sprints.start', [$this->company, $this->project, $sprint]));

    $this->actingAs($this->member)->get(route('projects.board', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page
            ->where('sprint.name', 'Sprint 1')
            ->where('sprint.only', true)
            ->where('sprint.days_left', 12)
            ->where('tasks', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['In', 'In too']));

    $this->actingAs($this->member)->get(route('projects.board', [$this->company, $this->project, 'sprint' => 'all']))
        ->assertInertia(fn ($page) => $page->where('sprint.only', false)->has('tasks', 3));

    // Dropped first among the sprint's cards: just before "In" in the
    // whole column, with "Out" (not shown) left where it was after them.
    $this->actingAs($this->member)->post(route('tasks.move', [$this->company, $in2]), [
        'status_id' => $in2->status_id, 'index' => 0, 'sprint_id' => $sprint->id,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(Task::query()->withoutGlobalScopes()->where('project_id', $this->project->id)->orderBy('position')->pluck('title')->all())
        ->toBe(['In too', 'In', 'Out']);
    expect($out->fresh()->sprint_id)->toBeNull();
});

it('draws the burndown from daily snapshots and the velocity of completed sprints', function () {
    $sprint = planSprint($this->project, $this->lead, 'Sprint 1', '2027-01-04', '2027-01-08');
    $tasks = collect([3, 5, 2])->map(fn ($p, $i) => makeTask($this->project, $this->lead, ['title' => "T{$i}", 'story_points' => $p, 'sprint_id' => $sprint->id]));
    makeTask($this->project, $this->lead, ['title' => 'Waiting']);
    $this->actingAs($this->lead)->post(route('projects.sprints.start', [$this->company, $this->project, $sprint]));

    // Day 2: one task done; the hourly snapshot records it.
    $this->travelTo(Carbon::parse('2027-01-05 18:00', 'Africa/Cairo'));
    $this->actingAs($this->member)->post(route('tasks.complete', [$this->company, $tasks[0]]));
    $this->artisan('sprints:snapshot')->assertSuccessful();
    $this->artisan('sprints:snapshot')->assertSuccessful();
    // Day 3 is missed. Day 4 (today) is read live.
    $this->travelTo(Carbon::parse('2027-01-07 10:00', 'Africa/Cairo'));
    $this->actingAs($this->member)->post(route('tasks.complete', [$this->company, $tasks[1]]));

    expect(SprintSnapshot::query()->withoutGlobalScopes()->where('sprint_id', $sprint->id)->count())->toBe(2);

    $this->actingAs($this->viewer)->get(route('projects.backlog', [$this->company, $this->project]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('projects/show')
            ->where('view', 'backlog')
            ->where('plan.sprints.0.name', 'Sprint 1')
            ->where('plan.sprints.0.status', 'active')
            ->has('plan.sprints.0.tasks', 3)
            ->where('plan.backlog.0.title', 'Waiting')
            ->where('plan.today', '2027-01-07')
            ->where('report.burndown.unit', 'points')
            ->where('report.burndown.start', 10)
            ->where('report.burndown.days', fn ($days) => collect($days)->pluck('remaining')->all() === [10, 7, 7, 2, null]
                && collect($days)->pluck('ideal')->all() === [10, 7.5, 5, 2.5, 0])
            ->where('report.velocity.sprints', []));

    $this->actingAs($this->lead)->post(route('projects.sprints.complete', [$this->company, $this->project, $sprint]));

    $this->actingAs($this->lead)->get(route('projects.backlog', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page
            ->where('plan.sprints', [])
            ->where('plan.completed_count', 1)
            // The last completed sprint's burndown, ending on the day it completed.
            ->where('report.burndown.sprint.status', 'completed')
            ->where('report.burndown.days', fn ($days) => collect($days)->pluck('remaining')->all() === [10, 7, 7, 2, null])
            ->where('report.velocity.unit', 'points')
            ->where('report.velocity.sprints.0.committed', 10)
            ->where('report.velocity.sprints.0.completed', 8)
            ->where('report.velocity.average', 8));

    // The dashboard's Project track card shows it for the project.
    $this->actingAs($this->lead)->get(route('company.dashboard', [$this->company, 'track_project' => $this->project->id, 'track_metric' => 'velocity']))
        ->assertInertia(fn ($page) => $page
            ->where('stats.track.metric', 'velocity')
            ->where('stats.track.velocity.sprints.0.name', 'Sprint 1'));
    $this->actingAs($this->lead)->get(route('company.dashboard', [$this->company, 'track_metric' => 'velocity']))
        ->assertInertia(fn ($page) => $page->where('stats.track.metric', 'tasks')->where('stats.track.velocity', null));
});

it('counts tasks when the sprint has no story points', function () {
    $sprint = planSprint($this->project, $this->lead, 'Sprint 1', '2027-01-04', '2027-01-05');
    makeTask($this->project, $this->lead, ['sprint_id' => $sprint->id]);
    makeTask($this->project, $this->lead, ['sprint_id' => $sprint->id]);
    $this->actingAs($this->lead)->post(route('projects.sprints.start', [$this->company, $this->project, $sprint]));

    $this->actingAs($this->lead)->get(route('projects.backlog', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page
            ->where('report.burndown.unit', 'tasks')
            ->where('report.burndown.start', 2)
            ->where('report.burndown.days.0.remaining', 2));
});

it('shows the task’s sprint choices in its drawer', function () {
    $sprint = planSprint($this->project, $this->lead);
    $task = makeTask($this->project, $this->lead, ['sprint_id' => $sprint->id]);

    $this->actingAs($this->member)->get(route('projects.show', [$this->company, $this->project]).'?task='.$task->ref)
        ->assertInertia(fn ($page) => $page
            ->where('drawer.task.sprint_id', $sprint->id)
            ->where('drawer.project.sprints.0.name', 'Sprint 1')
            ->where('drawer.project.sprints.0.status', 'planned'));
});
