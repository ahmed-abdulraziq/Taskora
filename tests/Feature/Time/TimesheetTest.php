<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Notifications\TimesheetReminder;
use App\Domain\TimeTracking\Notifications\TimesheetReviewed;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Thursday 17 December 2026; the company's week starts on Sunday the 13th.
    $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Africa/Cairo'));
    [$this->owner, $this->company] = memberOf();
    $this->manager = joinCompany(User::factory()->create(), $this->company, CompanyRole::Manager);
    $this->dev = joinCompany(User::factory()->create(), $this->company);
    $this->company->memberships()->where('user_id', $this->dev->id)->update(['manager_id' => $this->manager->id]);
    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->dev);
    $this->task = makeTask($this->project, $this->owner, ['title' => 'Landing page', 'estimate_minutes' => 480]);
});

function grid($test, string $week = '2026-12-17'): array
{
    return $test->actingAs($test->dev, 'sanctum')->withHeaders(companyHeaders($test->company))
        ->getJson(route('api.v1.timesheet.show', ['week' => $week]))
        ->assertOk()
        ->json('data');
}

it('adds time by hand and shows it in the weekly grid with totals', function () {
    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), [
        'task_id' => $this->task->id, 'spent_on' => '2026-12-14', 'minutes' => 90, 'note' => 'Hero', 'billable' => true,
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), [
        'task' => 'VTX-1', 'spent_on' => '2026-12-16', 'minutes' => 30,
    ])->assertSessionHasNoErrors();

    $data = grid($this);

    expect($data['week_start'])->toBe('2026-12-13')
        ->and($data['days'][0])->toBe('2026-12-13')
        ->and($data['rows'])->toHaveCount(1)
        ->and($data['rows'][0]['task']['ref'])->toBe('VTX-1')
        ->and($data['rows'][0]['minutes'])->toBe([0, 90, 0, 30, 0, 0, 0])
        ->and($data['day_totals'])->toBe([0, 90, 0, 30, 0, 0, 0])
        ->and($data['total'])->toBe(120)
        ->and($data['status'])->toBe('draft');
});

it('starts the week on the day the company chose', function () {
    $this->company->update(['week_starts_on' => 6]);

    expect(grid($this)['week_start'])->toBe('2026-12-12')
        ->and(grid($this, '2026-12-19')['week_start'])->toBe('2026-12-19');
});

it('sets a day’s time by typing in a timesheet cell', function () {
    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-15', 'minutes' => 60]);
    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-15', 'minutes' => 30]);

    // Up: one entry for the difference.
    $this->actingAs($this->dev)->put(route('time.timesheet.cell', $this->company), ['task_id' => $this->task->id, 'day' => '2026-12-15', 'minutes' => 120])
        ->assertSessionHasNoErrors();
    expect(TimeEntry::withoutGlobalScopes()->sum('duration_seconds'))->toBe(7200);

    // Down: newest entries shrink or go first.
    $this->actingAs($this->dev)->put(route('time.timesheet.cell', $this->company), ['task_id' => $this->task->id, 'day' => '2026-12-15', 'minutes' => 45])
        ->assertSessionHasNoErrors();
    expect(TimeEntry::withoutGlobalScopes()->sum('duration_seconds'))->toBe(2700)
        ->and(grid($this)['rows'][0]['minutes'][2])->toBe(45);

    $this->actingAs($this->dev)->put(route('time.timesheet.cell', $this->company), ['task_id' => $this->task->id, 'day' => '2026-12-15', 'minutes' => 0]);
    expect(TimeEntry::withoutGlobalScopes()->count())->toBe(0);
});

it('lets people change only their own entries', function () {
    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-15', 'minutes' => 60]);
    $entry = TimeEntry::withoutGlobalScopes()->sole();

    $this->actingAs($this->manager)->patch(route('time.entries.update', [$this->company, $entry]), ['minutes' => 5])->assertForbidden();
    $this->actingAs($this->dev)->patch(route('time.entries.update', [$this->company, $entry]), ['minutes' => 75, 'billable' => true])
        ->assertSessionHasNoErrors();

    expect($entry->fresh()->duration_seconds)->toBe(4500)->and($entry->fresh()->billable)->toBeTrue();

    $this->actingAs($this->dev)->delete(route('time.entries.destroy', [$this->company, $entry]))->assertSessionHasNoErrors();
    expect(TimeEntry::withoutGlobalScopes()->count())->toBe(0);
});

it('closes a submitted week, and the direct manager approves it', function () {
    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-14', 'minutes' => 480, 'billable' => true]);

    $this->actingAs($this->dev)->post(route('time.timesheet.submit', $this->company), ['week' => '2026-12-14'])->assertSessionHasNoErrors();
    $timesheet = Timesheet::withoutGlobalScopes()->sole();
    expect($timesheet->status->value)->toBe('submitted')->and($timesheet->total_seconds)->toBe(28800);

    // Closed: no new time, no changes, no timer.
    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-15', 'minutes' => 10])
        ->assertSessionHasErrors('spent_on');
    $this->actingAs($this->dev)->put(route('time.timesheet.cell', $this->company), ['task_id' => $this->task->id, 'day' => '2026-12-14', 'minutes' => 10])
        ->assertSessionHasErrors('day');
    $this->actingAs($this->dev)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id])
        ->assertSessionHasErrors('task_id');

    // The manager sees it waiting, with the billable share.
    $this->actingAs($this->manager)->get(route('approvals.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page
            ->component('time/approvals')
            ->has('pending', 1)
            ->where('pending.0.user.id', $this->dev->id)
            ->where('pending.0.billable_seconds', 28800));

    // Someone who doesn't review this person can't approve.
    $peer = joinCompany(User::factory()->create(), $this->company, CompanyRole::Manager);
    $this->actingAs($peer)->post(route('timesheets.approve', [$this->company, $timesheet]))->assertForbidden();
    $this->actingAs($this->dev)->post(route('timesheets.approve', [$this->company, $timesheet]))->assertForbidden();

    $this->actingAs($this->manager)->post(route('timesheets.approve', [$this->company, $timesheet]))->assertSessionHasNoErrors();
    expect($timesheet->fresh()->status->value)->toBe('approved')
        ->and($timesheet->fresh()->reviewed_by)->toBe($this->manager->id);
});

it('lets the department head review too', function () {
    $head = joinCompany(User::factory()->create(), $this->company, CompanyRole::Manager);
    $this->actingAs($this->owner)->post(route('departments.store', $this->company), ['name' => 'Engineering', 'head_user_id' => $head->id]);
    $department = $this->company->departments()->sole();
    $this->company->memberships()->where('user_id', $this->dev->id)->update(['department_id' => $department->id]);

    $this->actingAs($this->dev)->post(route('time.timesheet.submit', $this->company), ['week' => '2026-12-14']);
    $timesheet = Timesheet::withoutGlobalScopes()->sole();

    $this->actingAs($head)->post(route('timesheets.approve', [$this->company, $timesheet]))->assertSessionHasNoErrors();
});

it('sends a week back with a note, which opens it again', function () {
    Notification::fake();
    $this->actingAs($this->dev)->post(route('time.timesheet.submit', $this->company), ['week' => '2026-12-14']);
    $timesheet = Timesheet::withoutGlobalScopes()->sole();

    $this->actingAs($this->manager)->post(route('timesheets.reject', [$this->company, $timesheet]), [])->assertSessionHasErrors('note');
    $this->actingAs($this->manager)->post(route('timesheets.reject', [$this->company, $timesheet]), ['note' => 'Monday is missing'])
        ->assertSessionHasNoErrors();

    expect($timesheet->fresh()->status->value)->toBe('rejected');
    Notification::assertSentTo($this->dev, TimesheetReviewed::class);

    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-14', 'minutes' => 60])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->dev)->post(route('time.timesheet.submit', $this->company), ['week' => '2026-12-14'])->assertSessionHasNoErrors();
    expect($timesheet->fresh()->status->value)->toBe('submitted');
});

it('lets only admins reopen an approved week, and logs it', function () {
    $this->actingAs($this->dev)->post(route('time.timesheet.submit', $this->company), ['week' => '2026-12-14']);
    $timesheet = Timesheet::withoutGlobalScopes()->sole();
    $this->actingAs($this->manager)->post(route('timesheets.approve', [$this->company, $timesheet]));

    $this->actingAs($this->manager)->post(route('timesheets.reopen', [$this->company, $timesheet]))->assertForbidden();
    $this->actingAs($this->owner)->post(route('timesheets.reopen', [$this->company, $timesheet]), ['reason' => 'Wrong project'])
        ->assertSessionHasNoErrors();

    expect($timesheet->fresh()->status->value)->toBe('draft');
    $log = AuditLog::withoutGlobalScopes()->sole();
    expect($log->action)->toBe('timesheet.reopened')
        ->and($log->user_id)->toBe($this->owner->id)
        ->and($log->data['previous_status'])->toBe('approved')
        ->and($log->data['reason'])->toBe('Wrong project');

    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-14', 'minutes' => 15])
        ->assertSessionHasNoErrors();
});

it('refuses to submit while a timer runs in that week', function () {
    $this->actingAs($this->dev)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id]);

    $this->actingAs($this->dev)->post(route('time.timesheet.submit', $this->company), ['week' => '2026-12-17'])
        ->assertSessionHasErrors('week');
});

it('hides the approvals page from people who review nobody', function () {
    $this->actingAs($this->dev)->get(route('approvals.index', $this->company))->assertForbidden();
    $this->actingAs($this->dev)->get(route('time.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page->where('approvals', null));
    $this->actingAs($this->manager)->get(route('time.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page->where('approvals.pending', 0));
});

it('reminds people on the last work day of the week, once', function () {
    Notification::fake();
    $this->actingAs($this->owner)->post(route('time.timesheet.submit', $this->company), ['week' => '2026-12-14']);
    joinCompany(User::factory()->create(), $this->company, CompanyRole::Guest);

    // Thursday morning: too early.
    $this->artisan('time:remind-timesheets')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(Carbon::parse('2026-12-17 15:00', 'Africa/Cairo'));
    $this->artisan('time:remind-timesheets')->assertSuccessful();
    $this->artisan('time:remind-timesheets')->assertSuccessful();

    Notification::assertSentToTimes($this->dev, TimesheetReminder::class, 1);
    Notification::assertSentToTimes($this->manager, TimesheetReminder::class, 1);
    Notification::assertNotSentTo($this->owner, TimesheetReminder::class);
    Notification::assertCount(2);
});

it('offers the tasks assigned to me on the Time Tracker page', function () {
    $mine = makeTask($this->project, $this->owner, ['title' => 'Mine', 'assignee_ids' => [$this->dev->id]]);
    $this->actingAs($this->dev)->post(route('time.entries.store', $this->company), [
        'task_id' => $mine->id, 'spent_on' => '2026-12-16', 'minutes' => 45,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->dev)->get(route('time.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page
            ->component('time/index')
            ->has('taskOptions', 1)
            ->where('taskOptions.0.id', $mine->id)
            ->where('focus.id', $mine->id)
            ->where('focus.logged_seconds', 2700)
            ->has('entries', 1));

    $this->actingAs($this->dev)->get(route('time.index', [$this->company, 'tab' => 'report']))
        ->assertInertia(fn (Assert $page) => $page->where('report.total_seconds', 2700));
});
