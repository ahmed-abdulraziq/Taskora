<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Models\Company;
use App\Domain\GitHub\Actions\ManageGitHubConnection;
use App\Domain\GitHub\Models\GitHubConnection;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Settings → Integrations → GitHub (T-505). The secret is flashed once,
 * when it is made, so it can be pasted in GitHub.
 */
class GitHubIntegrationController extends Controller
{
    /**
     * What the Integrations page shows. Never the secret.
     *
     * @return array<string, mixed>
     */
    public static function present(?GitHubConnection $connection): array
    {
        return [
            'saved' => $connection !== null,
            'enabled' => $connection->enabled ?? false,
            'webhook_url' => $connection ? route('webhooks.github', ['hook' => $connection->hook_id]) : null,
            'last_delivery_at' => $connection?->last_delivery_at?->toIso8601String(),
            'last_event' => $connection?->last_event,
            'last_repository' => $connection?->last_repository,
        ];
    }

    public function enable(Request $request, Company $company, ManageGitHubConnection $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $secret = $manage->enable($company, $request->user());

        if ($secret !== null) {
            Inertia::flash('githubSecret', $secret);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __($secret !== null ? 'integrations.github.enabled' : 'integrations.github.resumed')]);

        return back();
    }

    public function rotate(Request $request, Company $company, ManageGitHubConnection $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $connection = $manage->find($company) ?? abort(404);
        Inertia::flash('githubSecret', $manage->rotate($connection, $request->user()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('integrations.github.rotated')]);

        return back();
    }

    public function pause(Request $request, Company $company, ManageGitHubConnection $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $manage->pause($manage->find($company) ?? abort(404), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('integrations.github.paused')]);

        return back();
    }

    public function destroy(Request $request, Company $company, ManageGitHubConnection $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $manage->remove($manage->find($company) ?? abort(404), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('integrations.github.removed')]);

        return back();
    }
}
