<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageExpense;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Queries\ExpenseList;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\ExpenseReceipts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Expenses: a person's own, and the ones they decide on. The receipt is
 * sent as a file with the form (multipart), such as a photo from a phone.
 */
class ErpExpenseController extends Controller
{
    public function __construct(private CurrentCompany $current, private Erp $erp, private ErpPresenter $present) {}

    public function index(Request $request, ExpenseList $list): JsonResponse
    {
        return response()->json($list->page($request->user(), $request->validate(ErpRules::expenseFilters())));
    }

    public function show(Request $request, Expense $expense): JsonResponse
    {
        abort_unless($this->erp->canSeeExpense($request->user(), $expense), 403);

        return $this->answer($request, $expense);
    }

    public function store(Request $request, ManageExpense $manage): JsonResponse
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        $expense = $manage->create($company, $request->user(), $request->validate(ErpRules::expense()), $request->file('receipt'));

        return $this->answer($request, $expense, 201);
    }

    /**
     * POST with _method=PUT when a new receipt comes with it.
     */
    public function update(Request $request, Expense $expense, ManageExpense $manage): JsonResponse
    {
        abort_unless($expense->user_id === $request->user()->id, 403);

        return $this->answer($request, $manage->update($expense, $request->user(), $request->validate(ErpRules::expense()), $request->file('receipt')));
    }

    public function destroy(Request $request, Expense $expense, ManageExpense $manage): Response
    {
        abort_unless($expense->user_id === $request->user()->id, 403);
        $manage->delete($expense);

        return response()->noContent();
    }

    public function approve(Request $request, Expense $expense, ManageExpense $manage): JsonResponse
    {
        abort_unless($this->erp->canReviewExpense($request->user(), $expense), 403);

        return $this->answer($request, $manage->approve($expense, $request->user()));
    }

    public function reject(Request $request, Expense $expense, ManageExpense $manage): JsonResponse
    {
        abort_unless($this->erp->canReviewExpense($request->user(), $expense), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return $this->answer($request, $manage->reject($expense, $request->user(), $data['note']));
    }

    public function reopen(Request $request, Expense $expense, ManageExpense $manage): JsonResponse
    {
        abort_unless($this->erp->expenses() && $this->erp->canReviewExpense($request->user(), $expense), 403);

        return $this->answer($request, $manage->reopen($expense, $request->user()));
    }

    public function reimburse(Request $request, Expense $expense, ManageExpense $manage): JsonResponse
    {
        abort_unless($this->erp->expenses(), 403);

        return $this->answer($request, $manage->reimburse($expense, $request->user()));
    }

    public function receipt(Request $request, Expense $expense, ExpenseReceipts $receipts): StreamedResponse
    {
        abort_unless($this->erp->canSeeExpense($request->user(), $expense), 403);

        return $receipts->response($expense);
    }

    private function answer(Request $request, Expense $expense, int $status = 200): JsonResponse
    {
        $expense->load(['user', 'project:id,company_id,key,name', 'reviewer:id,name']);

        return response()->json(['data' => $this->present->expense($expense, $request->user())], $status);
    }
}
