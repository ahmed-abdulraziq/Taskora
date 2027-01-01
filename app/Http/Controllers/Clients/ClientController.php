<?php

namespace App\Http\Controllers\Clients;

use App\Domain\Clients\Actions\ManageClient;
use App\Domain\Clients\Actions\ManageClientPage;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Queries\ClientPagePresenter;
use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Models\Project;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company's clients (T-508), for Owners, Admins and Managers: who the
 * company works for and which projects are theirs. Their hours are on the
 * Reports page.
 */
class ClientController extends Controller
{
    public function index(Company $company, ClientPagePresenter $pages, ManageClientPage $managePage): Response
    {
        Gate::authorize('manageClients', $company);

        $clients = Client::query()
            ->with(['page', 'projects' => fn ($q) => $q->orderBy('name')->select(['id', 'client_id', 'key', 'name', 'color', 'archived_at'])])
            ->orderByRaw('archived_at IS NOT NULL')
            ->orderBy('name')
            ->get();

        return Inertia::render('clients/index', [
            'clients' => $clients->map(fn (Client $client) => [
                'id' => $client->id,
                'name' => $client->name,
                'contact_name' => $client->contact_name,
                'contact_email' => $client->contact_email,
                'notes' => $client->notes,
                'archived' => $client->isArchived(),
                'page' => $client->page ? $pages->settings($client->page) : null,
                'projects' => $client->projects->map(fn (Project $p) => [
                    'id' => $p->id,
                    'key' => $p->key,
                    'name' => $p->name,
                    'color' => $p->color,
                    'archived' => $p->isArchived(),
                ])->values(),
            ])->values(),
            'canShowDocuments' => $managePage->canShowDocuments(),
            'canViewReports' => Gate::allows('viewReports', $company),
        ]);
    }

    public function store(Request $request, Company $company, ManageClient $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);

        $manage->create($company, $this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('clients.saved')]);

        return back();
    }

    public function update(Request $request, Company $company, Client $client, ManageClient $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);

        $manage->update($client, $this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('clients.saved')]);

        return back();
    }

    public function archive(Request $request, Company $company, Client $client, ManageClient $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);

        $archived = $request->boolean('archived', true);
        $manage->archive($client, $archived);
        Inertia::flash('toast', ['type' => 'success', 'message' => __($archived ? 'clients.archived' : 'clients.restored')]);

        return back();
    }

    public function destroy(Company $company, Client $client, ManageClient $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);

        $manage->delete($client);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('clients.deleted')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email:rfc', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }
}
