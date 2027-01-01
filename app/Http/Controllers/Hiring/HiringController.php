<?php

namespace App\Http\Controllers\Hiring;

use App\Domain\Companies\Models\Company;
use App\Domain\Hiring\Actions\ManageJobOpening;
use App\Domain\Hiring\Enums\HiringStage;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Hiring\Queries\HiringPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hiring\HiringRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The jobs the company is hiring for, and who applied.
 */
class HiringController extends Controller
{
    public function index(Company $company, HiringPresenter $present): Response
    {
        Gate::authorize('manageHiring', $company);

        return Inertia::render('hiring/index', [
            'jobs' => $present->list($company),
            'options' => $present->options(),
            'page_url' => route('public-jobs.index', ['slug' => $company->slug]),
        ]);
    }

    public function store(Request $request, Company $company, ManageJobOpening $manage): RedirectResponse
    {
        Gate::authorize('manageHiring', $company);
        $job = $manage->create($company, $request->user(), $request->validate(HiringRules::job()));

        return redirect()->route('hiring.show', ['company' => $company, 'jobOpening' => $job->id]);
    }

    public function show(Request $request, Company $company, JobOpening $jobOpening, HiringPresenter $present): Response
    {
        Gate::authorize('manageHiring', $company);
        $stage = $request->validate(HiringRules::filter())['stage'] ?? null;

        return Inertia::render('hiring/show', [
            'job' => $present->job($company, $jobOpening),
            'stage' => $stage,
            'applications' => $present->applications($jobOpening, $stage ? HiringStage::from($stage) : null),
            'options' => $present->options(),
        ]);
    }

    public function update(Request $request, Company $company, JobOpening $jobOpening, ManageJobOpening $manage): RedirectResponse
    {
        Gate::authorize('manageHiring', $company);
        $manage->update($jobOpening, $request->validate(HiringRules::job()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('hiring.saved')]);

        return back();
    }

    public function destroy(Company $company, JobOpening $jobOpening, ManageJobOpening $manage): RedirectResponse
    {
        Gate::authorize('manageHiring', $company);
        $manage->delete($jobOpening);

        return redirect()->route('hiring.index', $company);
    }
}
