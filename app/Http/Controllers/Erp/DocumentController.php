<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\BuildStatement;
use App\Domain\Erp\Actions\CopyDocument;
use App\Domain\Erp\Actions\IssueDocument;
use App\Domain\Erp\Actions\RecordPayment;
use App\Domain\Erp\Actions\RepeatStatement;
use App\Domain\Erp\Actions\SaveDocument;
use App\Domain\Erp\Actions\VoidDocument;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpPayment;
use App\Domain\Erp\Queries\DocumentList;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Queries\UnbilledWork;
use App\Domain\Erp\Support\DocumentPdf;
use App\Domain\Erp\Support\Erp;
use App\Domain\Projects\Models\Project;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\ErpRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quotes and statements of dues: the lists, the editor, and what happens
 * to a document after it.
 */
class DocumentController extends Controller
{
    public function quotes(Request $request, Company $company, DocumentList $documents): Response
    {
        return $this->index($request, $company, $documents, DocumentType::Quote);
    }

    public function statements(Request $request, Company $company, DocumentList $documents): Response
    {
        return $this->index($request, $company, $documents, DocumentType::Statement);
    }

    public function create(Request $request, Company $company, Erp $erp, ErpPresenter $present): Response
    {
        Gate::authorize('erpSales', $company);
        $input = $request->validate(['type' => ['required', Rule::enum(DocumentType::class)], 'client_id' => ['nullable', 'integer']]);

        return Inertia::render('erp/documents/edit', [
            'type' => $input['type'],
            'document' => null,
            'clientId' => isset($input['client_id']) ? (int) $input['client_id'] : null,
            ...$this->editorProps($company, $erp, $present),
        ]);
    }

    public function store(Request $request, Company $company, SaveDocument $save): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $data = $request->validate(['type' => ['required', Rule::enum(DocumentType::class)], ...ErpRules::document()]);

        $document = $save->create(DocumentType::from($data['type']), $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.draft_saved')]);

        return to_route('erp.documents.show', [$company, $document]);
    }

    /**
     * Picking the approved hours and expenses that go on a statement.
     */
    public function builder(Request $request, Company $company, UnbilledWork $work, ErpPresenter $present, Erp $erp, CompanyCalendar $calendar): Response
    {
        Gate::authorize('erpSales', $company);
        $input = $request->validate(ErpRules::unbilled(required: false));
        $filters = [
            'client_id' => isset($input['client_id']) ? (int) $input['client_id'] : null,
            'project_id' => isset($input['project_id']) ? (int) $input['project_id'] : null,
            'from' => $input['from'] ?? null,
            'to' => $input['to'] ?? $calendar->today()->toDateString(),
            'group_by' => $input['group_by'] ?? 'project',
        ];
        $found = $filters['client_id'] !== null ? $work->for($filters) : null;

        return Inertia::render('erp/documents/from-hours', [
            'filters' => $filters,
            'clients' => $this->clients(),
            'projects' => $this->projects(),
            'currency' => $erp->settings($company)->currency,
            'work' => $found ? [
                ...$found,
                'groups' => array_map(fn (array $group) => array_diff_key($group, ['entry_ids' => true]), $found['groups']),
                'expenses' => $found['expenses']->map(fn ($expense) => $present->expense($expense, $request->user()))->all(),
            ] : null,
        ]);
    }

    public function build(Request $request, Company $company, BuildStatement $build): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $data = $request->validate([...ErpRules::unbilled(), ...ErpRules::build()]);

        $document = $build->handle($request->user(), ErpRules::statement($data));

        return to_route('erp.documents.show', [$company, $document]);
    }

    public function show(Company $company, ErpDocument $document, ErpPresenter $present): Response
    {
        Gate::authorize('erpSales', $company);

        return Inertia::render('erp/documents/show', [
            'document' => $present->documentDetails($document),
        ]);
    }

    public function edit(Company $company, ErpDocument $document, ErpPresenter $present, Erp $erp): Response|RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        if (! $document->isDraft()) {
            return to_route('erp.documents.show', [$company, $document]);
        }

        return Inertia::render('erp/documents/edit', [
            'type' => $document->type->value,
            'document' => $present->documentDetails($document),
            'clientId' => $document->client_id,
            ...$this->editorProps($company, $erp, $present),
        ]);
    }

    public function update(Request $request, Company $company, ErpDocument $document, SaveDocument $save): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $save->update($document, $request->validate(ErpRules::document()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.draft_saved')]);

        return to_route('erp.documents.show', [$company, $document]);
    }

    public function destroy(Company $company, ErpDocument $document, SaveDocument $save): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $save->delete($document);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.draft_deleted')]);

        return to_route($document->isQuote() ? 'erp.quotes.index' : 'erp.statements.index', $company);
    }

    public function issue(Request $request, Company $company, ErpDocument $document, IssueDocument $issue): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $data = $request->validate(['email' => ['nullable', 'email:rfc', 'max:255']]);

        $issued = $issue->handle($company, $document, $request->user(), $data['email'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.issued', ['number' => $issued->number])]);

        return back();
    }

    public function send(Request $request, Company $company, ErpDocument $document, IssueDocument $issue): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);

        $issue->send($company, $document, $request->user(), $data['email']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.sent', ['email' => $data['email']])]);

        return back();
    }

    public function void(Request $request, Company $company, ErpDocument $document, VoidDocument $void): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $void->handle($document, $request->user(), $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.voided', ['number' => $document->number])]);

        return back();
    }

    public function copy(Request $request, Company $company, ErpDocument $document, CopyDocument $copy): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $data = $request->validate(['type' => ['nullable', Rule::enum(DocumentType::class)]]);

        $draft = $copy->handle($document, $request->user(), isset($data['type']) ? DocumentType::from($data['type']) : null);

        return to_route('erp.documents.edit', [$company, $draft]);
    }

    public function repeat(Request $request, Company $company, ErpDocument $document, RepeatStatement $repeat): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        /** @var array{frequency: string, starts_on: string, ends_on?: string|null, covers?: string|null} $data */
        $data = $request->validate(ErpRules::repeat());

        $repeat->set($document, $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.repeat_saved')]);

        return back();
    }

    public function stopRepeating(Company $company, ErpDocument $document, RepeatStatement $repeat): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $repeat->stop($document);

        return back();
    }

    public function pdf(Company $company, ErpDocument $document, DocumentPdf $pdf): HttpResponse
    {
        Gate::authorize('erpSales', $company);

        return self::pdfResponse($pdf->render($document, $company), DocumentPdf::fileName($document));
    }

    public function storePayment(Request $request, Company $company, ErpDocument $document, RecordPayment $record): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        /** @var array{amount: string|int|float, paid_on: string, method: string, reference?: string|null} $data */
        $data = $request->validate(ErpRules::payment());

        $record->handle($document, $request->user(), $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.payment_saved')]);

        return back();
    }

    public function destroyPayment(Request $request, Company $company, ErpDocument $document, ErpPayment $payment, RecordPayment $record): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        $record->remove($document, $payment, $request->user());

        return back();
    }

    public static function pdfResponse(string $bytes, string $name): HttpResponse
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function index(Request $request, Company $company, DocumentList $documents, DocumentType $type): Response
    {
        Gate::authorize('erpSales', $company);
        $filters = $request->validate(ErpRules::documentFilters());

        return Inertia::render('erp/documents/index', [
            'type' => $type->value,
            'documents' => $documents->page($type, $filters),
            'filters' => (object) $filters,
            'clients' => $this->clients(),
            'repeats' => $type === DocumentType::Statement ? app(RepeatStatement::class)->list() : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function editorProps(Company $company, Erp $erp, ErpPresenter $present): array
    {
        return [
            'clients' => $this->clients(),
            'projects' => $this->projects(),
            'items' => CatalogItem::query()->whereNull('archived_at')->orderBy('name')->get()->map(fn (CatalogItem $item) => $present->item($item)),
            'settings' => $present->settings($erp->settings($company)),
        ];
    }

    /**
     * @return list<array{id: int, name: string, contact_email: string|null}>
     */
    private function clients(): array
    {
        return array_values(Client::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'company_id', 'name', 'contact_email'])
            ->map(fn (Client $c) => ['id' => $c->id, 'name' => $c->name, 'contact_email' => $c->contact_email])->all());
    }

    /**
     * @return list<array{id: int, key: string, name: string, client_id: int|null}>
     */
    private function projects(): array
    {
        return array_values(Project::query()->orderBy('name')->get(['id', 'company_id', 'client_id', 'key', 'name'])
            ->map(fn (Project $p) => ['id' => $p->id, 'key' => $p->key, 'name' => $p->name, 'client_id' => $p->client_id])->all());
    }
}
