<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\IssueDocument;
use App\Domain\Erp\Actions\ManageErp;
use App\Domain\Erp\Actions\SaveDocument;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Projects\Models\Project;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Models\User;

/**
 * A company with the ERP on, its Owner, and settings on top.
 *
 * @param  array<string, mixed>  $settings
 * @return array{0: User, 1: Company}
 */
function erpCompany(array $settings = []): array
{
    [$owner, $company] = memberOf();
    inCompany($company, function () use ($company, $owner, $settings) {
        $saved = app(ManageErp::class)->enable($company, $owner);
        $saved->fill(['currency' => 'SAR', ...$settings])->save();
    });

    return [$owner, $company];
}

/**
 * @param  array<string, mixed>  $data
 */
function erpClient(Company $company, string $name = 'Acme', array $data = []): Client
{
    return inCompany($company, fn () => Client::query()->forceCreate(['company_id' => $company->id, 'name' => $name, ...$data]));
}

/**
 * Finished billable time on a project.
 *
 * @param  array<string, mixed>  $data
 */
function erpHours(Project $project, User $user, string $day, float $hours, array $data = []): TimeEntry
{
    $task = $project->tasks()->first() ?? makeTask($project, $user);

    return inCompany($project->company, fn () => TimeEntry::query()->create([
        'user_id' => $user->id, 'project_id' => $project->id, 'task_id' => $task->id, 'spent_on' => $day,
        'duration_seconds' => (int) round($hours * 3600), 'source' => 'manual', 'billable' => true, ...$data,
    ]));
}

function approveWeek(Company $company, User $user, string $weekStart, string $status = 'approved'): Timesheet
{
    return inCompany($company, fn () => Timesheet::query()->create([
        'user_id' => $user->id, 'week_start' => $weekStart, 'status' => $status, 'total_seconds' => 0,
    ]));
}

/**
 * A draft with one line of $amount, or the lines given.
 *
 * @param  array<string, mixed>  $data
 */
function erpDraft(Company $company, User $user, ?Client $client, string $type = 'statement', array $data = []): ErpDocument
{
    return inCompany($company, fn () => app(SaveDocument::class)->create(DocumentType::from($type), $user, [
        'client_id' => $client?->id,
        'lines' => [['description' => 'Work', 'quantity' => 1, 'unit_price' => '1000']],
        ...$data,
    ]));
}

/**
 * @param  array<string, mixed>  $data
 */
function erpIssued(Company $company, User $user, Client $client, string $type = 'statement', array $data = []): ErpDocument
{
    return inCompany($company, fn () => app(IssueDocument::class)->handle($company, erpDraft($company, $user, $client, $type, $data), $user));
}
