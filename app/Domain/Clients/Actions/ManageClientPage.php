<?php

namespace App\Domain\Clients\Actions;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientPage;
use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Support\Erp;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a client's page on, chooses what it shows, changes its link and
 * turns it off.
 */
class ManageClientPage
{
    public function __construct(private CurrentCompany $current, private Erp $erp) {}

    /**
     * @param  array<string, mixed>  $data  validated by ClientPageController::rules()
     */
    public function save(Client $client, User $actor, array $data): ClientPage
    {
        $page = $client->page()->first() ?? new ClientPage(['company_id' => $client->company_id, 'client_id' => $client->id, 'created_by' => $actor->id]);
        $documents = (bool) $data['show_documents'];

        // What the client owes is shown by whoever may see it.
        if ($documents && ! $page->show_documents && ! $this->canShowDocuments()) {
            throw ValidationException::withMessages(['show_documents' => __('clients.errors.page_documents')]);
        }

        $page->fill([
            'show_documents' => $documents,
            'hidden_projects' => $client->projects()->whereKey($data['hidden_projects'] ?? [])->orderBy('id')->pluck('id')->all(),
        ]);

        if (! $page->exists) {
            $this->link($page);
        }

        $page->save();

        return $page;
    }

    /**
     * A new link; the old one stops working.
     */
    public function renew(ClientPage $page): ClientPage
    {
        $this->link($page);
        $page->save();

        return $page;
    }

    public function delete(ClientPage $page): void
    {
        $page->delete();
    }

    public function canShowDocuments(): bool
    {
        return $this->erp->enabled() && $this->current->can(CompanyPermission::ErpSales);
    }

    private function link(ClientPage $page): void
    {
        $token = Str::random(40);
        $page->fill(['token' => $token, 'token_hash' => hash('sha256', $token)]);
    }
}
