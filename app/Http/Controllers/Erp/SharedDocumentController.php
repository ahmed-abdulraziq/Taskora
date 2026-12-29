<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\RespondToQuote;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Support\DocumentPdf;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The client's side of a quote or a statement, from its link: the token
 * is the key, no account needed. A cancelled document's link is closed.
 */
class SharedDocumentController extends Controller
{
    public function __construct(private CurrentCompany $current) {}

    public function show(Request $request, string $token, ErpPresenter $present): Response
    {
        [$document, $company] = $this->resolve($token);

        // The first time someone who isn't from the company opens it.
        if ($document->viewed_at === null && ! ($request->user() && $company->activeMembershipFor($request->user()))) {
            $this->current->runAs($company, fn () => $document->forceFill(['viewed_at' => now()])->saveQuietly());
        }

        return Inertia::render('erp/shared', [
            'token' => $token,
            'company' => ['name' => $company->name, 'logo_url' => $company->logo_url],
            'document' => $this->current->runAs($company, function () use ($document, $present) {
                $document->load(['client', 'lines']);
                $document->setRelation('project', null);

                return [
                    ...array_intersect_key($present->document($document), array_flip([
                        'type', 'status', 'state', 'number', 'title', 'language', 'currency', 'issued_on', 'due_on', 'total', 'paid_total', 'balance',
                    ])),
                    ...$this->withoutIds($present->documentBody($document)),
                ];
            }),
        ]);
    }

    public function respond(Request $request, string $token, RespondToQuote $respond): RedirectResponse
    {
        [$document, $company] = $this->resolve($token);
        $data = $request->validate([
            'accept' => ['required', 'boolean'],
            'name' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $respond->handle($company, $document, (bool) $data['accept'], trim($data['name']), $data['note'] ?? null, $request->ip());

        return back();
    }

    public function pdf(string $token, DocumentPdf $pdf): HttpResponse
    {
        [$document, $company] = $this->resolve($token);

        return DocumentController::pdfResponse(
            $this->current->runAs($company, fn () => $pdf->render($document, $company)),
            DocumentPdf::fileName($document),
        );
    }

    /**
     * @return array{0: ErpDocument, 1: Company}
     */
    private function resolve(string $token): array
    {
        $document = ErpDocument::withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();
        abort_if(! $document, 404);

        // Deleted companies are left out by the query, suspended ones here.
        $company = Company::query()->find($document->company_id);
        abort_if(! $company || $company->suspended_at !== null || $document->status === DocumentStatus::Void, 410);

        return [$document, $company];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function withoutIds(array $body): array
    {
        /** @var list<array<string, mixed>> $lines */
        $lines = $body['lines'];
        $body['lines'] = array_map(fn (array $line) => array_diff_key($line, ['item_id' => true, 'project_id' => true, 'kind' => true]), $lines);

        return $body;
    }
}
