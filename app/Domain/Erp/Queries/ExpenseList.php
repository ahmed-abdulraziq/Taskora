<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Support\Erp;
use App\Domain\TimeTracking\Support\Approvers;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The expenses a person may see: their own, those of the people who
 * report to them, or everyone's with erp.expenses.
 */
class ExpenseList
{
    public function __construct(private Erp $erp, private Approvers $approvers, private ErpPresenter $present) {}

    /**
     * @param  array{view?: string|null, status?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(User $user, array $filters): LengthAwarePaginator
    {
        $page = $this->visible($user, $filters['view'] ?? 'mine')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->with(['user', 'project:id,company_id,key,name', 'reviewer:id,name'])
            ->orderByDesc('spent_on')->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (Expense $expense) => $this->present->expense($expense, $user));

        return $rows;
    }

    /**
     * How many wait for this person's decision.
     */
    public function waiting(User $user): int
    {
        return $this->erp->reviewsExpenses($user) ? $this->visible($user, 'review')->count() : 0;
    }

    /**
     * @return Builder<Expense>
     */
    private function visible(User $user, string $view): Builder
    {
        $query = Expense::query();

        return match ($view) {
            // Everything the person may see.
            'all' => $this->erp->expenses()
                ? $query
                : $query->whereIn('user_id', [$user->id, ...$this->approvers->reportsOf($user)]),
            // Waiting for them, without their own, which someone else decides.
            'review' => $query->where('status', ExpenseStatus::Submitted->value)
                ->when(! $this->erp->expenses(), fn ($q) => $q->whereIn('user_id', $this->approvers->reportsOf($user)))
                ->when($this->erp->canReviewExpense($user, new Expense(['user_id' => $user->id])) === false, fn ($q) => $q->where(fn ($q) => $q->where('user_id', '!=', $user->id)->orWhereNull('user_id'))),
            default => $query->where('user_id', $user->id),
        };
    }
}
