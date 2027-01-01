<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Clients\Actions\ManageClientPage;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Queries\ClientPagePresenter;
use App\Domain\Companies\Support\CurrentCompany;
use App\Http\Controllers\Clients\ClientPageController as Web;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * A client's own page and its link.
 */
class ClientPageController extends Controller
{
    public function __construct(private CurrentCompany $current, private ManageClientPage $manage, private ClientPagePresenter $present) {}

    public function show(Client $client): JsonResponse
    {
        $this->authorizeClients();
        $page = $client->page()->first();

        return response()->json(['data' => $page ? $this->present->settings($page) : null]);
    }

    public function update(Request $request, Client $client): JsonResponse
    {
        $this->authorizeClients();

        return response()->json(['data' => $this->present->settings($this->manage->save($client, $request->user(), $request->validate(Web::rules())))]);
    }

    /**
     * A new link; the old one stops working.
     */
    public function renew(Client $client): JsonResponse
    {
        $this->authorizeClients();

        return response()->json(['data' => $this->present->settings($this->manage->renew($client->page()->firstOrFail()))]);
    }

    public function destroy(Client $client): Response
    {
        $this->authorizeClients();
        $this->manage->delete($client->page()->firstOrFail());

        return response()->noContent();
    }

    private function authorizeClients(): void
    {
        $company = $this->current->get();
        abort_if($company === null, 404);
        Gate::authorize('manageClients', $company);
    }
}
