<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Erp\Models\BilledEntry;
use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Support\RateBook;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Enums\TimesheetStatus;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/ErpHelpers.php';

/*
| Rates, a statement out of approved hours, never billing an hour twice,
| and keeping billed records from being deleted.
*/

it('bills an hour at the project’s rate, then the client’s, the person’s, the default', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    $project = makeProject($company, $owner, ['client_id' => $client->id]);
    $this->actingAs($owner);
    $rate = fn () => inCompany($company, fn () => (new RateBook)->billRate($project->id, $client->id, $owner->id));

    expect($rate())->toBeNull();

    foreach ([['default', null, '100'], ['person', $owner->id, '200'], ['client', $client->id, '300'], ['project', $project->id, '400']] as [$target, $id, $amount]) {
        $this->post(route('erp.rates.store', $company), ['target' => $target, 'target_id' => $id, 'hourly_rate' => $amount])->assertSessionHasNoErrors();
        expect($rate())->toBe($amount.'.00');
    }

    // The same target again replaces its rate.
    $this->post(route('erp.rates.store', $company), ['target' => 'default', 'hourly_rate' => '150']);
    expect(BillRate::query()->count())->toBe(4);
    $this->post(route('erp.rates.store', $company), ['target' => 'project', 'target_id' => 9999, 'hourly_rate' => '1'])->assertSessionHasErrors('target_id');
});

it('builds a statement from approved, billable, unbilled hours only', function () {
    [$owner, $company] = erpCompany(['tax_registered' => true, 'tax_rate' => '15']);
    $client = erpClient($company);
    $project = makeProject($company, $owner, ['client_id' => $client->id]);
    $elsewhere = makeProject($company, $owner, ['key' => 'OTH', 'name' => 'Other']);
    inCompany($company, fn () => BillRate::query()->create(['hourly_rate' => '200']));
    erpHours($project, $owner, '2026-10-05', 2);
    erpHours($project, $owner, '2026-10-06', 1.5);
    erpHours($project, $owner, '2026-10-06', 4, ['billable' => false]);
    erpHours($elsewhere, $owner, '2026-10-06', 3);
    erpHours($project, $owner, '2026-10-13', 5); // its week isn't approved
    approveWeek($company, $owner, '2026-10-04');
    approveWeek($company, $owner, '2026-10-11', 'submitted');
    $this->actingAs($owner);
    $period = ['client_id' => $client->id, 'from' => '2026-10-01', 'to' => '2026-10-31'];

    $this->get(route('erp.statements.builder', [$company, ...$period]))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('work.groups', 1)
        ->where('work.groups.0.hours', '3.50')
        ->where('work.amount', '700.00')
        ->where('work.waiting_seconds', 5 * 3600)
        ->missing('work.groups.0.entry_ids'));

    $this->post(route('erp.statements.build', $company), $period)->assertSessionHasNoErrors();
    $statement = ErpDocument::query()->firstOrFail();
    expect($statement)->net_total->toBe('700.00')->tax_total->toBe('105.00')->total->toBe('805.00')
        ->and(BilledEntry::query()->count())->toBe(2);

    // Claimed from the draft on.
    $this->post(route('erp.statements.build', $company), $period)->assertSessionHasErrors('client_id');

    // Its hours can't be made up, but the price can change.
    $line = $statement->lines()->firstOrFail();
    $this->put(route('erp.documents.update', [$company, $statement]), ['lines' => [['id' => $line->id, 'description' => 'October', 'quantity' => 99, 'unit_price' => '100']]])->assertSessionHasNoErrors();
    expect($statement->refresh()->net_total)->toBe('350.00');
    $other = erpClient($company, 'Two');
    $this->put(route('erp.documents.update', [$company, $statement]), ['client_id' => $other->id])->assertSessionHasErrors('client_id');

    // Deleting the draft frees them.
    $this->delete(route('erp.documents.destroy', [$company, $statement]))->assertSessionHasNoErrors();
    expect(BilledEntry::query()->count())->toBe(0);
});

it('groups hours by project, person or task, and never mixes two rates', function () {
    [$owner, $company] = erpCompany();
    [$member] = memberOf($company);
    $client = erpClient($company);
    $project = makeProject($company, $owner, ['client_id' => $client->id]);
    inCompany($company, function () use ($owner, $member) {
        BillRate::query()->create(['user_id' => $owner->id, 'hourly_rate' => '300']);
        BillRate::query()->create(['user_id' => $member->id, 'hourly_rate' => '100']);
    });
    erpHours($project, $owner, '2026-10-05', 1);
    erpHours($project, $member, '2026-10-05', 1);
    approveWeek($company, $owner, '2026-10-04');
    approveWeek($company, $member, '2026-10-04');

    foreach (['project', 'person', 'task'] as $group) {
        $this->actingAs($owner)->get(route('erp.statements.builder', [$company, 'client_id' => $client->id, 'to' => '2026-10-31', 'group_by' => $group]))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('work.groups', 2)->where('work.amount', '400.00'));
    }
});

it('puts approved billable expenses on the statement at their cost before tax', function () {
    [$owner, $company] = erpCompany(['tax_registered' => true, 'tax_rate' => '15']);
    $client = erpClient($company);
    $project = makeProject($company, $owner, ['client_id' => $client->id]);
    $make = fn (array $data) => inCompany($company, fn () => Expense::query()->create([
        'user_id' => $owner->id, 'project_id' => $project->id, 'category' => 'travel', 'currency' => 'SAR', 'amount' => '115', 'tax_amount' => '15',
        'spent_on' => '2026-10-05', 'status' => 'approved', 'billable' => true, ...$data,
    ]));
    $billed = $make([]);
    $make(['status' => 'submitted']);
    $make(['billable' => false]);

    $this->actingAs($owner)->post(route('erp.statements.build', $company), ['client_id' => $client->id, 'to' => '2026-10-31', 'include_expenses' => false])->assertSessionHasErrors('client_id');
    $this->post(route('erp.statements.build', $company), ['client_id' => $client->id, 'to' => '2026-10-31'])->assertSessionHasNoErrors();
    $statement = ErpDocument::query()->firstOrFail();
    expect($statement)->net_total->toBe('100.00')->total->toBe('115.00')
        ->and($billed->refresh()->line_id)->toBe($statement->lines()->value('id'));
    $this->post(route('erp.expenses.reopen', [$company, $billed]))->assertSessionHasErrors('expense');

    $this->delete(route('erp.documents.destroy', [$company, $statement]));
    expect($billed->refresh()->line_id)->toBeNull();
});

it('frees hours when a statement is cancelled, and keeps the statement', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    $project = makeProject($company, $owner, ['client_id' => $client->id]);
    erpHours($project, $owner, '2026-10-05', 2);
    $week = approveWeek($company, $owner, '2026-10-04');
    $this->actingAs($owner);
    $build = fn () => $this->post(route('erp.statements.build', $company), ['client_id' => $client->id, 'to' => '2026-10-31']);
    $build()->assertSessionHasNoErrors();
    $first = ErpDocument::query()->firstOrFail();
    $this->post(route('erp.documents.issue', [$company, $first]))->assertSessionHasNoErrors();

    // Billed hours hold their week closed.
    $this->post(route('timesheets.reopen', [$company, $week]))->assertSessionHasErrors('timesheet');

    $this->post(route('erp.documents.void', [$company, $first]), ['reason' => 'Wrong client'])->assertSessionHasNoErrors();
    expect($first->refresh())->status->value->toBe('void')->number->toBe('ST-00001')->void_reason->toBe('Wrong client');
    $build()->assertSessionHasNoErrors();
    $this->delete(route('erp.documents.destroy', [$company, ErpDocument::query()->latest('id')->firstOrFail()]));
    $this->post(route('timesheets.reopen', [$company, $week]))->assertSessionHasNoErrors();
    expect($week->refresh()->status)->toBe(TimesheetStatus::Draft);
});

it('keeps projects, tasks and clients with money records from being deleted', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    $project = makeProject($company, $owner, ['client_id' => $client->id]);
    $free = makeProject($company, $owner, ['key' => 'FRE', 'name' => 'Free']);
    $entry = erpHours($project, $owner, '2026-10-05', 2);
    approveWeek($company, $owner, '2026-10-04');
    $this->actingAs($owner)->post(route('erp.statements.build', $company), ['client_id' => $client->id, 'to' => '2026-10-31']);

    $this->delete(route('tasks.destroy', [$company, $entry->task_id]))->assertSessionHasErrors('task');
    $this->delete(route('projects.destroy', [$company, $project]))->assertSessionHasErrors('project');
    $this->post(route('erp.documents.issue', [$company, ErpDocument::query()->firstOrFail()]));
    $this->delete(route('clients.destroy', [$company, $client]))->assertSessionHasErrors('client');
    // Turning the section off changes nothing about it.
    $this->post(route('erp.disable', $company));
    $this->delete(route('projects.destroy', [$company, $project]))->assertSessionHasErrors('project');
    $this->delete(route('projects.destroy', [$company, $free]))->assertSessionHasNoErrors();

    expect(Project::query()->count())->toBe(1)->and(Task::query()->count())->toBe(1)->and(Client::query()->count())->toBe(1);
});

it('asks for an export before a company with issued documents is deleted', function () {
    [$owner, $company] = erpCompany();
    erpIssued($company, $owner, erpClient($company));
    $this->actingAs($owner);
    $delete = fn () => $this->delete(route('company.destroy', $company), ['name' => $company->name, 'password' => 'password']);

    $delete()->assertSessionHasErrors('name');
    expect($company->refresh()->trashed())->toBeFalse();
    inCompany($company, fn () => AuditLog::record($owner, 'company.exported'));
    $delete()->assertSessionHasNoErrors();
    expect($company->refresh()->trashed())->toBeTrue();
});
