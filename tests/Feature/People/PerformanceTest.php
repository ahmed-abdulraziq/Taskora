<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo('2026-10-20 12:00');
    [$this->owner, $this->company] = memberOf();
    [$this->person] = memberOf($this->company, CompanyRole::Member);
    $this->company->memberships()->update(['joined_at' => '2026-01-01']);
    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->person);
});

/** A task of theirs, finished on a day. */
function finishedOn(Project $project, User $user, string $day, array $data = []): Task
{
    $task = makeTask($project, $user, ['assignee_ids' => [$user->id], ...$data]);
    $done = $project->statuses()->where('category', 'done')->value('id');
    test()->travelTo("{$day} 10:00");
    inCompany($project->company, fn () => $task->forceFill(['status_id' => $done])->save());
    test()->travelTo('2026-10-20 12:00');

    return $task->refresh();
}

it('counts what was done, on time, by its size and against its estimate', function () {
    finishedOn($this->project, $this->person, '2026-09-10');
    $early = finishedOn($this->project, $this->person, '2026-10-05', ['story_points' => 5, 'due_on' => '2026-10-05', 'estimate_minutes' => 120]);
    finishedOn($this->project, $this->person, '2026-10-08', ['story_points' => 3, 'due_on' => '2026-10-06']);
    finishedOn($this->project, $this->owner, '2026-10-08');
    inCompany($this->company, fn () => TimeEntry::query()->create([
        'user_id' => $this->person->id, 'project_id' => $this->project->id, 'task_id' => $early->id, 'spent_on' => '2026-10-04', 'duration_seconds' => 3 * 3600, 'source' => 'manual',
    ]));

    $this->actingAs($this->person)->get(route('performance.show', ['company' => $this->company]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('person.id', $this->person->id)->has('people', 1)
        ->where('report.at', '2026-10-01')->has('report.periods', 10)
        ->where('report.periods.9.done', 2)->where('report.periods.9.points', 8)
        ->where('report.periods.9.with_due', 2)->where('report.periods.9.on_time', 1)
        ->where('report.periods.9.estimated_seconds', 7200)->where('report.periods.9.actual_seconds', 10800)
        ->where('report.periods.8.done', 1)
        ->has('report.tasks', 2)->where('report.usual.on_time', null));

    $this->get(route('performance.show', ['company' => $this->company, 'user' => $this->person, 'by' => 'week', 'at' => '2026-10-06']))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('report.at', '2026-10-04')->has('report.periods', 12)->has('report.tasks', 2));
});

it('counts tasks opened again, and only once they are done again', function () {
    $task = finishedOn($this->project, $this->person, '2026-10-05');
    inCompany($this->company, fn () => $task->forceFill(['status_id' => $this->project->statuses()->where('category', 'todo')->value('id')])->save());

    $this->actingAs($this->person)->get(route('performance.show', ['company' => $this->company]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('report.periods.9.reopened', 1)->where('report.periods.9.done', 0));

    // From before the log said so.
    DB::table('activities')->where('event', 'task.status')->get()->each(function ($row) {
        $was = json_decode($row->properties, true);
        unset($was['reopened']);
        DB::table('activities')->where('id', $row->id)->update(['properties' => json_encode($was)]);
    });
    $this->get(route('performance.show', ['company' => $this->company]))->assertInertia(fn (AssertableInertia $page) => $page->where('report.periods.9.reopened', 1));
});

it('takes leave out of the days they had', function () {
    $days = fn () => $this->actingAs($this->person)->get(route('performance.show', ['company' => $this->company]))->viewData('page')['props']['report'];
    finishedOn($this->project, $this->person, '2026-09-10');
    $before = $days();

    inCompany($this->company, function () {
        $type = LeaveType::query()->create(['name' => 'Annual']);

        foreach (['approved' => '2026-10-05', 'submitted' => '2026-10-06'] as $status => $day) {
            $request = LeaveRequest::query()->create(['user_id' => $this->person->id, 'leave_type_id' => $type->id, 'starts_on' => $day, 'ends_on' => $day, 'part' => 'full', 'halves' => 2, 'status' => $status]);
            DB::table('erp_leave_days')->insert(['company_id' => $this->company->id, 'request_id' => $request->id, 'user_id' => $this->person->id, 'day' => $day, 'halves' => 2]);
        }
    });
    $after = $days();

    expect($after['periods'][9]['work_days'])->toEqual($before['periods'][9]['work_days'] - 1)
        ->and($after['periods'][9]['leave_days'])->toEqual(1)
        ->and($after['usual']['done'])->toBeLessThanOrEqual($before['usual']['done']);
});

it('is seen by them, their manager and the Owner only', function () {
    [$admin] = memberOf($this->company, CompanyRole::Admin);
    [$manager] = memberOf($this->company, CompanyRole::Member);
    [$guest] = memberOf($this->company, CompanyRole::Guest);
    $this->company->memberships()->where('user_id', $this->person->id)->update(['manager_id' => $manager->id]);
    $url = route('performance.show', ['company' => $this->company, 'user' => $this->person]);

    $this->actingAs($this->person)->get($url)->assertOk();
    $this->actingAs($manager)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('people', 2));
    $this->actingAs($this->owner)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('people', 4));
    $this->actingAs($admin)->get($url)->assertNotFound();
    $this->actingAs($this->person)->get(route('performance.show', ['company' => $this->company, 'user' => $manager]))->assertNotFound();
    $this->actingAs($guest)->get(route('performance.show', ['company' => $this->company]))->assertForbidden();
});

it('doesn’t name tasks in projects the viewer isn’t in', function () {
    [$manager] = memberOf($this->company, CompanyRole::Member);
    $this->company->memberships()->where('user_id', $this->person->id)->update(['manager_id' => $manager->id]);
    finishedOn($this->project, $this->person, '2026-10-05', ['title' => 'Secret']);

    Sanctum::actingAs($manager);
    $h = companyHeaders($this->company);
    $this->getJson("/api/v1/performance/{$this->person->id}", $h)->assertOk()->assertJsonPath('data.periods.9.done', 1)
        ->assertJsonPath('data.hidden_tasks', 1)->assertJsonCount(0, 'data.tasks')->assertDontSee('Secret');
    $this->getJson('/api/v1/performance', $h)->assertOk()->assertJsonCount(2, 'data');
    $this->getJson("/api/v1/performance/{$this->owner->id}", $h)->assertNotFound();
});
