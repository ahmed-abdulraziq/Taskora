<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Department;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Reports\Notifications\ReportReady;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
| T-507 and T-511: the Reports page. The company works Sunday to Thursday,
| 9:00 to 17:00 (the defaults), so a Sunday-to-Thursday week is 40 hours.
*/

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Africa/Cairo'));
    [$this->owner, $this->company] = memberOf();
    $this->admin = joinCompany(User::factory()->create(['name' => 'Adel Admin']), $this->company, CompanyRole::Admin);
    $this->manager = joinCompany(User::factory()->create(['name' => 'Mona Manager']), $this->company, CompanyRole::Manager);
    $this->designer = joinCompany(User::factory()->create(['name' => 'Dina Designer']), $this->company);
    $this->ux = joinCompany(User::factory()->create(['name' => 'Usama UX']), $this->company);
    $this->developer = joinCompany(User::factory()->create(['name' => 'Dev Developer']), $this->company);
    $this->guest = joinCompany(User::factory()->create(['name' => 'Guest Client']), $this->company, CompanyRole::Guest);
    $this->company->memberships()->update(['joined_at' => '2026-01-01 00:00:00']);

    [$this->design, $this->uxTeam, $this->dev] = inCompany($this->company, function () {
        $design = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Design', 'head_user_id' => $this->manager->id]);
        $ux = Department::query()->create(['company_id' => $this->company->id, 'name' => 'UX', 'parent_id' => $design->id]);
        $dev = Department::query()->create(['company_id' => $this->company->id, 'name' => 'Engineering']);

        return [$design, $ux, $dev];
    });
    $this->company->memberships()->where('user_id', $this->designer->id)->update(['department_id' => $this->design->id, 'job_title' => 'Product designer']);
    $this->company->memberships()->where('user_id', $this->ux->id)->update(['department_id' => $this->uxTeam->id]);
    $this->company->memberships()->where('user_id', $this->developer->id)->update(['department_id' => $this->dev->id]);

    $this->web = makeProject($this->company, $this->owner, ['name' => 'Website', 'key' => 'WEB']);
    $this->mobile = makeProject($this->company, $this->owner, ['name' => 'Mobile app', 'key' => 'APP']);
    $this->billing = makeProject($this->company, $this->owner, ['name' => 'Billing', 'key' => 'BIL']);
    foreach ([$this->designer, $this->developer, $this->guest] as $person) {
        addToProject($this->web, $person);
    }
    addToProject($this->mobile, $this->developer);

    // WEB: one overdue task for the designer, one finished by both, one open for the developer.
    $this->late = makeTask($this->web, $this->owner, ['title' => 'Late', 'due_on' => '2026-12-10', 'assignee_ids' => [$this->designer->id]]);
    $shared = makeTask($this->web, $this->owner, ['title' => 'Shared', 'assignee_ids' => [$this->designer->id, $this->developer->id]]);
    makeTask($this->web, $this->owner, ['title' => 'Open', 'due_on' => '2026-12-30', 'assignee_ids' => [$this->developer->id]]);
    $this->appTask = makeTask($this->mobile, $this->owner, ['title' => 'App work', 'assignee_ids' => [$this->developer->id]]);

    $this->travelTo(Carbon::parse('2026-12-15 12:00', 'Africa/Cairo'));
    finish($shared);
    $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Africa/Cairo'));

    logHours($this->designer, $this->late, '2026-12-14', 6);
    logHours($this->developer, $this->appTask, '2026-12-15', 2, billable: true);
    // Outside the period.
    logHours($this->developer, $this->appTask, '2026-12-01', 5);
});

function finish(Task $task): void
{
    $done = TaskStatus::withoutGlobalScopes()->where('project_id', $task->project_id)->where('category', 'done')->value('id');
    inCompany($task->company, fn () => $task->update(['status_id' => $done]));
}

function logHours(User $user, Task $task, string $day, float $hours, bool $billable = false): void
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

/**
 * @return array<string, mixed>
 */
function reportAs($test, User $user, array $query = []): array
{
    return $test->actingAs($user)
        ->get(route('reports.index', ['company' => $test->company->slug, 'from' => '2026-12-13', 'to' => '2026-12-17', ...$query]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('reports/index'))
        ->viewData('page')['props']['report'];
}

function rowFor(array $rows, string $key, string $value): array
{
    return collect($rows)->first(fn (array $row) => data_get($row, $key) === $value) ?? [];
}

it('shows the whole company to Owners and Admins', function () {
    $report = reportAs($this, $this->admin);
    $h = 3600;

    expect($report['scope']['company'])->toBeTrue()
        ->and($report['summary'])->toMatchArray([
            'seconds' => 8 * $h, 'billable_seconds' => 2 * $h, 'projects' => 3, 'members' => 6,
            'completed' => 1, 'open' => 3, 'overdue' => 1,
            // Six people, five work days of eight hours each.
            'capacity_seconds' => 6 * 40 * $h, 'utilization' => 3,
        ]);

    // Guests are not staff: they have no row.
    expect(array_column(array_column($report['members'], 'user'), 'name'))->not->toContain('Guest Client');

    expect(rowFor($report['members'], 'user.name', 'Dina Designer'))->toMatchArray([
        'job_title' => 'Product designer', 'department' => ['id' => $this->design->id, 'name' => 'Design'],
        'seconds' => 6 * $h, 'capacity_seconds' => 40 * $h, 'utilization' => 15,
        'completed' => 1, 'open' => 1, 'overdue' => 1,
    ])->and(rowFor($report['members'], 'user.name', 'Dev Developer'))->toMatchArray([
        'seconds' => 2 * $h, 'billable_seconds' => 2 * $h, 'utilization' => 5, 'completed' => 1, 'open' => 2, 'overdue' => 0,
    ]);

    expect(rowFor($report['projects'], 'project.key', 'WEB'))->toMatchArray([
        'total' => 3, 'open' => 2, 'overdue' => 1, 'completed' => 1, 'seconds' => 6 * $h, 'progress' => 33,
    ])->and(rowFor($report['projects'], 'project.key', 'APP'))->toMatchArray([
        'open' => 1, 'seconds' => 2 * $h, 'billable_seconds' => 2 * $h,
    ]);

    expect(rowFor($report['departments'], 'department.name', 'Design'))->toMatchArray([
        'members' => 1, 'seconds' => 6 * $h, 'completed' => 1, 'open' => 1, 'overdue' => 1, 'utilization' => 15,
    ])->and(rowFor($report['departments'], 'department.name', 'Engineering'))->toMatchArray([
        'members' => 1, 'seconds' => 2 * $h, 'completed' => 1, 'open' => 2,
    ]);

    $unassigned = collect($report['departments'])->firstWhere('unassigned', true);
    expect($unassigned['members'])->toBe(3)
        ->and(array_column($report['scope']['departments'], 'name'))->toBe(['Design', 'Engineering', 'UX']);
});

it('narrows the company to one department', function () {
    $report = reportAs($this, $this->owner, ['department_id' => $this->dev->id]);

    expect($report['filters']['department_id'])->toBe($this->dev->id)
        ->and(array_column(array_column($report['members'], 'user'), 'name'))->toBe(['Dev Developer'])
        ->and(array_column(array_column($report['projects'], 'project'), 'key'))->toBe(['APP', 'WEB'])
        ->and(array_column(array_column($report['departments'], 'department'), 'name'))->toBe(['Engineering'])
        ->and($report['summary']['seconds'])->toBe(2 * 3600);
});

it('shows Managers only their departments, with the ones under them', function () {
    $report = reportAs($this, $this->manager);

    expect($report['scope']['company'])->toBeFalse()
        ->and(array_column(array_column($report['members'], 'user'), 'name'))->toBe(['Dina Designer', 'Mona Manager', 'Usama UX'])
        ->and(array_column(array_column($report['departments'], 'department'), 'name'))->toBe(['Design', 'UX'])
        // Projects their people work on; the developer's app is not one of them.
        ->and(array_column(array_column($report['projects'], 'project'), 'key'))->toBe(['WEB'])
        ->and($report['summary']['seconds'])->toBe(6 * 3600);

    // Another department can't be picked.
    $other = reportAs($this, $this->manager, ['department_id' => $this->dev->id]);
    expect($other['filters']['department_id'])->toBeNull()
        ->and(array_column(array_column($other['members'], 'user'), 'name'))->not->toContain('Dev Developer');

    $ux = reportAs($this, $this->manager, ['department_id' => $this->uxTeam->id]);
    expect(array_column(array_column($ux['members'], 'user'), 'name'))->toBe(['Usama UX']);
});

it('keeps Members and Guests out', function () {
    foreach ([$this->designer, $this->guest] as $user) {
        $this->actingAs($user)->get(route('reports.index', $this->company))->assertForbidden();
        $this->actingAs($user)->get(route('reports.export', [$this->company, 'format' => 'csv']))->assertForbidden();
    }
});

it('counts working time from the day someone joined, on the company’s work days', function () {
    $this->company->update(['work_week' => [1, 2, 3, 4, 5]]);
    $this->company->memberships()->where('user_id', $this->designer->id)->update(['joined_at' => '2026-12-15 08:00:00']);

    // Monday 14 to Friday 18 December, joined on Tuesday: four days.
    $report = reportAs($this, $this->owner, ['from' => '2026-12-14', 'to' => '2026-12-18']);

    expect(rowFor($report['members'], 'user.name', 'Dina Designer')['capacity_seconds'])->toBe(4 * 8 * 3600)
        ->and(rowFor($report['members'], 'user.name', 'Dev Developer')['capacity_seconds'])->toBe(5 * 8 * 3600);
});

it('downloads one table as CSV in the person’s language', function () {
    $this->admin->forceFill(['locale' => 'ar'])->save();

    $response = $this->actingAs($this->admin)
        ->get(route('reports.export', [$this->company, 'format' => 'csv', 'tab' => 'members', 'from' => '2026-12-13', 'to' => '2026-12-17']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $csv = $response->streamedContent();
    $lines = array_map(fn ($line) => str_getcsv($line, escape: ''), explode("\n", trim(substr($csv, 3))));

    expect(substr($csv, 0, 3))->toBe("\xEF\xBB\xBF")
        ->and($lines[0][0])->toBe('الشخص')
        ->and($response->headers->get('Content-Disposition'))->toContain('members-2026-12-13-2026-12-17.csv');

    $dina = collect($lines)->first(fn ($line) => $line[0] === 'Dina Designer');
    expect($dina)->toBe(['Dina Designer', 'Product designer', 'Design', '6', '0', '40', '15', '1', '1', '1']);
});

it('downloads the whole report as a PDF', function () {
    $response = $this->actingAs($this->owner)
        ->get(route('reports.export', [$this->company, 'format' => 'pdf']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect(substr($response->streamedContent(), 0, 5))->toBe('%PDF-');
});

it('emails a link for a large export, which only the person who asked can open', function () {
    Notification::fake();
    Storage::fake('local');
    config(['taskora.reports.queue_after_rows' => 2]);

    $this->actingAs($this->owner)
        ->get(route('reports.export', [$this->company, 'format' => 'pdf', 'tab' => 'members']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $link = null;
    Notification::assertSentTo($this->owner, ReportReady::class, function (ReportReady $notification) use (&$link) {
        $link = $notification->link;

        return true;
    });

    $this->actingAs($this->owner)->get($link)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    // Another Admin of the same company, with the same link, finds nothing.
    $this->actingAs($this->admin)->get($link)->assertNotFound();
    // The link is signed.
    $this->actingAs($this->owner)->get(preg_replace('/&?signature=[^&]+/', '', $link))->assertForbidden();
});

it('leaves archived projects out', function () {
    inCompany($this->company, fn () => Project::query()->whereKey($this->billing->id)->update(['archived_at' => now()]));

    $report = reportAs($this, $this->owner);

    expect(array_column(array_column($report['projects'], 'project'), 'key'))->toBe(['APP', 'WEB']);
});
