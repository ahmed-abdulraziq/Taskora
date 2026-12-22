<?php

use App\Domain\Collaboration\Models\Activity;
use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    // Tuesday 22 December 2026, morning in Cairo. Weeks start on Sunday.
    $this->travelTo(Carbon::parse('2026-12-22 09:00', 'Africa/Cairo'));
    Notification::fake();

    [$this->owner, $this->company] = memberOf();
    $this->member = joinCompany(User::factory()->create(['name' => 'Mona Member']), $this->company);
    $this->viewer = joinCompany(User::factory()->create(['name' => 'Vera Viewer']), $this->company);
    $this->outsider = joinCompany(User::factory()->create(['name' => 'Omar Outsider']), $this->company);

    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->member);
    addToProject($this->project, $this->viewer, ProjectRole::Viewer);
    $this->secret = makeProject($this->company, $this->owner, ['name' => 'Secret', 'key' => 'SEC']);
});

/**
 * Schedules a meeting through the app and returns it.
 *
 * @param  array<string, mixed>  $data
 */
function calendarMeeting(User $by, Project $project, array $data = []): Meeting
{
    test()->actingAs($by)->post(route('meetings.store', $project->company), [
        'title' => 'Planning',
        'starts_at' => '2026-12-23 10:00',
        'duration_minutes' => 60,
        'provider' => 'link',
        'join_url' => 'https://meet.example.com/plan',
        'project_id' => $project->id,
        ...$data,
    ])->assertSessionHasNoErrors();

    return Meeting::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

function addMilestone(User $by, Project $project, string $name = 'Beta', string $due = '2026-12-31'): Milestone
{
    test()->actingAs($by)->post(route('projects.milestones.store', [$project->company, $project]), [
        'name' => $name,
        'due_on' => $due,
    ])->assertSessionHasNoErrors();

    return Milestone::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

it('lets people who edit tasks plan milestones, and logs them', function () {
    $milestone = addMilestone($this->member, $this->project);

    $this->actingAs($this->viewer)->post(route('projects.milestones.store', [$this->company, $this->project]), ['name' => 'No', 'due_on' => '2027-01-01'])
        ->assertForbidden();
    $this->actingAs($this->outsider)->patch(route('projects.milestones.update', [$this->company, $this->project, $milestone]), ['due_on' => '2027-01-01'])
        ->assertForbidden();
    $this->actingAs($this->member)->post(route('projects.milestones.store', [$this->company, $this->project]), ['name' => '', 'due_on' => 'soon'])
        ->assertSessionHasErrors(['name', 'due_on']);

    $this->actingAs($this->member)->patch(route('projects.milestones.update', [$this->company, $this->project, $milestone]), ['due_on' => '2027-01-07'])
        ->assertSessionHasNoErrors();
    expect($milestone->fresh()->due_on->toDateString())->toBe('2027-01-07');

    // Another project's milestone can't be reached through this one.
    $other = addMilestone($this->owner, $this->secret, 'Hidden');
    $this->actingAs($this->owner)->patch(route('projects.milestones.update', [$this->company, $this->project, $other]), ['name' => 'X'])
        ->assertNotFound();

    $log = Activity::query()->withoutGlobalScopes()->where('event', ActivityLog::MILESTONE)->where('project_id', $this->project->id)->orderBy('id')->get();
    expect($log->pluck('properties.action')->all())->toBe(['created', 'moved'])
        ->and($log->last()->properties)->toMatchArray(['name' => 'Beta', 'from' => '2026-12-31', 'due_on' => '2027-01-07']);
});

it('links tasks to milestones of their own project and counts progress', function () {
    $milestone = addMilestone($this->owner, $this->project);
    $foreign = addMilestone($this->owner, $this->secret, 'Hidden');
    $a = makeTask($this->project, $this->owner, ['title' => 'Write docs']);
    $b = makeTask($this->project, $this->owner, ['title' => 'Ship it']);

    $this->actingAs($this->member)->patch(route('tasks.update', [$this->company, $a]), ['milestone_id' => $foreign->id])
        ->assertSessionHasErrors('milestone_id');
    $this->actingAs($this->member)->patch(route('tasks.update', [$this->company, $a]), ['milestone_id' => $milestone->id])->assertSessionHasNoErrors();
    $this->actingAs($this->member)->patch(route('tasks.update', [$this->company, $b]), ['milestone_id' => $milestone->id])->assertSessionHasNoErrors();
    $this->actingAs($this->member)->post(route('tasks.complete', [$this->company, $a]));

    // A subtask follows its parent's milestone.
    $this->actingAs($this->member)->post(route('tasks.store', [$this->company, $this->project]), ['title' => 'Sub', 'parent_id' => $b->id]);
    expect(Task::query()->withoutGlobalScopes()->where('title', 'Sub')->value('milestone_id'))->toBe($milestone->id);

    $this->actingAs($this->member)->get(route('projects.timeline', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page
            ->component('projects/show')
            ->where('view', 'timeline')
            ->where('milestones.0.name', 'Beta')
            ->where('milestones.0.tasks_count', 3)
            ->where('milestones.0.tasks_done_count', 1)
            ->where('milestones.0.progress', 33)
            ->where('tasks', []));

    $this->actingAs($this->member)->get(route('projects.show', [$this->company, $this->project]).'?task='.$a->ref)
        ->assertInertia(fn ($page) => $page
            ->where('drawer.task.milestone_id', $milestone->id)
            ->where('drawer.project.milestones.0.name', 'Beta'));

    expect(Activity::query()->withoutGlobalScopes()->where('task_id', $a->id)->where('event', ActivityLog::TASK_FIELD)->get()
        ->firstWhere('properties.field', 'milestone')?->properties)->toMatchArray(['from' => null, 'to' => 'Beta']);

    // Removing the milestone keeps its tasks.
    $this->actingAs($this->owner)->delete(route('projects.milestones.destroy', [$this->company, $this->project, $milestone]))->assertRedirect();
    expect($a->fresh()->milestone_id)->toBeNull()
        ->and(Task::query()->withoutGlobalScopes()->whereKey($b->id)->exists())->toBeTrue();
});

it('shows a month of meetings, task dates and milestones the person can see', function () {
    $meeting = calendarMeeting($this->owner, $this->project, ['attendee_ids' => [$this->member->id]]);
    calendarMeeting($this->owner, $this->project, ['title' => 'Private', 'attendee_ids' => []]);
    $cancelled = calendarMeeting($this->owner, $this->project, ['title' => 'Off', 'attendee_ids' => [$this->member->id]]);
    $this->actingAs($this->owner)->post(route('meetings.cancel', [$this->company, $cancelled]));

    $due = makeTask($this->project, $this->owner, ['title' => 'Due soon', 'due_on' => '2026-12-24']);
    makeTask($this->project, $this->owner, ['title' => 'Next year', 'due_on' => '2027-03-01']);
    makeTask($this->secret, $this->owner, ['title' => 'Hidden', 'due_on' => '2026-12-24']);
    addMilestone($this->owner, $this->project);

    $this->actingAs($this->member)->get(route('calendar.index', $this->company))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('calendar/index')
            ->where('view', 'month')
            // Whole weeks around December, starting on Sunday.
            ->where('from', '2026-11-29')
            ->where('to', '2027-01-02')
            ->where('today', '2026-12-22')
            ->has('feed.meetings', 1)
            ->where('feed.meetings.0.id', $meeting->id)
            ->where('feed.meetings.0.can_edit', false)
            ->has('feed.tasks', 1)
            ->where('feed.tasks.0.ref', $due->ref)
            ->where('feed.tasks.0.can_edit', true)
            ->has('feed.milestones', 1)
            ->where('feed.milestones.0.project.key', 'VTX')
            ->where('editableProjectIds', [$this->project->id])
            ->where('meetingForm.canOrganize', true));
});

it('narrows the calendar to a week, a project or the person’s own tasks', function () {
    $mine = makeTask($this->project, $this->owner, ['title' => 'Mine', 'due_on' => '2026-12-23']);
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $mine]), ['assignee_ids' => [$this->member->id]]);
    makeTask($this->project, $this->owner, ['title' => 'Theirs', 'due_on' => '2026-12-23']);
    // Runs through the whole week.
    makeTask($this->project, $this->owner, ['title' => 'Long', 'starts_on' => '2026-12-01', 'due_on' => '2027-01-20']);
    makeTask($this->project, $this->owner, ['title' => 'Next week', 'due_on' => '2026-12-30']);

    $this->actingAs($this->member)->get(route('calendar.index', [$this->company, 'view' => 'week', 'date' => '2026-12-23']))
        ->assertInertia(fn ($page) => $page
            ->where('from', '2026-12-20')
            ->where('to', '2026-12-26')
            ->where('feed.tasks', fn ($tasks) => collect($tasks)->pluck('title')->sort()->values()->all() === ['Long', 'Mine', 'Theirs']));

    $this->actingAs($this->member)->get(route('calendar.index', [$this->company, 'view' => 'week', 'date' => '2026-12-23', 'mine' => 1]))
        ->assertInertia(fn ($page) => $page->where('feed.tasks', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Mine']));

    // A project the person can't see shows nothing of it.
    $this->actingAs($this->member)->get(route('calendar.index', [$this->company, 'project' => $this->secret->id]))
        ->assertInertia(fn ($page) => $page->where('filters.project', null));
});

it('lays out a project’s day with all its meetings for those who manage meetings', function () {
    calendarMeeting($this->member, $this->project, ['title' => 'Stand-up', 'starts_at' => '2026-12-22 09:30', 'duration_minutes' => 15, 'attendee_ids' => []]);
    $admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);

    $this->actingAs($admin)->get(route('projects.timeline', [$this->company, $this->project, 'mode' => 'day', 'date' => '2026-12-22']))
        ->assertInertia(fn ($page) => $page
            ->where('timeline.mode', 'day')
            ->where('timeline.from', '2026-12-22')
            ->where('timeline.to', '2026-12-22')
            ->where('timeline.workHours', ['start' => '09:00', 'end' => '17:00', 'break_start' => null, 'break_end' => null])
            ->where('timeline.feed.meetings.0.title', 'Stand-up')
            ->where('timeline.feed.meetings.0.can_edit', true)
            ->where('meetingForm.timezone', 'Africa/Cairo'));

    // Someone not invited sees the project's meetings only if they manage meetings.
    $this->actingAs($this->viewer)->get(route('projects.timeline', [$this->company, $this->project, 'mode' => 'day', 'date' => '2026-12-22']))
        ->assertInertia(fn ($page) => $page->has('timeline.feed.meetings', 0));
});

it('shows the person their own day on the dashboard', function () {
    $task = makeTask($this->project, $this->owner, ['title' => 'Today', 'starts_on' => '2026-12-21', 'due_on' => '2026-12-23']);
    $this->actingAs($this->owner)->patch(route('tasks.update', [$this->company, $task]), ['assignee_ids' => [$this->member->id]]);
    makeTask($this->project, $this->owner, ['title' => 'Not mine', 'due_on' => '2026-12-22']);
    calendarMeeting($this->owner, $this->project, ['starts_at' => '2026-12-22 13:00', 'attendee_ids' => [$this->member->id]]);

    $this->actingAs($this->member)->get(route('company.dashboard', $this->company))
        ->assertInertia(fn ($page) => $page
            ->where('timeline.mode', 'day')
            ->where('timeline.date', '2026-12-22')
            ->where('timeline.feed.tasks', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Today'])
            ->has('timeline.feed.meetings', 1));
});

it('saves the company’s working hours and break', function () {
    $settings = fn (array $hours) => $this->actingAs($this->owner)->post(route('company.update', $this->company), [
        'name' => $this->company->name,
        'work_hours' => $hours,
    ]);

    $settings(['start' => '08:00', 'end' => '16:00', 'break_start' => '12:00', 'break_end' => '12:30'])->assertSessionHasNoErrors();
    $settings(['start' => '17:00', 'end' => '09:00'])->assertSessionHasErrors('work_hours.end');
    $settings(['start' => '08:00', 'end' => '16:00', 'break_start' => '12:00'])->assertSessionHasErrors('work_hours.break_end');

    $this->actingAs($this->owner)->get(route('projects.timeline', [$this->company, $this->project]))
        ->assertInertia(fn ($page) => $page
            ->where('timeline.mode', 'week')
            ->where('timeline.from', '2026-12-20')
            ->where('timeline.workHours', ['start' => '08:00', 'end' => '16:00', 'break_start' => '12:00', 'break_end' => '12:30']));
});
