<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Reports\Queries\DashboardStats;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Africa/Cairo'));
    [$this->owner, $this->company] = memberOf();
    $this->project = makeProject($this->company, $this->owner);
    $this->statuses = TaskStatus::withoutGlobalScopes()->where('project_id', $this->project->id)->get()->keyBy(fn ($s) => $s->category->value);
});

function stats($test, array $query = []): array
{
    return $test->actingAs($test->owner, 'sanctum')->withHeaders(companyHeaders($test->company))
        ->getJson(route('api.v1.dashboard', $query))
        ->assertOk()
        ->json('data');
}

function moveTo(Task $task, TaskStatus $status): void
{
    app(CurrentCompany::class)->runAs($task->company, fn () => $task->update(['status_id' => $status->id]));
}

it('counts tasks by status group, like the project list', function () {
    makeTask($this->project, $this->owner);
    moveTo(makeTask($this->project, $this->owner), $this->statuses['in_progress']);
    moveTo(makeTask($this->project, $this->owner), $this->statuses['review']);
    $done = makeTask($this->project, $this->owner);
    moveTo($done, $this->statuses['done']);
    // Subtasks are part of their parent, as in the list.
    makeTask($this->project, $this->owner, ['parent_id' => $done->id]);

    expect(stats($this)['overall'])->toBe(['total' => 4, 'projects' => 1, 'ongoing' => 2, 'review' => 1, 'done' => 1]);
});

it('tracks completed and created tasks and hours per month', function () {
    $this->travelTo(Carbon::parse('2026-11-10 10:00', 'Africa/Cairo'));
    $a = makeTask($this->project, $this->owner);
    $b = makeTask($this->project, $this->owner);
    moveTo($a, $this->statuses['done']);

    $this->travelTo(Carbon::parse('2026-12-15 10:00', 'Africa/Cairo'));
    moveTo($b, $this->statuses['done']);
    $c = makeTask($this->project, $this->owner);
    moveTo($c, $this->statuses['done']);
    $this->actingAs($this->owner)->post(route('time.entries.store', $this->company), ['task_id' => $c->id, 'spent_on' => '2026-12-15', 'minutes' => 150]);

    $track = stats($this, ['months' => 3])['track'];

    expect(array_column($track['series'], 'month'))->toBe(['2026-10', '2026-11', '2026-12'])
        ->and(array_column($track['series'], 'completed'))->toBe([0, 1, 2])
        ->and(array_column($track['series'], 'created'))->toBe([0, 2, 1])
        ->and(array_column($track['series'], 'hours'))->toBe([0, 0, 2.5])
        ->and($track['completed'])->toBe(3)
        ->and($track['difference'])->toBe(1)
        ->and($track['change'])->toBe(100);
});

it('works out average progress and the on-time rate, against last week', function () {
    $this->travelTo(Carbon::parse('2026-12-01 10:00', 'Africa/Cairo'));
    // Two tasks due last week; one done on time, one late.
    $onTime = makeTask($this->project, $this->owner, ['due_on' => '2026-12-10']);
    $late = makeTask($this->project, $this->owner, ['due_on' => '2026-12-11']);
    makeTask($this->project, $this->owner);
    makeTask($this->project, $this->owner);

    $this->travelTo(Carbon::parse('2026-12-09 12:00', 'Africa/Cairo'));
    moveTo($onTime, $this->statuses['done']);
    $this->travelTo(Carbon::parse('2026-12-14 12:00', 'Africa/Cairo'));
    moveTo($late, $this->statuses['done']);
    $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Africa/Cairo'));

    $progress = stats($this)['progress'];

    // Now 2 of 4 done = 50%; a week ago (the 10th) 1 of 4 = 25%.
    expect($progress['performing'])->toEqual(50)
        ->and($progress['performing_change'])->toEqual(25)
        ->and($progress['on_time'])->toEqual(50)
        // A week ago only the task due on the 10th counted, and it was on time.
        ->and($progress['on_time_change'])->toEqual(-50);
});

it('caches the numbers and refreshes them when a task changes', function () {
    makeTask($this->project, $this->owner);
    expect(stats($this)['overall']['total'])->toBe(1);

    // Written behind the app's back: the cache still answers.
    Task::withoutGlobalScopes()->whereKey(Task::withoutGlobalScopes()->value('id'))->update(['title' => 'x']);
    expect(stats($this)['overall']['total'])->toBe(1);

    makeTask($this->project, $this->owner);
    expect(stats($this)['overall']['total'])->toBe(2);
});

it('shows each person only the projects they can see', function () {
    $member = joinCompany(User::factory()->create(), $this->company);
    makeTask($this->project, $this->owner);

    $this->actingAs($member, 'sanctum')->withHeaders(companyHeaders($this->company))
        ->getJson(route('api.v1.dashboard'))
        ->assertOk()
        ->assertJsonPath('data.overall.total', 0)
        ->assertJsonPath('data.overall.projects', 0);
});

it('puts the cards on the dashboard page', function () {
    makeTask($this->project, $this->owner);

    $this->actingAs($this->owner)->get(route('company.dashboard', [$this->company, 'track_months' => 12]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard')
            ->where('stats.overall.total', 1)
            ->where('stats.track.months', 12)
            ->has('stats.track.series', 12));
});

it('reports hours per project and member, limited to the people you may see', function () {
    $manager = joinCompany(User::factory()->create(), $this->company, CompanyRole::Manager);
    $dev = joinCompany(User::factory()->create(), $this->company);
    $other = joinCompany(User::factory()->create(), $this->company);
    $this->company->memberships()->where('user_id', $dev->id)->update(['manager_id' => $manager->id]);
    $task = makeTask($this->project, $this->owner, ['estimate_minutes' => 120]);

    foreach ([$dev, $other] as $user) {
        addToProject($this->project, $user);
        $this->actingAs($user)->post(route('time.entries.store', $this->company), ['task_id' => $task->id, 'spent_on' => '2026-12-16', 'minutes' => 60, 'billable' => true]);
    }

    $report = fn (User $user) => $this->actingAs($user, 'sanctum')->withHeaders(companyHeaders($this->company))
        ->getJson(route('api.v1.time-reports.show', ['from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertOk()
        ->json('data');

    expect($report($this->owner)['total_seconds'])->toBe(7200)
        ->and($report($this->owner)['by_task'][0]['estimate_minutes'])->toBe(120)
        ->and($report($manager)['total_seconds'])->toBe(3600)
        ->and(array_column(array_column($report($manager)['by_member'], 'user'), 'id'))->toBe([$dev->id])
        ->and($report($other)['total_seconds'])->toBe(3600)
        ->and($report($other)['billable_seconds'])->toBe(3600);

    $csv = $this->actingAs($this->owner)->get(route('time.export', [$this->company, 'from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('VTX-1')->and(substr_count(trim($csv), "\n"))->toBe(2);
});

it('limits the dashboard track to 3, 6 or 12 months', function () {
    expect(DashboardStats::PERIODS)->toBe([3, 6, 12]);

    $this->actingAs($this->owner, 'sanctum')->withHeaders(companyHeaders($this->company))
        ->getJson(route('api.v1.dashboard', ['months' => 5]))
        ->assertUnprocessable();
});
