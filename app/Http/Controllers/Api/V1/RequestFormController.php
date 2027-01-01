<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Intake\Actions\ManageRequestForm;
use App\Domain\Intake\Models\FormEntry;
use App\Domain\Intake\Models\RequestForm;
use App\Domain\Intake\Queries\FormPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Intake\IntakeRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The company's public forms and what came in.
 */
class RequestFormController extends Controller
{
    public function __construct(private CurrentCompany $current, private ManageRequestForm $manage, private FormPresenter $present) {}

    public function index(Request $request): JsonResponse
    {
        $this->company();

        return response()->json(['data' => $this->present->list(), 'options' => $this->present->options($request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $form = $this->manage->create($this->company(), $request->user(), $request->validate(IntakeRules::form()));

        return response()->json(['data' => $this->present->form($form)], 201);
    }

    public function show(RequestForm $requestForm): JsonResponse
    {
        $this->company();

        return response()->json(['data' => $this->present->form($requestForm)]);
    }

    public function update(Request $request, RequestForm $requestForm): JsonResponse
    {
        $this->company();
        $this->manage->update($requestForm, $request->user(), $request->validate(IntakeRules::form()));

        return response()->json(['data' => $this->present->form($requestForm->refresh())]);
    }

    public function destroy(RequestForm $requestForm): Response
    {
        $this->company();
        $this->manage->delete($requestForm);

        return response()->noContent();
    }

    public function entries(Request $request, RequestForm $requestForm): JsonResponse
    {
        $this->company();

        return response()->json($this->present->entries($requestForm, $request->user()));
    }

    public function destroyEntry(RequestForm $requestForm, FormEntry $entry): Response
    {
        $this->company();
        $this->manage->deleteEntry($entry);

        return response()->noContent();
    }

    private function company(): Company
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('manageClients', $company);

        return $company;
    }
}
