<?php

use App\Domain\Collaboration\Actions\RemindDueTasks;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Holiday;
use App\Domain\Meetings\Enums\Recurrence;
use App\Domain\Meetings\Support\MeetingSchedule;
use App\Domain\Reports\Support\Capacity;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/*
| T-118: the company's public holidays. Reminders skip them, capacity
| leaves them out, a daily meeting series steps over them and the calendar
| shows them. T-510: settings changes are in the audit log.
*/

beforeEach(function () {
    // Wednesday 16 December 2026; the week runs Sunday to Thursday.
    $this->travelTo(Carbon::parse('2026-12-16 09:00', 'Africa/Cairo'));
    [$this->owner, $this->company] = memberOf();
    $this->company->update(['timezone' => 'Africa/Cairo', 'work_week' => [7, 1, 2, 3, 4]]);
    $this->admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);
    $this->manager = joinCompany(User::factory()->create(), $this->company, CompanyRole::Manager);
});

function addHoliday(User $by, string $name, string $from, ?string $to = null): Holiday
{
    test()->actingAs($by)->post(route('company.holidays.store', test()->company), [
        'name' => $name, 'starts_on' => $from, 'ends_on' => $to ?? $from,
    ])->assertSessionHasNoErrors();

    return inCompany(test()->company, fn () => Holiday::query()->latest('id')->firstOrFail());
}

it('lets Owners and Admins add and remove holidays, in the audit log', function () {
    $holiday = addHoliday($this->admin, 'Christmas', '2027-01-07');

    expect($holiday->created_by)->toBe($this->admin->id)
        ->and($holiday->ends_on->toDateString())->toBe('2027-01-07');

    $this->actingAs($this->owner)->get(route('company.edit', $this->company))
        ->assertInertia(fn (Assert $page) => $page->component('companies/settings')
            ->where('holidays.0.name', 'Christmas')
            ->where('holidays.0.starts_on', '2027-01-07'));

    $this->actingAs($this->manager)->post(route('company.holidays.store', $this->company), [
        'name' => 'Sneaky', 'starts_on' => '2027-01-08', 'ends_on' => '2027-01-08',
    ])->assertForbidden();
    $this->actingAs($this->manager)->delete(route('company.holidays.destroy', [$this->company, $holiday]))->assertForbidden();

    $this->actingAs($this->owner)->delete(route('company.holidays.destroy', [$this->company, $holiday]))->assertRedirect();
    expect(inCompany($this->company, fn () => Holiday::query()->count()))->toBe(0);

    $actions = AuditLog::withoutGlobalScopes()->where('company_id', $this->company->id)->pluck('data', 'action');
    expect($actions['holiday.added'])->toBe(['name' => 'Christmas', 'starts_on' => '2027-01-07', 'ends_on' => '2027-01-07'])
        ->and($actions)->toHaveKey('holiday.removed');

    $this->actingAs($this->owner)->get(route('audit.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page->where('entries.data.0.details', 'Christmas, 2027-01-07 to 2027-01-07'));
});

it('refuses holidays that end first or run past two weeks', function () {
    $this->actingAs($this->owner)->post(route('company.holidays.store', $this->company), [
        'name' => 'Backwards', 'starts_on' => '2027-01-10', 'ends_on' => '2027-01-09',
    ])->assertSessionHasErrors('ends_on');
    $this->actingAs($this->owner)->post(route('company.holidays.store', $this->company), [
        'name' => 'Long', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-15',
    ])->assertSessionHasErrors('ends_on');
    $this->actingAs($this->owner)->post(route('company.holidays.store', $this->company), [
        'name' => 'Odd', 'starts_on' => '7/1/2027',
    ])->assertSessionHasErrors('starts_on');

    expect(inCompany($this->company, fn () => Holiday::query()->count()))->toBe(0);
});

it('keeps each company’s holidays to itself', function () {
    addHoliday($this->owner, 'Ours', '2026-12-17');
    [, $other] = memberOf();

    expect(Holiday::between($other->id, '2026-12-01', '2026-12-31'))->toBe([])
        ->and(Holiday::between($this->company->id, '2026-12-01', '2026-12-31'))->toBe(['2026-12-17' => 'Ours']);
});

it('sends due reminders on work days only, covering the days off ahead', function () {
    addHoliday($this->owner, 'Holiday', '2026-12-17');
    $project = makeProject($this->company, $this->owner);
    $task = makeTask($project, $this->owner, ['due_on' => '2026-12-20']);
    $task->assignees()->attach($this->owner->id);

    // Wednesday: Thursday is a holiday and Friday and Saturday are off, so
    // Sunday is the next work day.
    expect(app(RemindDueTasks::class)->handle())->toBe(1);

    // Nothing goes out on the holiday itself.
    $this->travelTo(Carbon::parse('2026-12-17 09:00', 'Africa/Cairo'));
    DatabaseNotification::query()->delete();
    inCompany($this->company, fn () => $task->update(['due_on' => '2026-12-21']));
    expect(app(RemindDueTasks::class)->handle())->toBe(0);
});

it('leaves holidays out of capacity, the timesheet day and daily meetings', function () {
    addHoliday($this->owner, 'Long weekend', '2026-12-24', '2026-12-26');

    // Sunday 20 to Thursday 24 December: four work days, not five.
    $capacity = app(Capacity::class);
    expect($capacity->workDays($this->company, CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-26')))->toBe(4);

    inCompany($this->company, function () {
        $calendar = app(CompanyCalendar::class);
        expect($calendar->lastWorkDay(CarbonImmutable::parse('2026-12-19'))->toDateString())->toBe('2026-12-23')
            ->and($calendar->isWorkDay('2026-12-24'))->toBeFalse()
            ->and($calendar->workDaysAfter('2026-12-23', 1)->toDateString())->toBe('2026-12-27');
    });

    $dates = app(MeetingSchedule::class)->occurrences(
        $this->company,
        CarbonImmutable::parse('2026-12-22 10:00', 'Africa/Cairo'),
        Recurrence::Daily,
        '2026-12-28',
    );
    expect(array_map(fn ($d) => $d->toDateString(), $dates))->toBe(['2026-12-22', '2026-12-23', '2026-12-27', '2026-12-28']);
});

it('shows holidays on the calendar and the timeline', function () {
    addHoliday($this->owner, 'Christmas', '2027-01-07');

    $this->actingAs($this->owner)->get(route('calendar.index', ['company' => $this->company->slug, 'date' => '2027-01-07']))
        ->assertInertia(fn (Assert $page) => $page->where('holidays.2027-01-07', 'Christmas'));
    $this->actingAs($this->owner)->get(route('calendar.index', ['company' => $this->company->slug, 'date' => '2027-03-07']))
        ->assertInertia(fn (Assert $page) => $page->where('holidays', []));
});

it('records which company settings changed', function () {
    $this->actingAs($this->owner)->post(route('company.update', $this->company), [
        'name' => 'Renamed',
        'timezone' => 'Africa/Cairo',
        'locale' => $this->company->locale,
        'work_week' => [7, 1, 2, 3, 4],
        'week_starts_on' => 6,
        'work_hours' => ['start' => '08:00', 'end' => '16:00'],
    ])->assertSessionHasNoErrors();

    $log = AuditLog::withoutGlobalScopes()->where('company_id', $this->company->id)->where('action', 'company.updated')->firstOrFail();
    expect($log->data['fields'])->toContain('name', 'work_hours');

    $this->actingAs($this->owner)->get(route('audit.index', $this->company))
        ->assertInertia(fn (Assert $page) => $page->where('entries.data.0.details', fn (string $details) => str_contains($details, 'Name') && str_contains($details, 'Working day')));
});
