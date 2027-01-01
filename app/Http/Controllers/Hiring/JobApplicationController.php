<?php

namespace App\Http\Controllers\Hiring;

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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One person who applied: their CV, their stage and what was said.
 */
class JobApplicationController extends Controller
{
    public function show(Company $company, JobOpening $jobOpening, JobApplication $application, HiringPresenter $present): Response
    {
        Gate::authorize('manageHiring', $company);

        return Inertia::render('hiring/application', ['application' => $present->application($application)]);
    }

    public function cv(Company $company, JobOpening $jobOpening, JobApplication $application, PrivateUploads $uploads): StreamedResponse
    {
        Gate::authorize('manageHiring', $company);

        return $uploads->response($application->cv_disk, $application->cv_path, $application->cv_name, $application->cv_mime);
    }

    public function move(Request $request, Company $company, JobOpening $jobOpening, JobApplication $application, ManageApplication $manage): RedirectResponse
    {
        Gate::authorize('manageHiring', $company);
        $manage->move($application, $request->user(), HiringStage::from($request->validate(HiringRules::stage())['stage']));

        return back();
    }

    public function hire(Company $company, JobOpening $jobOpening, JobApplication $application, ManageApplication $manage, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('manageHiring', $company);
        $hired = $manage->hire($company, $application, $current->membership() ?? abort(403));
        Inertia::flash('toast', ['type' => 'success', 'message' => __($hired->invitation_id ? 'hiring.hired' : 'hiring.hired_member', ['name' => $hired->name])]);

        return back();
    }

    public function note(Request $request, Company $company, JobOpening $jobOpening, JobApplication $application, ManageApplication $manage): RedirectResponse
    {
        Gate::authorize('manageHiring', $company);
        $manage->note($application, $request->user(), $request->validate(HiringRules::note())['body']);

        return back();
    }

    public function destroy(Company $company, JobOpening $jobOpening, JobApplication $application, ManageApplication $manage): RedirectResponse
    {
        Gate::authorize('manageHiring', $company);
        $manage->delete($application);

        return redirect()->route('hiring.show', ['company' => $company, 'jobOpening' => $jobOpening->id]);
    }
}
