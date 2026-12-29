<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Domain\Tasks\Actions\CompleteTask;

beforeEach(function () {
    [$this->owner, $this->company] = memberOf();
    $this->project = makeProject($this->company, $this->owner, ['starts_on' => '2027-01-10', 'color' => 'green', 'icon' => 'globe', 'description' => 'For clients']);
});

it('starts a project from another one’s shape', function () {
    inCompany($this->company, function () {
        $this->project->statuses()->create(['company_id' => $this->company->id, 'name' => 'With the client', 'color' => 'purple', 'category' => 'review', 'position' => 9]);
        $label = $this->project->labels()->create(['company_id' => $this->company->id, 'name' => 'Design', 'color' => 'red']);
        $milestone = $this->project->milestones()->create(['company_id' => $this->company->id, 'name' => 'Launch', 'due_on' => '2027-01-20']);
        $waiting = $this->project->statuses()->where('name', 'With the client')->sole();
        $task = makeTask($this->project, $this->owner, [
            'title' => 'Draw it', 'due_on' => '2027-01-13', 'label_ids' => [$label->id], 'milestone_id' => $milestone->id,
            'status_id' => $waiting->id, 'assignee_ids' => [$this->owner->id], 'estimate_minutes' => 60,
        ]);
        makeTask($this->project, $this->owner, ['title' => 'Sketch', 'parent_id' => $task->id]);
        app(CompleteTask::class)->handle(makeTask($this->project, $this->owner, ['title' => 'Signed off']));
    });

    $this->actingAs($this->owner)->post(route('projects.template.store', [$this->company, $this->project]), ['name' => 'Website'])->assertSessionHasNoErrors();
    $template = ProjectTemplate::withoutGlobalScopes()->sole();
    expect($template->tasks_count)->toBe(3);

    $this->post(route('projects.store', $this->company), ['name' => 'New site', 'key' => 'NEW', 'starts_on' => '2027-06-01', 'template_id' => $template->id])->assertSessionHasNoErrors();

    $made = Project::withoutGlobalScopes()->where('key', 'NEW')->sole();
    inCompany($this->company, function () use ($made) {
        [$draw, $sketch, $signed] = $made->tasks()->with(['status', 'labels', 'milestone', 'assignees'])->orderBy('number')->get()->all();

        expect($made->statuses()->pluck('name')->all())->toHaveCount(5)->toContain('With the client')
            ->and($draw)->title->toBe('Draw it')->estimate_minutes->toBe(60)
            ->and($draw->due_on->toDateString())->toBe('2027-06-04')
            ->and($draw->status->name)->toBe('With the client')
            ->and($draw->status->project_id)->toBe($made->id)
            ->and($draw->labels->sole())->name->toBe('Design')->project_id->toBe($made->id)
            ->and($draw->milestone)->name->toBe('Launch')->project_id->toBe($made->id)
            ->and($draw->milestone->due_on->toDateString())->toBe('2027-06-11')
            // People don't come along, and nothing is done yet.
            ->and($draw->assignees)->toHaveCount(0)
            ->and($sketch->parent_id)->toBe($draw->id)
            ->and($signed->completed_at)->toBeNull();
    });
});

it('replaces a template of the same name, and is offered to whoever makes projects', function () {
    foreach ([1, 2] as $tasks) {
        makeTask($this->project, $this->owner);
        $this->actingAs($this->owner, 'sanctum')->postJson(route('api.v1.projects.template.store', $this->project), ['name' => 'Website'], companyHeaders($this->company))
            ->assertCreated()->assertJsonPath('data.tasks_count', $tasks);
    }

    $this->getJson(route('api.v1.project-templates.index'), companyHeaders($this->company))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.color', 'green');

    $guest = memberOf($this->company, CompanyRole::Guest)[0];
    $this->actingAs($guest, 'sanctum')->getJson(route('api.v1.project-templates.index'), companyHeaders($this->company))->assertForbidden();
});

it('keeps templates to their company, and deleting to who may', function () {
    [$stranger, $elsewhere] = memberOf();
    $manager = memberOf($this->company, CompanyRole::Manager)[0];
    $template = inCompany($this->company, fn () => ProjectTemplate::query()->create(['name' => 'Ours', 'content' => [], 'tasks_count' => 0, 'created_by' => $this->owner->id]));

    $this->actingAs($stranger)->post(route('projects.store', $elsewhere), ['name' => 'X', 'key' => 'XX', 'template_id' => $template->id])->assertSessionHasErrors('template_id');
    expect(Project::withoutGlobalScopes()->where('key', 'XX')->exists())->toBeFalse();
    $this->actingAs($stranger)->delete(route('project-templates.destroy', [$elsewhere, $template]))->assertNotFound();
    $this->actingAs($manager)->delete(route('project-templates.destroy', [$this->company, $template]))->assertForbidden();
    $this->actingAs($this->owner)->delete(route('project-templates.destroy', [$this->company, $template]))->assertRedirect();
    expect(ProjectTemplate::withoutGlobalScopes()->count())->toBe(0);
});
