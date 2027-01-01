<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Hiring\Actions\ManageJobOpening;
use App\Domain\Hiring\Enums\HiringStage;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Hiring\Queries\HiringPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hiring\HiringRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The jobs the company is hiring for.
 */
class HiringController extends Controller
{
    public function __construct(private CurrentCompany $current, private ManageJobOpening $manage, private HiringPresenter $present) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->present->list($this->company()), 'options' => $this->present->options()]);
    }

    public function store(Request $request): JsonResponse
    {
        $company = $this->company();
        $job = $this->manage->create($company, $request->user(), $request->validate(HiringRules::job()));

        return response()->json(['data' => $this->present->job($company, $job)], 201);
    }

    public function show(JobOpening $jobOpening): JsonResponse
    {
        return response()->json(['data' => $this->present->job($this->company(), $jobOpening)]);
    }

    public function update(Request $request, JobOpening $jobOpening): JsonResponse
    {
        $company = $this->company();
        $this->manage->update($jobOpening, $request->validate(HiringRules::job()));

        return response()->json(['data' => $this->present->job($company, $jobOpening->refresh())]);
    }

    public function destroy(JobOpening $jobOpening): Response
    {
        $this->company();
        $this->manage->delete($jobOpening);

        return response()->noContent();
    }

    /**
     * Who applied, newest first; `stage` keeps one stage.
     */
    public function applications(Request $request, JobOpening $jobOpening): JsonResponse
    {
        $this->company();
        $stage = $request->validate(HiringRules::filter())['stage'] ?? null;

        return response()->json($this->present->applications($jobOpening, $stage ? HiringStage::from($stage) : null));
    }

    private function company(): Company
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('manageHiring', $company);

        return $company;
    }
}
