<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Actions\ManageLead;
use App\Domain\Erp\Enums\LeadStage;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Queries\LeadList;
use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\LeadRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Possible clients, for whoever has erp.sales. Amounts are strings in the
 * company's currency.
 */
class ErpLeadController extends Controller
{
    public function __construct(private CurrentCompany $current, private ManageLead $manage, private LeadList $leads) {}

    public function index(Request $request): JsonResponse
    {
        $this->company();

        return response()->json($this->leads->page($request->validate(LeadRules::filters())));
    }

    public function summary(): JsonResponse
    {
        $this->company();

        return response()->json(['data' => $this->leads->summary()]);
    }

    public function show(Lead $lead): JsonResponse
    {
        $this->company();

        return response()->json(['data' => $this->leads->details($lead)]);
    }

    public function store(Request $request): JsonResponse
    {
        $lead = $this->manage->create($this->company(), $request->user(), $request->validate(LeadRules::lead()));

        return response()->json(['data' => $this->leads->details($lead)], 201);
    }

    public function update(Request $request, Lead $lead): JsonResponse
    {
        $this->company();

        return $this->show($this->manage->update($lead, $request->validate(LeadRules::lead(creating: false))));
    }

    public function destroy(Lead $lead): Response
    {
        $this->company();
        $this->manage->delete($lead);

        return response()->noContent();
    }

    /**
     * Moves it to a stage. Losing one needs a `reason`; winning one makes
     * it a client.
     */
    public function move(Request $request, Lead $lead): JsonResponse
    {
        $this->company();
        $data = $request->validate(LeadRules::stage());

        return $this->show($this->manage->move($lead, LeadStage::from($data['stage']), $request->user(), $data['reason'] ?? null));
    }

    public function storeNote(Request $request, Lead $lead): JsonResponse
    {
        $this->company();
        $note = $this->manage->note($lead, $request->user(), $request->validate(LeadRules::note())['body']);

        return response()->json(['data' => $this->leads->note($note->load('user:id,name'))], 201);
    }

    /**
     * Starts a draft quote for it, making it a client first.
     */
    public function quote(Request $request, Lead $lead, ErpPresenter $present): JsonResponse
    {
        $this->company();

        return response()->json(['data' => $present->documentDetails($this->manage->quote($lead, $request->user()))], 201);
    }

    /**
     * The company, for someone who may sell in it.
     */
    private function company(): Company
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('erpSales', $company);

        return $company;
    }
}
