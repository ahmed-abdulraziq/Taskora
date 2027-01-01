<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Calendar\Queries\TimelineData;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Team;
use App\Domain\Companies\Queries\GettingStarted;
use App\Domain\Market\Models\FreelancerProfile;
use App\Domain\Market\Support\Market;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Domain\Reports\Queries\DashboardStats;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProjectList;
use App\Http\Presenters\TaskDrawer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * /dashboard: open the company the user last worked in, or send them to
     * create or join one. A freelancer with no company goes to their own
     * side of the marketplace.
     */
    public function redirect(Request $request): RedirectResponse
    {
        $company = $request->user()->defaultCompany();

        if ($company) {
            return redirect()->route('company.dashboard', $company);
        }

        $freelancer = Market::openTo($request->user()) && FreelancerProfile::query()->where('user_id', $request->user()->id)->exists();

        return redirect()->route($freelancer ? 'freelance.my' : 'onboarding');
    }

    /**
     * The company dashboard: the Overall tasks, Project track and Project
     * progress cards, the person's Timeline (T-302), then the project
     * list. ?track_project=, ?track_months= and ?track_metric= (tasks or a
     * project's sprint velocity) pick what the Project track card shows;
     * ?timeline_date= the Timeline's day.
     */
    public function show(Request $request, Company $company, ProjectList $list, TaskDrawer $drawer, DashboardStats $stats, TimelineData $timeline, GettingStarted $started): Response
    {
        $filters = $request->validate([
            'track_project' => ['nullable', 'integer'],
            'track_months' => ['nullable', 'integer', Rule::in(DashboardStats::PERIODS)],
            'track_metric' => ['nullable', Rule::in(DashboardStats::METRICS)],
            'timeline_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return Inertia::render('dashboard', [
            'projects' => $list->projects($request->user()),
            // The project list sits below the fold: its tasks come right
            // after the page, which opens in well under a second (T-208).
            'tasks' => Inertia::defer(fn () => $list->tasks($request->user())),
            'stats' => fn () => $stats->for(
                $request->user(),
                isset($filters['track_project']) ? (int) $filters['track_project'] : null,
                (int) ($filters['track_months'] ?? 6),
                $filters['track_metric'] ?? 'tasks',
            ),
            // A new company's first steps, for whoever sets it up.
            'gettingStarted' => fn () => Gate::allows('update', $company) ? $started->for($company) : null,
            'canCreate' => Gate::allows('create', Project::class),
            // For the New project window.
            'templates' => fn () => Gate::allows('create', Project::class) ? ProjectTemplate::query()->orderBy('name')->get()->map(fn (ProjectTemplate $t) => $t->present()) : [],
            'teams' => fn () => Team::query()->orderBy('name')->get(['id', 'name', 'color']),
            'drawer' => fn () => $drawer->forRequest($request),
            // The person's own day: their meetings and their tasks.
            'timeline' => fn () => $timeline->for($request->user(), $company, null, 'day', $filters['timeline_date'] ?? null, mine: true),
        ]);
    }

    /**
     * Hides the first steps for the whole company.
     */
    public function hideGettingStarted(Company $company, GettingStarted $started): RedirectResponse
    {
        Gate::authorize('update', $company);
        $started->hide($company);

        return back();
    }
}
