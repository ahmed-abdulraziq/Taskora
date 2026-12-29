<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Collaboration\Models\Comment;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/*
| T-508: clients, billable time, and what a client's people see as Guests.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Africa/Cairo'));
    [$this->owner, $this->company] = memberOf();
    $this->manager = joinCompany(User::factory()->create(['name' => 'Mona Manager']), $this->company, CompanyRole::Manager);
    $this->member = joinCompany(User::factory()->create(['name' => 'Dev Member']), $this->company);
    $this->guest = joinCompany(User::factory()->create(['name' => 'Gina Guest']), $this->company, CompanyRole::Guest);

    $this->project = makeProject($this->company, $this->owner, ['name' => 'Website', 'key' => 'WEB']);
    addToProject($this->project, $this->member);
    addToProject($this->project, $this->guest);
    $this->task = makeTask($this->project, $this->owner, ['title' => 'Homepage']);
});

function addClient(User $by, array $data = []): Client
{
    test()->actingAs($by)
        ->post(route('clients.store', test()->company), ['name' => 'Acme', ...$data])
        ->assertSessionHasNoErrors();

    return Client::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

function setProjectClient(User $by, Project $project, ?int $clientId, bool $billable = true)
{
    return test()->actingAs($by)->patch(route('projects.update', [$project->company, $project]), [
        'client_id' => $clientId,
        'billable' => $billable,
    ]);
}

function clientHours(User $user, Task $task, string $day, float $hours, bool $billable): void
{
    inCompany($task->company, fn () => TimeEntry::query()->create([
        'company_id' => $task->company_id,
        'user_id' => $user->id,
        'project_id' => $task->project_id,
        'task_id' => $task->id,
        'spent_on' => $day,
        'duration_seconds' => (int) ($hours * 3600),
        'billable' => $billable,
    ]));
}

it('lets Owners, Admins and Managers keep the client list', function () {
    $client = addClient($this->manager, ['contact_name' => 'Sara', 'contact_email' => 'Sara@Acme.TEST', 'notes' => 'Pays monthly']);

    expect($client->company_id)->toBe($this->company->id)
        ->and($client->contact_email)->toBe('sara@acme.test');

    $this->actingAs($this->owner)->patch(route('clients.update', [$this->company, $client]), ['name' => 'Acme Inc.', 'contact_email' => ''])
        ->assertSessionHasNoErrors();
    expect($client->fresh()->name)->toBe('Acme Inc.')->and($client->fresh()->contact_email)->toBeNull();

    $this->actingAs($this->owner)->get(route('clients.index', $this->company))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('clients/index')
            ->where('clients.0.name', 'Acme Inc.')
            ->where('clients.0.archived', false)
            ->where('canViewReports', true));

    foreach ([$this->member, $this->guest] as $user) {
        $this->actingAs($user)->get(route('clients.index', $this->company))->assertForbidden();
        $this->actingAs($user)->post(route('clients.store', $this->company), ['name' => 'Other'])->assertForbidden();
        $this->actingAs($user)->delete(route('clients.destroy', [$this->company, $client]))->assertForbidden();
    }
});

it('keeps client names unique in a company, whatever the case', function () {
    addClient($this->owner);

    $this->actingAs($this->owner)->post(route('clients.store', $this->company), ['name' => ' acme '])
        ->assertSessionHasErrors('name');
    $this->actingAs($this->owner)->post(route('clients.store', $this->company), ['name' => 'Acme', 'contact_email' => 'not-an-email'])
        ->assertSessionHasErrors(['contact_email']);

    // Another company can have its own Acme.
    [$other, $company] = memberOf();
    $this->actingAs($other)->post(route('clients.store', $company), ['name' => 'Acme'])->assertSessionHasNoErrors();
    expect(Client::query()->withoutGlobalScopes()->where('name', 'Acme')->count())->toBe(2);
});

it('links a project to a current client of the same company only', function () {
    $client = addClient($this->owner);

    setProjectClient($this->owner, $this->project, $client->id)->assertSessionHasNoErrors();
    expect($this->project->fresh())->client_id->toBe($client->id)->billable->toBeTrue();

    $this->actingAs($this->owner)->get(route('projects.settings', [$this->company, $this->project]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.client.name', 'Acme')
            ->where('project.billable', true)
            ->where('clients.0.name', 'Acme')
            ->where('canManageClients', true));

    // Archived: it stays on the project, but can't be picked for another.
    $this->actingAs($this->owner)->post(route('clients.archive', [$this->company, $client]), ['archived' => true])->assertSessionHasNoErrors();
    $other = makeProject($this->company, $this->owner, ['name' => 'App', 'key' => 'APP']);
    setProjectClient($this->owner, $other, $client->id)->assertSessionHasErrors('client_id');
    setProjectClient($this->owner, $this->project, $client->id)->assertSessionHasNoErrors();

    // Another company's client.
    [$stranger, $company] = memberOf();
    $theirs = inCompany($company, fn () => Client::query()->create(['company_id' => $company->id, 'name' => 'Theirs']));
    setProjectClient($this->owner, $other, $theirs->id)->assertSessionHasErrors('client_id');

    // Deleting a client keeps its projects.
    $this->actingAs($this->owner)->delete(route('clients.destroy', [$this->company, $client]))->assertSessionHasNoErrors();
    expect(Project::query()->withoutGlobalScopes()->find($this->project->id))->not->toBeNull()
        ->and($this->project->fresh()->client_id)->toBeNull();
});

it('marks new time billable when the project is', function () {
    inCompany($this->company, fn () => $this->project->update(['billable' => true]));

    $this->actingAs($this->member)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-16', 'minutes' => 60])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->member)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-16', 'minutes' => 30, 'billable' => false])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->member)->post(route('time.timer.start', $this->company), ['task_id' => $this->task->id])
        ->assertSessionHasNoErrors();

    $entries = TimeEntry::query()->withoutGlobalScopes()->where('user_id', $this->member->id)->orderBy('id')->get();
    expect($entries->pluck('billable')->all())->toBe([true, false, true]);

    // A project that isn't billable keeps new time non-billable.
    inCompany($this->company, fn () => $this->project->update(['billable' => false]));
    $this->actingAs($this->member)->post(route('time.entries.store', $this->company), ['task_id' => $this->task->id, 'spent_on' => '2026-12-15', 'minutes' => 15])
        ->assertSessionHasNoErrors();
    expect(TimeEntry::query()->withoutGlobalScopes()->latest('id')->first()->billable)->toBeFalse();
});

it('adds up each client’s hours in the period on the Reports page', function () {
    $acme = addClient($this->owner);
    $globex = addClient($this->owner, ['name' => 'Globex']);
    addClient($this->owner, ['name' => 'Idle Co']);
    $app = makeProject($this->company, $this->owner, ['name' => 'App', 'key' => 'APP']);
    $old = makeProject($this->company, $this->owner, ['name' => 'Old site', 'key' => 'OLD']);
    $inner = makeProject($this->company, $this->owner, ['name' => 'Internal', 'key' => 'INT']);
    setProjectClient($this->owner, $this->project, $acme->id);
    setProjectClient($this->owner, $old, $acme->id);
    setProjectClient($this->owner, $app, $globex->id, false);

    clientHours($this->member, $this->task, '2026-12-14', 3, true);
    clientHours($this->member, $this->task, '2026-12-15', 1, false);
    clientHours($this->member, makeTask($old, $this->owner), '2026-12-15', 2, true);
    clientHours($this->member, makeTask($inner, $this->owner), '2026-12-16', 4, false);
    // Outside the period.
    clientHours($this->member, $this->task, '2026-12-01', 9, true);
    // Old work on an archived project still counts for its client.
    inCompany($this->company, fn () => Project::query()->whereKey($old->id)->update(['archived_at' => now()]));

    $report = $this->actingAs($this->owner)
        ->get(route('reports.index', [$this->company, 'from' => '2026-12-13', 'to' => '2026-12-17', 'tab' => 'clients']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'clients'))
        ->viewData('page')['props']['report']['clients'];
    $h = 3600;

    // Idle Co has no projects, so no row; work with no client comes last.
    expect(array_map(fn ($row) => $row['client']['name'] ?? null, $report))->toBe(['Acme', 'Globex', null])
        ->and($report[0])->toMatchArray(['seconds' => 6 * $h, 'billable_seconds' => 5 * $h, 'non_billable_seconds' => 1 * $h])
        ->and(array_column($report[0]['projects'], 'key'))->toBe(['OLD', 'WEB'])
        ->and($report[0]['projects'][0])->toMatchArray(['archived' => true, 'seconds' => 2 * $h])
        ->and($report[1])->toMatchArray(['seconds' => 0, 'projects' => [[
            'id' => $app->id, 'key' => 'APP', 'name' => 'App', 'color' => $app->color, 'archived' => false, 'seconds' => 0, 'billable_seconds' => 0,
        ]]])
        ->and($report[2])->toMatchArray(['client' => null, 'seconds' => 4 * $h, 'billable_seconds' => 0]);

    $csv = $this->actingAs($this->owner)
        ->get(route('reports.export', [$this->company, 'format' => 'csv', 'tab' => 'clients', 'from' => '2026-12-13', 'to' => '2026-12-17']))
        ->assertOk()
        ->streamedContent();
    $lines = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\n", trim(substr($csv, 3))));

    expect($lines[0])->toBe(['Client', 'Key', 'Project', 'Hours', 'Billable hours', 'Non-billable hours'])
        ->and($lines[1])->toBe(['Acme', 'OLD', 'Old site', '2', '2', '0'])
        ->and($lines[2])->toBe(['Acme', 'WEB', 'Website', '4', '3', '1'])
        ->and(end($lines))->toBe(['No client', 'INT', 'Internal', '4', '0', '4']);

    $this->actingAs($this->owner)
        ->get(route('reports.export', [$this->company, 'format' => 'pdf', 'from' => '2026-12-13', 'to' => '2026-12-17']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('hides staff hours and internal talk from Guests', function () {
    $this->actingAs($this->owner)->post(route('tasks.comments.store', [$this->company, $this->task]), [
        'body' => 'Quote them 20 hours',
        'internal' => true,
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->member)->post(route('tasks.comments.store', [$this->company, $this->task]), [
        'body' => 'Looks good to the client',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('projects.comments.store', [$this->company, $this->project]), [
        'body' => 'Margins are thin here',
        'internal' => true,
    ])->assertSessionHasNoErrors();

    expect(Comment::query()->withoutGlobalScopes()->where('internal', true)->count())->toBe(2);

    $drawer = fn (User $user) => $this->actingAs($user)
        ->get(route('projects.show', [$this->company, $this->project]).'?task='.$this->task->ref)
        ->assertOk()
        ->viewData('page')['props']['drawer'];

    $staff = $drawer($this->member);
    expect(array_column($staff['comments'], 'body'))->toBe(['Quote them 20 hours', 'Looks good to the client'])
        ->and($staff['comments'][0]['internal'])->toBeTrue()
        ->and($staff['time'])->toMatchArray(['can_log' => true])
        ->and($staff['canPostInternal'])->toBeTrue()
        ->and($staff['activity'])->toHaveCount(3);

    $guest = $drawer($this->guest);
    expect(array_column($guest['comments'], 'body'))->toBe(['Looks good to the client'])
        ->and($guest['time'])->toBeNull()
        ->and($guest['canPostInternal'])->toBeFalse()
        // The task was created, and the comment the guest can read.
        ->and($guest['activity'])->toHaveCount(2);

    $this->actingAs($this->guest)->get(route('projects.activity', [$this->company, $this->project]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.postInternal', false)
            ->where('discussion', [])
            ->where('activity.items', fn ($items) => collect($items)->every(fn ($item) => ! str_contains(json_encode($item), 'internal'))));

    // A guest's comment is never internal, and guests aren't mentioned in one.
    $this->actingAs($this->guest)->post(route('tasks.comments.store', [$this->company, $this->task]), [
        'body' => 'Secret?',
        'internal' => true,
    ])->assertSessionHasNoErrors();
    expect(Comment::query()->withoutGlobalScopes()->latest('id')->first()->internal)->toBeFalse();

    $this->actingAs($this->owner)->post(route('tasks.comments.store', [$this->company, $this->task]), [
        'body' => 'Heads up @Gina @Dev',
        'internal' => true,
        'mention_ids' => [$this->guest->id, $this->member->id],
    ])->assertSessionHasNoErrors();
    $comment = Comment::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    expect($comment->mentions()->pluck('users.id')->all())->toBe([$this->member->id]);
});
