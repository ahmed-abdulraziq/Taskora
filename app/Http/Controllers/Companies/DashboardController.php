<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Models\Team;
use App\Domain\Projects\Models\Project;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ProjectList;
use App\Http\Presenters\TaskDrawer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * /dashboard: open the company the user last worked in, or send them to
     * create or join one.
     */
    public function redirect(Request $request): RedirectResponse
    {
        $company = $request->user()->defaultCompany();

        return $company
            ? redirect()->route('company.dashboard', $company)
            : redirect()->route('onboarding');
    }

    /**
     * The company dashboard. For now: the project list. The cards above it
     * (Overall tasks, Project track, Project progress) come with time
     * tracking.
     */
    public function show(Request $request, ProjectList $list, TaskDrawer $drawer): Response
    {
        return Inertia::render('dashboard', [
            ...$list->for($request->user()),
            'canCreate' => Gate::allows('create', Project::class),
            'teams' => fn () => Team::query()->orderBy('name')->get(['id', 'name', 'color']),
            'drawer' => fn () => $drawer->forRequest($request),
        ]);
    }
}
