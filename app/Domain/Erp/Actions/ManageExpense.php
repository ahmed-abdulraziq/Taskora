<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Notifications\ExpenseReviewed;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\ExpenseReceipts;
use App\Domain\Erp\Support\Money;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * An expense's life: added by whoever paid, approved or sent back by
 * someone else, then paid back. Its person can change it until it's
 * approved.
 */
class ManageExpense
{
    public function __construct(private Erp $erp, private ExpenseReceipts $receipts, private ProjectAccess $projects) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, User $user, array $data, ?UploadedFile $receipt = null): Expense
    {
        $expense = new Expense([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'currency' => $this->erp->settings()->currency,
        ]);

        return $this->write($expense, $user, $data, $receipt);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Expense $expense, User $user, array $data, ?UploadedFile $receipt = null): Expense
    {
        $this->assertOpen($expense);
        $this->erp->assertPeriodOpen($expense->spent_on, 'spent_on');

        return $this->write($expense, $user, $data, $receipt);
    }

    public function delete(Expense $expense): void
    {
        $this->assertOpen($expense);
        $this->erp->assertPeriodOpen($expense->spent_on, 'expense');
        $expense->delete();
        $this->receipts->forget($expense->receipt_disk, $expense->receipt_path);
    }

    public function approve(Expense $expense, User $reviewer): Expense
    {
        $this->decide($expense, $reviewer, ExpenseStatus::Approved, null);
        AuditLog::record($reviewer, 'erp.expense_approved', $expense, $this->details($expense));

        return $expense;
    }

    public function reject(Expense $expense, User $reviewer, string $note): Expense
    {
        $this->decide($expense, $reviewer, ExpenseStatus::Rejected, $note);

        if ($expense->user && $expense->user_id !== $reviewer->id) {
            $company = $expense->company()->firstOrFail();
            $expense->user->notify((new ExpenseReviewed($expense, $reviewer->name, $company->slug))->locale($expense->user->locale ?? $company->locale));
        }

        return $expense;
    }

    /**
     * Takes an approval back, so the expense can be corrected.
     */
    public function reopen(Expense $expense, User $reviewer): Expense
    {
        return DB::transaction(function () use ($expense, $reviewer) {
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->id);

            if (! $expense->status->counts()) {
                throw ValidationException::withMessages(['expense' => __('erp.errors.expense_not_approved')]);
            }

            if ($expense->line_id !== null) {
                throw ValidationException::withMessages(['expense' => __('erp.errors.expense_billed')]);
            }

            $this->erp->assertPeriodOpen($expense->spent_on, 'expense');
            $expense->forceFill([
                'status' => ExpenseStatus::Submitted, 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null, 'reimbursed_at' => null,
            ])->save();
            AuditLog::record($reviewer, 'erp.expense_reopened', $expense, $this->details($expense));

            return $expense;
        });
    }

    public function reimburse(Expense $expense, User $actor): Expense
    {
        if ($expense->status !== ExpenseStatus::Approved || ! $expense->reimbursable) {
            throw ValidationException::withMessages(['expense' => __('erp.errors.not_reimbursable')]);
        }

        $expense->forceFill(['status' => ExpenseStatus::Reimbursed, 'reimbursed_at' => now()])->save();
        AuditLog::record($actor, 'erp.expense_reimbursed', $expense, $this->details($expense));

        return $expense;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function write(Expense $expense, User $user, array $data, ?UploadedFile $receipt): Expense
    {
        $this->erp->assertPeriodOpen((string) $data['spent_on'], 'spent_on');
        $projectId = $data['project_id'] ?? null;

        if ($projectId !== null) {
            $project = Project::query()->whereKey($projectId)->first();

            if (! $project || ! $this->projects->canView($user, $project)) {
                throw ValidationException::withMessages(['project_id' => __('erp.errors.unknown_target')]);
            }
        }

        $amount = Money::round($data['amount']);
        $tax = Money::round($data['tax_amount'] ?? 0);

        if (Money::compare($tax, $amount) > 0) {
            throw ValidationException::withMessages(['tax_amount' => __('erp.errors.tax_over_amount')]);
        }

        $expense->fill([
            'project_id' => $projectId,
            'category' => $data['category'],
            'vendor' => $data['vendor'] ?? null,
            'description' => $data['description'] ?? null,
            'amount' => $amount,
            'tax_amount' => $tax,
            'spent_on' => $data['spent_on'],
            // Only a project has a client to charge.
            'billable' => $projectId !== null && ($data['billable'] ?? false),
            'reimbursable' => $data['reimbursable'] ?? true,
        ]);
        // Changing one that was sent back sends it in again.
        $expense->status = ExpenseStatus::Submitted;
        $expense->forceFill(['reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null]);
        $old = $receipt ? $this->receipts->attach($expense, $receipt) : null;

        try {
            $expense->save();
        } catch (Throwable $e) {
            if ($receipt) {
                $this->receipts->forget($expense->receipt_disk, $expense->receipt_path);
            }

            throw $e;
        }

        if ($old) {
            $this->receipts->forget($old['disk'], $old['path']);
        }

        return $expense;
    }

    private function decide(Expense $expense, User $reviewer, ExpenseStatus $status, ?string $note): void
    {
        DB::transaction(function () use ($expense, $reviewer, $status, $note) {
            $current = Expense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($current->status !== ExpenseStatus::Submitted) {
                throw ValidationException::withMessages(['expense' => __('erp.errors.expense_decided')]);
            }

            $this->erp->assertPeriodOpen($current->spent_on, 'expense');
            $expense->forceFill([
                'status' => $status, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note,
            ])->save();
        });
    }

    private function assertOpen(Expense $expense): void
    {
        if ($expense->status->counts()) {
            throw ValidationException::withMessages(['expense' => __('erp.errors.expense_final')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Expense $expense): array
    {
        return ['amount' => $expense->amount, 'currency' => $expense->currency, 'user_id' => $expense->user_id];
    }
}
