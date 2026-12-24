<?php

use App\Domain\Collaboration\Notifications\TaskAssigned;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Tasks\Actions\CompleteTask;
use App\Domain\Tasks\Enums\RepeatFrequency;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Models\TaskRepeat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    // A Monday; the work week is Sunday to Thursday.
    $this->travelTo('2027-03-01 09:00:00');
    [$this->owner, $this->company] = memberOf();
    $this->company->forceFill(['timezone' => 'UTC', 'work_week' => [7, 1, 2, 3, 4]])->save();
    $this->project = makeProject($this->company, $this->owner);
});

function repeatTask(Task $task, string $frequency, ?string $endsOn = null)
{
    return test()->actingAs(test()->owner)->put(route('tasks.repeat.update', [test()->company, $task]), ['frequency' => $frequency, 'ends_on' => $endsOn]);
}

/**
 * The due days of the project's tasks, in the order they were made.
 *
 * @return list<string|null>
 */
function dueDays(): array
{
    return Task::withoutGlobalScopes()->whereNull('parent_id')->orderBy('number')->get()->map(fn ($task) => $task->due_on?->toDateString())->all();
}

it('makes the next task on its day, with its people, labels and subtasks', function () {
    $sara = memberOf($this->company, CompanyRole::Member)[0];
    $gone = memberOf($this->company, CompanyRole::Member)[0];
    $label = inCompany($this->company, fn () => $this->project->labels()->create(['company_id' => $this->company->id, 'name' => 'Report', 'color' => 'blue']));
    $task = makeTask($this->project, $this->owner, [
        'title' => 'Weekly report', 'starts_on' => '2027-03-02', 'due_on' => '2027-03-04', 'priority' => 'high',
        'assignee_ids' => [$sara->id, $gone->id], 'label_ids' => [$label->id],
    ]);
    makeTask($this->project, $this->owner, ['title' => 'Numbers', 'parent_id' => $task->id, 'due_on' => '2027-03-03']);
    repeatTask($task, 'weekly')->assertSessionHasNoErrors();
    expect(TaskRepeat::withoutGlobalScopes()->sole()->next_on->toDateString())->toBe('2027-03-09');

    inCompany($this->company, fn () => app(CompleteTask::class)->handle($task));
    $this->company->memberships()->where('user_id', $gone->id)->update(['status' => 'deactivated']);
    Notification::fake();

    $this->travelTo('2027-03-08 23:00:00');
    $this->artisan('tasks:repeat')->assertSuccessful();
    expect(Task::withoutGlobalScopes()->count())->toBe(2);

    $this->travelTo('2027-03-09 01:00:00');
    $this->artisan('tasks:repeat')->expectsOutput('Made 1 repeating tasks.');
    $this->artisan('tasks:repeat')->expectsOutput('Made 0 repeating tasks.');

    $next = Task::withoutGlobalScopes()->with(['assignees', 'labels', 'subtasks', 'repeat'])->where('number', 3)->sole();
    expect($next)->title->toBe('Weekly report')->priority->value->toBe('high')->completed_at->toBeNull()
        ->and($next->starts_on->toDateString())->toBe('2027-03-09')
        ->and($next->due_on->toDateString())->toBe('2027-03-11')
        ->and($next->assignees->modelKeys())->toBe([$sara->id])
        ->and($next->labels->modelKeys())->toBe([$label->id])
        ->and($next->subtasks->sole()->due_on->toDateString())->toBe('2027-03-10')
        ->and($next->repeat->next_on->toDateString())->toBe('2027-03-16')
        ->and($task->fresh()->repeat)->toBeNull();
    Notification::assertSentToTimes($sara, TaskAssigned::class, 1);
});

it('keeps the day of the month, and catches up with one task after missed ones', function () {
    $anchor = CarbonImmutable::parse('2027-01-31');
    expect(RepeatFrequency::Monthly->after($anchor, 1)->toDateString())->toBe('2027-02-28')
        ->and(RepeatFrequency::Monthly->after($anchor, 2)->toDateString())->toBe('2027-03-31')
        ->and(RepeatFrequency::Quarterly->after($anchor, 1)->toDateString())->toBe('2027-04-30')
        ->and(RepeatFrequency::Yearly->after($anchor, 1)->toDateString())->toBe('2028-01-31');

    repeatTask(makeTask($this->project, $this->owner, ['due_on' => '2027-01-31']), 'monthly')->assertSessionHasNoErrors();
    expect(TaskRepeat::withoutGlobalScopes()->sole()->next_on->toDateString())->toBe('2027-03-31');

    $this->travelTo('2027-06-10 09:00:00');
    $this->artisan('tasks:repeat')->assertSuccessful();
    expect(dueDays())->toBe(['2027-01-31', '2027-05-31'])
        ->and(TaskRepeat::withoutGlobalScopes()->sole()->next_on->toDateString())->toBe('2027-06-30');
});

it('repeats daily on work days only, and stops on its last day', function () {
    // Wednesday; Friday and Saturday are off.
    repeatTask(makeTask($this->project, $this->owner, ['due_on' => '2027-03-03']), 'daily', '2027-03-07')->assertSessionHasNoErrors();

    foreach (range(3, 10) as $day) {
        $this->travelTo("2027-03-{$day} 09:00:00");
        $this->artisan('tasks:repeat')->assertSuccessful();
    }

    expect(dueDays())->toBe(['2027-03-03', '2027-03-04', '2027-03-07'])
        ->and(TaskRepeat::withoutGlobalScopes()->count())->toBe(0);
});

it('waits while the project is archived, and ends with the task', function () {
    $task = makeTask($this->project, $this->owner, ['due_on' => '2027-03-02']);
    repeatTask($task, 'weekly');
    $this->project->forceFill(['archived_at' => now()])->save();
    $this->travelTo('2027-03-09 09:00:00');
    $this->artisan('tasks:repeat')->assertSuccessful();
    expect(dueDays())->toBe(['2027-03-02']);

    $this->project->forceFill(['archived_at' => null])->save();
    $this->actingAs($this->owner)->delete(route('tasks.destroy', [$this->company, $task]));
    $this->artisan('tasks:repeat')->assertSuccessful();
    expect(TaskRepeat::withoutGlobalScopes()->count())->toBe(0)->and(dueDays())->toBe([]);
});

it('is set and stopped by whoever edits the task, on the web and the API', function () {
    $task = makeTask($this->project, $this->owner, ['due_on' => '2027-03-02']);
    $subtask = makeTask($this->project, $this->owner, ['parent_id' => $task->id]);
    $viewer = memberOf($this->company, CompanyRole::Guest)[0];
    addToProject($this->project, $viewer);

    repeatTask($subtask, 'weekly')->assertSessionHasErrors('frequency');
    repeatTask($task, 'hourly')->assertSessionHasErrors('frequency');
    repeatTask($task, 'weekly', '2027-03-08')->assertSessionHasErrors('ends_on');
    $this->actingAs($viewer)->put(route('tasks.repeat.update', [$this->company, $task]), ['frequency' => 'weekly'])->assertForbidden();
    expect(TaskRepeat::withoutGlobalScopes()->count())->toBe(0);

    $headers = companyHeaders($this->company);
    $this->actingAs($this->owner, 'sanctum')->putJson(route('api.v1.tasks.repeat.update', $task), ['frequency' => 'monthly'], $headers)
        ->assertOk()->assertExactJson(['data' => ['frequency' => 'monthly', 'next_on' => '2027-04-02', 'ends_on' => null]]);
    $this->getJson(route('api.v1.tasks.show', $task), $headers)->assertJsonPath('data.repeat.frequency', 'monthly');
    $this->deleteJson(route('api.v1.tasks.repeat.destroy', $task), [], $headers)->assertNoContent();
    expect(TaskRepeat::withoutGlobalScopes()->count())->toBe(0);
});
