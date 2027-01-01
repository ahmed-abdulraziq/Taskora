<?php

use App\Domain\Collaboration\Models\Activity;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Actions\ManageProjectTemplate;
use App\Domain\Projects\Models\TaskField;
use App\Domain\Tasks\Actions\RepeatTask;
use App\Domain\Tasks\Models\Task;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->owner, $this->company] = memberOf();
    $this->project = makeProject($this->company, $this->owner);
    $this->task = makeTask($this->project, $this->owner);
    $this->actingAs($this->owner);
});

function addField(array $data): TaskField
{
    test()->post(route('projects.task-fields.store', ['company' => test()->company, 'project' => test()->project]), $data)->assertSessionHasNoErrors();

    return TaskField::withoutGlobalScopes()->latest('id')->firstOrFail();
}

function setFields(array $fields)
{
    return test()->patch(route('tasks.update', ['company' => test()->company, 'task' => test()->task]), ['fields' => $fields]);
}

it('keeps what each kind of field holds, and says so in the history', function () {
    $platform = addField(['name' => 'Platform', 'kind' => 'choice', 'options' => ['Web', ' App ', 'Web', ''], 'on_list' => true]);
    $cost = addField(['name' => 'Cost', 'kind' => 'number']);
    $day = addField(['name' => 'Launch', 'kind' => 'date']);
    $paid = addField(['name' => 'Paid', 'kind' => 'check']);
    $note = addField(['name' => 'Order', 'kind' => 'text']);
    expect($platform->options)->toBe(['Web', 'App']);

    setFields([$platform->id => 'App', $cost->id => '12.50', $day->id => '2027-02-01', $paid->id => true, $note->id => ' A-1 '])->assertSessionHasNoErrors();
    expect($this->task->refresh()->field_values)->toEqual([$platform->id => 'App', $cost->id => 12.5, $day->id => '2027-02-01', $paid->id => true, $note->id => 'A-1']);
    expect(Activity::withoutGlobalScopes()->where('event', 'task.field')->get()->pluck('properties.name')->all())->toBe(['Platform', 'Cost', 'Launch', 'Paid', 'Order']);

    // One at a time, as the drawer saves them.
    setFields([$cost->id => null])->assertSessionHasNoErrors();
    setFields([$paid->id => false])->assertSessionHasNoErrors();
    expect(array_keys($this->task->refresh()->field_values))->toBe([$platform->id, $day->id, $note->id]);

    foreach ([[$platform->id, 'Watch'], [$cost->id, 'many'], [$day->id, '2027-02-31'], [999, 'x'], [$note->id, str_repeat('a', 501)]] as [$id, $value]) {
        setFields([$id => $value])->assertSessionHasErrors('fields');
    }

    $this->get(route('projects.show', ['company' => $this->company, 'project' => $this->project, 'task' => $this->task->ref]))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('project.task_fields', 5)->where("tasks.0.fields.{$platform->id}", 'App')->has('drawer.project.task_fields', 5));
});

it('changes, sorts and removes fields', function () {
    $ids = fn (TaskField $f) => ['company' => $this->company, 'project' => $this->project, 'taskField' => $f->id];
    $platform = addField(['name' => 'Platform', 'kind' => 'choice', 'options' => ['Web', 'App']]);
    $note = addField(['name' => 'Order', 'kind' => 'text']);
    setFields([$platform->id => 'Web', $note->id => 'A-1']);

    $this->put(route('projects.task-fields.update', $ids($platform)), ['name' => 'Order', 'options' => ['a', 'b']])->assertSessionHasErrors('name');
    $this->put(route('projects.task-fields.update', $ids($platform)), ['name' => 'Target', 'options' => ['App', 'Watch']])->assertSessionHasNoErrors();
    // The choice taken away stays on the task, and doesn't stop other changes.
    setFields([$platform->id => 'Web', $note->id => 'A-2'])->assertSessionHasNoErrors();
    expect($this->task->refresh()->field_values)->toBe([$platform->id => 'Web', $note->id => 'A-2']);

    $this->post(route('projects.task-fields.reorder', ['company' => $this->company, 'project' => $this->project]), ['ids' => [$note->id, $platform->id]]);
    expect($this->project->taskFields()->pluck('id')->all())->toBe([$note->id, $platform->id]);

    $this->delete(route('projects.task-fields.destroy', $ids($note)))->assertSessionHasNoErrors();
    expect($this->task->refresh()->field_values)->toBe([$platform->id => 'Web']);
    $this->delete(route('projects.task-fields.destroy', $ids($platform)));
    expect($this->task->refresh()->field_values)->toBeNull();

    [$member] = memberOf($this->company, CompanyRole::Member);
    addToProject($this->project, $member);
    $this->actingAs($member)->post(route('projects.task-fields.store', ['company' => $this->company, 'project' => $this->project]), ['name' => 'X', 'kind' => 'text'])->assertForbidden();
});

it('carries fields into templates and repeating tasks', function () {
    $platform = addField(['name' => 'Platform', 'kind' => 'choice', 'options' => ['Web', 'App'], 'on_list' => true]);
    setFields([$platform->id => 'App']);

    $copy = inCompany($this->company, function () {
        $template = app(ManageProjectTemplate::class)->save($this->project, $this->owner, 'Launch');

        return app(CreateProject::class)->handle($this->company, $this->owner, ['name' => 'Second', 'key' => 'SEC', 'template_id' => $template->id]);
    });
    $field = TaskField::withoutGlobalScopes()->where('project_id', $copy->id)->sole();
    expect($field)->name->toBe('Platform')->on_list->toBeTrue()
        ->and(Task::withoutGlobalScopes()->where('project_id', $copy->id)->sole()->field_values)->toBe([$field->id => 'App']);

    inCompany($this->company, function () {
        $this->task->forceFill(['due_on' => now()])->save();
        app(RepeatTask::class)->set($this->task, $this->owner, ['frequency' => 'weekly']);
    });
    $this->travel(8)->days();
    expect(app(RepeatTask::class)->due())->toBe(1)
        ->and(Task::withoutGlobalScopes()->where('project_id', $this->project->id)->latest('id')->first()->field_values)->toBe([$platform->id => 'App']);
});

it('works through the API', function () {
    Sanctum::actingAs($this->owner);
    $h = companyHeaders($this->company);
    $url = "/api/v1/projects/{$this->project->key}/task-fields";
    $id = $this->postJson($url, ['name' => 'Cost', 'kind' => 'number'], $h)->assertCreated()->json('data.id');
    $this->getJson($url, $h)->assertOk()->assertJsonCount(1, 'data');
    $this->putJson("{$url}/{$id}", ['name' => 'Price'], $h)->assertOk()->assertJsonPath('data.name', 'Price');
    $this->patchJson("/api/v1/tasks/{$this->task->id}", ['fields' => [$id => 7]], $h)->assertOk()->assertJsonPath("data.fields.{$id}", 7);
    $this->deleteJson("{$url}/{$id}", [], $h)->assertNoContent();
});
