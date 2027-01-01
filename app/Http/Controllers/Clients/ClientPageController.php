<?php

namespace App\Http\Controllers\Clients;

use App\Domain\Clients\Actions\ManageClientPage;
use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Turning a client's page on and off, and what it shows.
 */
class ClientPageController extends Controller
{
    public function update(Request $request, Company $company, Client $client, ManageClientPage $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);
        $manage->save($client, $request->user(), $request->validate(self::rules()));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('clients.page_saved')]);

        return back();
    }

    public function renew(Company $company, Client $client, ManageClientPage $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);
        $manage->renew($client->page()->firstOrFail());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('clients.page_renewed')]);

        return back();
    }

    public function destroy(Company $company, Client $client, ManageClientPage $manage): RedirectResponse
    {
        Gate::authorize('manageClients', $company);
        $manage->delete($client->page()->firstOrFail());

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'show_documents' => ['required', 'boolean'],
            'hidden_projects' => ['nullable', 'array', 'max:500'],
            'hidden_projects.*' => ['integer'],
        ];
    }
}
