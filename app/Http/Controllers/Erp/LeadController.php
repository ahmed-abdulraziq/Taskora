<?php

namespace App\Http\Controllers\Erp;

use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageLead;
use App\Domain\Erp\Enums\LeadStage;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Queries\LeadList;
use App\Domain\Erp\Support\Erp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\LeadRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Possible clients: the board, and each one's own page.
 */
class LeadController extends Controller
{
    public function __construct(private ManageLead $manage, private LeadList $leads, private Erp $erp) {}

    public function index(Request $request, Company $company): Response
    {
        Gate::authorize('erpSales', $company);
        $filters = $request->validate(LeadRules::filters());

        return Inertia::render('erp/leads/index', [
            ...$this->leads->board($filters),
            'summary' => $this->leads->summary(),
            'filters' => ['q' => $filters['q'] ?? '', 'owner_id' => isset($filters['owner_id']) ? (int) $filters['owner_id'] : null],
            ...$this->formProps($company),
        ]);
    }

    public function show(Company $company, Lead $lead): Response
    {
        Gate::authorize('erpSales', $company);

        return Inertia::render('erp/leads/show', ['lead' => $this->leads->details($lead), ...$this->formProps($company)]);
    }

    public function store(Request $request, Company $company): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $this->manage->create($company, $request->user(), $request->validate(LeadRules::lead()));

        return $this->done('saved');
    }

    public function update(Request $request, Company $company, Lead $lead): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $this->manage->update($lead, $request->validate(LeadRules::lead(creating: false)));

        return $this->done('saved');
    }

    public function destroy(Company $company, Lead $lead): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $this->manage->delete($lead);
        $this->done('deleted');

        return to_route('erp.leads.index', $company);
    }

    public function move(Request $request, Company $company, Lead $lead): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $data = $request->validate(LeadRules::stage());
        $stage = LeadStage::from($data['stage']);
        $this->manage->move($lead, $stage, $request->user(), $data['reason'] ?? null);

        return $stage === LeadStage::Won ? $this->done('won') : back();
    }

    public function storeNote(Request $request, Company $company, Lead $lead): RedirectResponse
    {
        Gate::authorize('erpSales', $company);
        $this->manage->note($lead, $request->user(), $request->validate(LeadRules::note())['body']);

        return back();
    }

    public function quote(Request $request, Company $company, Lead $lead): RedirectResponse
    {
        Gate::authorize('erpSales', $company);

        return to_route('erp.documents.edit', [$company, $this->manage->quote($lead, $request->user())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(Company $company): array
    {
        return [
            'currency' => $this->erp->settings($company)->currency,
            'people' => $this->erp->sellers()->map->only(['id', 'name'])->values(),
        ];
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('erp.leads.'.$message)]);

        return back();
    }
}
