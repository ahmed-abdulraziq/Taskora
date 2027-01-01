<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\BuildStatement;
use App\Domain\Erp\Actions\CopyDocument;
use App\Domain\Erp\Actions\IssueDocument;
use App\Domain\Erp\Actions\RecordPayment;
use App\Domain\Erp\Actions\RepeatStatement;
use App\Domain\Erp\Actions\SaveDocument;
use App\Domain\Erp\Actions\VoidDocument;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpPayment;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Queries\DocumentList;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Queries\UnbilledWork;
use App\Domain\Erp\Support\DocumentPdf;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Erp\DocumentController;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Quotes and statements of dues. A draft can be changed and deleted; an
 * issued one can only be sent, paid, or cancelled.
 */
class ErpDocumentController extends Controller
{
    public function __construct(private CurrentCompany $current, private ErpPresenter $present) {}

    public function index(Request $request, DocumentList $documents): JsonResponse
    {
        $this->company();
        $data = $request->validate(['type' => ['required', Rule::enum(DocumentType::class)], ...ErpRules::documentFilters()]);

        return response()->json($documents->page(DocumentType::from($data['type']), $data));
    }

    public function show(ErpDocument $document): JsonResponse
    {
        $this->company();

        return $this->answer($document);
    }

    public function store(Request $request, SaveDocument $save): JsonResponse
    {
        $this->company();
        $data = $request->validate(['type' => ['required', Rule::enum(DocumentType::class)], ...ErpRules::document()]);

        return $this->answer($save->create(DocumentType::from($data['type']), $request->user(), $data), 201);
    }

    public function update(Request $request, ErpDocument $document, SaveDocument $save): JsonResponse
    {
        $this->company();

        return $this->answer($save->update($document, $request->validate(ErpRules::document())));
    }

    public function destroy(ErpDocument $document, SaveDocument $save): Response
    {
        $this->company();
        $save->delete($document);

        return response()->noContent();
    }

    /**
     * A client's approved hours and expenses that no statement has yet.
     */
    public function unbilled(Request $request, UnbilledWork $work): JsonResponse
    {
        $this->company();
        $found = $work->for(ErpRules::statement($request->validate(ErpRules::unbilled())));

        return response()->json(['data' => [
            ...$found,
            'expenses' => $found['expenses']->map(fn (Expense $expense) => $this->present->expense($expense, $request->user()))->all(),
        ]]);
    }

    public function build(Request $request, BuildStatement $build): JsonResponse
    {
        $this->company();
        $data = $request->validate([...ErpRules::unbilled(), ...ErpRules::build()]);

        return $this->answer($build->handle($request->user(), ErpRules::statement($data)), 201);
    }

    public function issue(Request $request, ErpDocument $document, IssueDocument $issue): JsonResponse
    {
        $company = $this->company();
        $data = $request->validate(['email' => ['nullable', 'email:rfc', 'max:255']]);

        return $this->answer($issue->handle($company, $document, $request->user(), $data['email'] ?? null));
    }

    public function send(Request $request, ErpDocument $document, IssueDocument $issue): Response
    {
        $company = $this->company();
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);
        $issue->send($company, $document, $request->user(), $data['email']);

        return response()->noContent();
    }

    public function void(Request $request, ErpDocument $document, VoidDocument $void): JsonResponse
    {
        $this->company();
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->answer($void->handle($document, $request->user(), $data['reason']));
    }

    /**
     * Statements that repeat, the next one first.
     */
    public function repeats(RepeatStatement $repeat): JsonResponse
    {
        $this->company();

        return response()->json(['data' => $repeat->list()]);
    }

    /**
     * Makes a statement come back: a draft is written on each day, to be
     * looked at and issued.
     */
    public function repeat(Request $request, ErpDocument $document, RepeatStatement $repeat): JsonResponse
    {
        $this->company();
        /** @var array{frequency: string, starts_on: string, ends_on?: string|null, covers?: string|null} $data */
        $data = $request->validate(ErpRules::repeat());
        $repeat->set($document, $request->user(), $data);

        return $this->answer($document->refresh());
    }

    public function stopRepeating(ErpDocument $document, RepeatStatement $repeat): Response
    {
        $this->company();
        $repeat->stop($document);

        return response()->noContent();
    }

    public function copy(Request $request, ErpDocument $document, CopyDocument $copy): JsonResponse
    {
        $this->company();
        $data = $request->validate(['type' => ['nullable', Rule::enum(DocumentType::class)]]);

        return $this->answer($copy->handle($document, $request->user(), isset($data['type']) ? DocumentType::from($data['type']) : null), 201);
    }

    public function pdf(ErpDocument $document, DocumentPdf $pdf): Response
    {
        return DocumentController::pdfResponse($pdf->render($document, $this->company()), DocumentPdf::fileName($document));
    }

    public function storePayment(Request $request, ErpDocument $document, RecordPayment $record): JsonResponse
    {
        $this->company();
        /** @var array{amount: string|int|float, paid_on: string, method: string, reference?: string|null} $data */
        $data = $request->validate(ErpRules::payment());
        $record->handle($document, $request->user(), $data);

        return $this->answer($document->refresh(), 201);
    }

    public function destroyPayment(Request $request, ErpDocument $document, ErpPayment $payment, RecordPayment $record): Response
    {
        $this->company();
        $record->remove($document, $payment, $request->user());

        return response()->noContent();
    }

    private function company(): Company
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('erpSales', $company);

        return $company;
    }

    private function answer(ErpDocument $document, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->present->documentDetails($document)], $status);
    }
}
