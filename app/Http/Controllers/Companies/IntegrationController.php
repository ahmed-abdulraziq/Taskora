<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\GitHub\Actions\ManageGitHubConnection;
use App\Domain\Meetings\Actions\CheckMeetingConnections;
use App\Domain\Meetings\Actions\ManageMeetingConnection;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Providers\Google\GoogleClient;
use App\Domain\Meetings\Providers\Teams\GraphClient;
use App\Domain\Meetings\Support\MeetingConnections;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Settings → Integrations (T-305, T-307): the company's own Microsoft
 * Teams and Google Meet apps and organizer accounts, for Owners and
 * Admins. The secret goes in and never comes back out.
 */
class IntegrationController extends Controller
{
    /** How long a sign-in with the organizer account may take. */
    private const STATE_MINUTES = 15;

    public function index(Request $request, Company $company, MeetingConnections $connections): Response
    {
        Gate::authorize('update', $company);

        $services = [];

        foreach (MeetingProvider::cases() as $provider) {
            if ($provider->isOnline()) {
                $services[$provider->value] = $this->present($connections->find($company, $provider), $provider);
            }
        }

        return Inertia::render('companies/integrations', [
            'enabled' => $connections->enabled(),
            'services' => $services,
            'github' => GitHubIntegrationController::present(app(ManageGitHubConnection::class)->find($company)),
        ]);
    }

    public function update(Request $request, Company $company, string $provider, ManageMeetingConnection $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $data = $request->validate([
            'tenant_id' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'client_id' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'client_secret' => ['nullable', 'string', 'max:500'],
            'secret_expires_on' => ['nullable', 'date_format:Y-m-d'],
            'enabled' => ['required', 'boolean'],
            'organizer_email' => ['nullable', 'email:rfc', 'max:255'],
        ], attributes: (array) __('integrations.fields'));

        $connection = $manage->save($company, $request->user(), MeetingProvider::from($provider), $data);

        $this->toastFor($connection, 'integrations.saved');

        return back();
    }

    public function test(Request $request, Company $company, string $provider, MeetingConnections $connections, ManageMeetingConnection $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $connection = $connections->find($company, MeetingProvider::from($provider)) ?? abort(404);
        $this->toastFor($manage->test($connection), 'integrations.test_passed');

        return back();
    }

    public function destroy(Request $request, Company $company, string $provider, MeetingConnections $connections, ManageMeetingConnection $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $connection = $connections->find($company, MeetingProvider::from($provider)) ?? abort(404);
        $manage->reset($connection, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('integrations.reset_done')]);

        return back();
    }

    /**
     * Sends the admin to sign in with the organizer account.
     */
    public function connect(Request $request, Company $company, string $provider, MeetingConnections $connections, ManageMeetingConnection $manage): SymfonyResponse
    {
        Gate::authorize('update', $company);

        $connection = $connections->find($company, MeetingProvider::from($provider)) ?? abort(404);
        $state = Str::random(48);

        $request->session()->put('meetings.oauth.'.$state, [
            'company_id' => $company->id,
            'provider' => $provider,
            'user_id' => $request->user()->id,
            'expires_at' => now()->addMinutes(self::STATE_MINUTES)->getTimestamp(),
        ]);

        return Inertia::location($manage->authorizationUrl($connection, $state, $this->redirectUri($provider)));
    }

    public function disconnect(Request $request, Company $company, string $provider, MeetingConnections $connections, ManageMeetingConnection $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $connection = $connections->find($company, MeetingProvider::from($provider)) ?? abort(404);
        $manage->disconnectOrganizer($connection, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('integrations.organizer_disconnected')]);

        return back();
    }

    /**
     * Where the sign-in comes back. One address for every company (so it
     * can be entered once in the company's app); the state says which
     * company, and only the admin who started it can finish it.
     */
    public function callback(Request $request, string $provider, CurrentCompany $current, MeetingConnections $connections, ManageMeetingConnection $manage): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $saved = $state !== '' && preg_match('/^[A-Za-z0-9]{48}$/', $state) === 1 ? $request->session()->pull('meetings.oauth.'.$state) : null;

        if (! is_array($saved) || $saved['provider'] !== $provider || $saved['user_id'] !== $request->user()->id || $saved['expires_at'] < now()->getTimestamp()) {
            abort(403);
        }

        $company = Company::query()->whereKey((int) $saved['company_id'])->first() ?? abort(404);
        $membership = $company->activeMembershipFor($request->user());

        if (! $membership || ! $membership->can(CompanyPermission::UpdateCompany)) {
            abort(403);
        }

        $current->set($company, $membership);
        $connection = $connections->find($company, MeetingProvider::from($provider)) ?? abort(404);
        $back = to_route('integrations.index', $company);

        if ($request->filled('error') || ! $request->filled('code')) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('integrations.errors.sign_in_cancelled')]);

            return $back;
        }

        try {
            $manage->connectOrganizer($connection, $request->user(), (string) $request->query('code'), $this->redirectUri($provider));
        } catch (ValidationException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) collect($e->errors())->flatten()->first()]);

            return $back;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('integrations.organizer_connected', ['service' => __('integrations.services.'.$provider)])]);

        return $back;
    }

    private function redirectUri(string $provider): string
    {
        return route('integrations.callback', ['provider' => $provider]);
    }

    /**
     * The permissions the company's app has to be given, as its console
     * names them.
     *
     * @return list<string>
     */
    private function permissions(MeetingProvider $provider): array
    {
        $scopes = match ($provider) {
            MeetingProvider::Teams => GraphClient::SCOPES,
            MeetingProvider::GoogleMeet => GoogleClient::SCOPES,
            default => [],
        };

        return array_values(array_map(
            fn (string $scope) => str_replace('https://www.googleapis.com/auth/', '', $scope),
            array_diff($scopes, ['openid', 'profile', 'email']),
        ));
    }

    private function toastFor(MeetingConnection $connection, string $success): void
    {
        $failed = $connection->status_reason !== null;

        Inertia::flash('toast', $failed
            ? ['type' => 'error', 'message' => __('integrations.reasons.'.$connection->provider->value.'.'.$connection->status_reason)]
            : ['type' => 'success', 'message' => __($success)]);
    }

    /**
     * What the settings screen shows. Never the secret or the tokens.
     *
     * @return array<string, mixed>
     */
    private function present(?MeetingConnection $connection, MeetingProvider $provider): array
    {
        $expires = $connection?->secret_expires_on;

        return [
            'state' => $connection?->state() ?? 'not_set_up',
            'saved' => $connection !== null,
            'enabled' => $connection->enabled ?? false,
            'tenant_id' => $connection?->tenant_id,
            'client_id' => $connection?->client_id,
            'has_secret' => filled($connection?->client_secret),
            'secret_expires_on' => $expires?->toDateString(),
            'secret_expiring' => $expires !== null && $expires->lte(now()->addDays(CheckMeetingConnections::REMIND_DAYS_BEFORE)),
            'status_reason' => $connection?->status_reason,
            'tested_at' => $connection?->tested_at?->toIso8601String(),
            'organizer_email' => $connection?->organizer_email,
            'organizer' => [
                'status' => $connection?->organizer_status?->value,
                'name' => $connection?->organizer_name,
                'connected_at' => $connection?->organizer_connected_at?->toIso8601String(),
            ],
            'redirect_uri' => $this->redirectUri($provider->value),
            'permissions' => $this->permissions($provider),
        ];
    }
}
