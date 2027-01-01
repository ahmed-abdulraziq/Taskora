<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Support\PrivateUploads;
use App\Domain\Hiring\Actions\ManageApplication;
use App\Domain\Hiring\Enums\HiringStage;
use App\Domain\Hiring\Models\JobApplication;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Hiring\Queries\HiringPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hiring\HiringRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One person who applied to a job.
 */
class JobApplicationController extends Controller
{
    public function __construct(private CurrentCompany $current, private ManageApplication $manage, private HiringPresenter $present) {}

    public function show(JobOpening $jobOpening, JobApplication $application): JsonResponse
    {
        $this->company();

        return response()->json(['data' => $this->present->application($application)]);
    }

    public function cv(JobOpening $jobOpening, JobApplication $application, PrivateUploads $uploads): StreamedResponse
    {
        $this->company();

        return $uploads->response($application->cv_disk, $application->cv_path, $application->cv_name, $application->cv_mime);
    }

    public function move(Request $request, JobOpening $jobOpening, JobApplication $application): JsonResponse
    {
        $this->company();
        $moved = $this->manage->move($application, $request->user(), HiringStage::from($request->validate(HiringRules::stage())['stage']));

        return response()->json(['data' => $this->present->application($moved)]);
    }

    /**
     * Invites them to the company with the job's title and department.
     */
    public function hire(JobOpening $jobOpening, JobApplication $application): JsonResponse
    {
        $hired = $this->manage->hire($this->company(), $application, $this->current->membership() ?? abort(403));

        return response()->json(['data' => $this->present->application($hired)]);
    }

    public function note(Request $request, JobOpening $jobOpening, JobApplication $application): JsonResponse
    {
        $this->company();
        $this->manage->note($application, $request->user(), $request->validate(HiringRules::note())['body']);

        return response()->json(['data' => $this->present->application($application)], 201);
    }

    public function destroy(JobOpening $jobOpening, JobApplication $application): Response
    {
        $this->company();
        $this->manage->delete($application);

        return response()->noContent();
    }

    private function company(): Company
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('manageHiring', $company);

        return $company;
    }
}
