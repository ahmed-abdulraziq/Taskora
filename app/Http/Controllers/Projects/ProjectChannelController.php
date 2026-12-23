<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Actions\ManageProjectChannel;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectChannel;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Project settings → Teams channel (T-506), for whoever manages the
 * project.
 */
class ProjectChannelController extends Controller
{
    public function update(Request $request, Company $company, Project $project, ManageProjectChannel $channels): RedirectResponse
    {
        Gate::authorize('update', $project);

        /** @var array{webhook_url?: string|null, events?: list<string>|null} $data */
        $data = $request->validate([
            'webhook_url' => ['nullable', 'string', 'max:2000'],
            'events' => ['nullable', 'array'],
            'events.*' => ['string', Rule::in(ProjectChannel::EVENTS)],
        ]);

        $channels->save($project, $request->user(), ['webhook_url' => $data['webhook_url'] ?? null, 'events' => array_values($data['events'] ?? [])]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.channel.saved')]);

        return back();
    }

    public function test(Company $company, Project $project, ManageProjectChannel $channels): RedirectResponse
    {
        Gate::authorize('update', $project);

        $error = $channels->test($company, $project);

        Inertia::flash('toast', $error === null
            ? ['type' => 'success', 'message' => __('projects.channel.tested')]
            : ['type' => 'error', 'message' => self::problem($error)]);

        return back();
    }

    public function destroy(Request $request, Company $company, Project $project, ManageProjectChannel $channels): RedirectResponse
    {
        Gate::authorize('update', $project);

        $channels->remove($project, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('projects.channel.removed')]);

        return back();
    }

    /**
     * What went wrong, for people.
     */
    public static function problem(string $error): string
    {
        return match ($error) {
            'unreachable' => __('projects.channel.errors.unreachable'),
            'missing' => __('projects.channel.errors.address_needed'),
            default => __('projects.channel.errors.status', ['status' => $error]),
        };
    }
}
