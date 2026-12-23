<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageExpense;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Queries\ExpenseList;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\ExpenseReceipts;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Expenses: everyone's own, and the ones a manager or an accountant
 * decides on.
 */
class ExpenseController extends Controller
{
    public function __construct(private Erp $erp) {}

    public function index(Request $request, ExpenseList $list, ProjectAccess $projects): Response
    {
        $user = $request->user();
        $filters = $request->validate(ErpRules::expenseFilters());
        $reviews = $this->erp->reviewsExpenses($user);
        // Without a tab picked, someone who approves sees what waits first.
        $view = $filters['view'] ?? ($reviews && $list->waiting($user) > 0 ? 'review' : 'mine');

        return Inertia::render('erp/expenses', [
            'expenses' => $list->page($user, [...$filters, 'view' => $reviews ? $view : 'mine']),
            'filters' => ['view' => $reviews ? $view : 'mine', 'status' => $filters['status'] ?? null],
            'reviews' => $reviews,
            'waiting' => $list->waiting($user),
            'currency' => $this->erp->settings()->currency,
            'taxRegistered' => $this->erp->settings()->tax_registered,
            'projects' => $projects->visibleProjects($user)->whereNull('archived_at')->orderBy('name')->get(['id', 'company_id', 'client_id', 'key', 'name'])
                ->map(fn (Project $p) => ['id' => $p->id, 'key' => $p->key, 'name' => $p->name, 'client_id' => $p->client_id]),
        ]);
    }

    public function store(Request $request, Company $company, ManageExpense $manage): RedirectResponse
    {
        $data = $request->validate(ErpRules::expense());

        $manage->create($company, $request->user(), $data, $request->file('receipt'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.expense_saved')]);

        return back();
    }

    public function update(Request $request, Company $company, Expense $expense, ManageExpense $manage): RedirectResponse
    {
        $this->authorizeOwn($request, $expense);
        $data = $request->validate(ErpRules::expense());

        $manage->update($expense, $request->user(), $data, $request->file('receipt'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.expense_saved')]);

        return back();
    }

    public function destroy(Request $request, Company $company, Expense $expense, ManageExpense $manage): RedirectResponse
    {
        $this->authorizeOwn($request, $expense);

        $manage->delete($expense);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.expense_deleted')]);

        return back();
    }

    public function approve(Request $request, Company $company, Expense $expense, ManageExpense $manage): RedirectResponse
    {
        abort_unless($this->erp->canReviewExpense($request->user(), $expense), 403);

        $manage->approve($expense, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.expense_approved')]);

        return back();
    }

    public function reject(Request $request, Company $company, Expense $expense, ManageExpense $manage): RedirectResponse
    {
        abort_unless($this->erp->canReviewExpense($request->user(), $expense), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        $manage->reject($expense, $request->user(), $data['note']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.expense_rejected')]);

        return back();
    }

    public function reopen(Request $request, Company $company, Expense $expense, ManageExpense $manage): RedirectResponse
    {
        abort_unless($this->erp->expenses() && $this->erp->canReviewExpense($request->user(), $expense), 403);

        $manage->reopen($expense, $request->user());

        return back();
    }

    public function reimburse(Request $request, Company $company, Expense $expense, ManageExpense $manage): RedirectResponse
    {
        abort_unless($this->erp->expenses(), 403);

        $manage->reimburse($expense, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.expense_reimbursed')]);

        return back();
    }

    public function receipt(Request $request, Company $company, Expense $expense, ExpenseReceipts $receipts): StreamedResponse
    {
        abort_unless($this->erp->canSeeExpense($request->user(), $expense), 403);

        return $receipts->response($expense);
    }

    private function authorizeOwn(Request $request, Expense $expense): void
    {
        abort_unless($expense->user_id === $request->user()->id, 403);
    }
}
