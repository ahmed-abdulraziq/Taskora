<?php

namespace App\Domain\Erp\Support;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Models\BilledEntry;
use App\Domain\Erp\Models\DocumentLine;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Models\StockMovement;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\Timesheet;
use Illuminate\Validation\ValidationException;

/**
 * Keeps what the company's money records stand on from being deleted by
 * another part of the app: projects and tasks with billed hours, clients
 * with documents, billed weeks, and the company itself.
 *
 * These hold whether or not the ERP section is on now: turning it off
 * doesn't undo a document a client already has.
 */
class FinancialRecords
{
    /** A company with documents or salaries is deleted only soon after an export. */
    public const EXPORT_DAYS = 7;

    public function assertProjectDeletable(Project $project): void
    {
        $id = $project->id;
        $kept = ErpDocument::withoutGlobalScopes()->where('project_id', $id)->where('status', '!=', DocumentStatus::Draft->value)->exists()
            || DocumentLine::withoutGlobalScopes()->where('project_id', $id)
                ->whereHas('document', fn ($q) => $q->withoutGlobalScopes()->where('status', '!=', DocumentStatus::Draft->value))->exists()
            || BilledEntry::withoutGlobalScopes()->whereHas('timeEntry', fn ($q) => $q->withoutGlobalScopes()->where('project_id', $id))->exists()
            || Expense::withoutGlobalScopes()->where('project_id', $id)->whereIn('status', ExpenseStatus::counted())->exists()
            || StockMovement::withoutGlobalScopes()->where('project_id', $id)->exists();

        if ($kept) {
            throw ValidationException::withMessages(['project' => __('erp.errors.project_has_records')]);
        }
    }

    public function assertTaskDeletable(Task $task): void
    {
        $billed = BilledEntry::withoutGlobalScopes()
            ->whereHas('timeEntry', fn ($q) => $q->withoutGlobalScopes()
                ->whereIn('task_id', Task::withoutGlobalScopes()->where('id', $task->id)->orWhere('parent_id', $task->id)->select('id')))
            ->exists();

        if ($billed) {
            throw ValidationException::withMessages(['task' => __('erp.errors.task_has_billed_time')]);
        }
    }

    public function assertClientDeletable(Client $client): void
    {
        $has = ErpDocument::withoutGlobalScopes()->where('client_id', $client->id)->where('status', '!=', DocumentStatus::Draft->value)->exists();

        if ($has) {
            throw ValidationException::withMessages(['client' => __('erp.errors.client_has_documents')]);
        }
    }

    public function assertWeekReopenable(Timesheet $timesheet): void
    {
        $billed = BilledEntry::withoutGlobalScopes()
            ->whereHas('timeEntry', fn ($q) => $q->withoutGlobalScopes()
                ->where('company_id', $timesheet->company_id)
                ->where('user_id', $timesheet->user_id)
                ->whereDate('spent_on', '>=', $timesheet->week_start->toDateString())
                ->whereDate('spent_on', '<=', $timesheet->week_start->addDays(6)->toDateString()))
            ->exists();

        if ($billed) {
            throw ValidationException::withMessages(['timesheet' => __('erp.errors.week_billed')]);
        }
    }

    public function assertCompanyDeletable(Company $company): void
    {
        $has = ErpDocument::withoutGlobalScopes()->where('company_id', $company->id)->where('status', '!=', DocumentStatus::Draft->value)->exists()
            || Payroll::withoutGlobalScopes()->where('company_id', $company->id)->where('status', '!=', PayrollStatus::Draft->value)->exists()
            || Settlement::withoutGlobalScopes()->where('company_id', $company->id)->where('status', '!=', PayrollStatus::Draft->value)->exists()
            || Purchase::withoutGlobalScopes()->where('company_id', $company->id)->whereNotNull('sequence')->exists()
            || StockMovement::withoutGlobalScopes()->where('company_id', $company->id)->exists();

        if (! $has) {
            return;
        }

        $exported = AuditLog::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('action', 'company.exported')
            ->where('created_at', '>=', now()->subDays(self::EXPORT_DAYS))
            ->exists();

        if (! $exported) {
            throw ValidationException::withMessages(['name' => __('erp.errors.export_first', ['days' => self::EXPORT_DAYS])]);
        }
    }
}
