<?php

namespace App\Http\Controllers\Hiring;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Hiring\Actions\ApplyToJob;
use App\Domain\Hiring\Models\JobOpening;
use App\Domain\Hiring\Queries\HiringPresenter;
use App\Domain\Hiring\Support\Hiring;
use App\Domain\Intake\Support\Questions;
use App\Domain\Shared\Support\SpamGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hiring\HiringRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A company's jobs, for anyone, and applying to one without an account.
 */
class PublicJobsController extends Controller
{
    public function __construct(private CurrentCompany $current, private HiringPresenter $present, private Hiring $hiring) {}

    public function index(string $slug): Response
    {
        $company = $this->company($slug);

        return Inertia::render('hiring/public', [
            'slug' => $company->slug,
            'company' => ['name' => $company->name, 'logo_url' => $company->logo_url],
            'jobs' => $this->current->runAs($company, fn () => $this->present->publicList()),
        ]);
    }

    public function show(string $slug, int $job): Response
    {
        $company = $this->company($slug);
        $found = $this->job($company, $job);

        return Inertia::render('hiring/apply', [
            'slug' => $company->slug,
            'company' => ['name' => $company->name, 'logo_url' => $company->logo_url],
            'job' => $this->current->runAs($company, fn () => $this->present->publicJob($found)),
            'opened' => SpamGuard::stamp(),
            'max_cv_mb' => Hiring::MAX_CV_MB,
        ]);
    }

    public function store(Request $request, string $slug, int $job, ApplyToJob $apply): JsonResponse
    {
        $company = $this->company($slug);
        $found = $this->job($company, $job);
        $data = $request->validate(HiringRules::application($found), [], Questions::names($found->questions));

        $this->current->runAs($company, function () use ($request, $company, $found, $data, $apply) {
            abort_unless($this->hiring->takesApplications($found), 410, __('hiring.errors.closed'));
            $cv = $request->file('cv');

            if (! SpamGuard::isRobot($request) && $cv !== null) {
                $apply->handle($company, $found, $data, $cv);
            }
        });

        return response()->json(['message' => __('hiring.thanks')], 201);
    }

    /**
     * A company that never hired here has no page.
     */
    private function company(string $slug): Company
    {
        $company = Company::query()->where('slug', $slug)->first();
        abort_if(! $company || ! JobOpening::withoutGlobalScopes()->where('company_id', $company->id)->exists(), 404);
        abort_if($company->suspended_at !== null, 410);

        return $company;
    }

    /**
     * A draft, or a job taken down, isn't public: not even from its link.
     * One whose last day passed still shows, with a note that it closed.
     */
    private function job(Company $company, int $id): JobOpening
    {
        return $this->current->runAs($company, fn () => JobOpening::query()->with('department')->where('open', true)->findOrFail($id));
    }
}
