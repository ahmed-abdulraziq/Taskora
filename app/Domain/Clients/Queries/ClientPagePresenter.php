<?php

namespace App\Domain\Clients\Queries;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientPage;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Queries\ClientAccount;
use App\Domain\Erp\Queries\ErpPresenter;
use App\Domain\Erp\Support\DocumentLinks;
use App\Domain\Erp\Support\Erp;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\Project;
use App\Domain\TimeTracking\Support\CompanyCalendar;

/**
 * A client's page: what it's set to, and what the client sees on it.
 */
class ClientPagePresenter
{
    public function __construct(
        private Erp $erp,
        private ErpPresenter $documents,
        private ClientAccount $account,
        private CompanyCalendar $calendar,
    ) {}

    /**
     * For the company's people.
     *
     * @return array<string, mixed>
     */
    public function settings(ClientPage $page): array
    {
        return [
            'url' => route('client-pages.show', ['token' => $page->token]),
            'show_documents' => $page->show_documents,
            'hidden_projects' => $page->hidden_projects,
            'viewed_at' => $page->viewed_at?->toIso8601String(),
        ];
    }

    /**
     * For the client: nobody's name, no task titles and no hours.
     *
     * @return array<string, mixed>
     */
    public function page(ClientPage $page): array
    {
        $projects = Project::query()->where('client_id', $page->client_id)->whereNull('archived_at')->whereKeyNot($page->hidden_projects)
            ->with(['milestones' => fn ($q) => $q->withProgress()->orderBy('due_on')])
            ->orderByRaw("status = 'done'")->orderBy('name')->get();

        return [
            'client' => $page->client->name,
            'projects' => array_values($projects->map(fn (Project $project) => [
                'name' => $project->name,
                'status' => $project->status->value,
                'progress' => $project->progress,
                'starts_on' => $project->starts_on?->toDateString(),
                'due_on' => $project->due_on?->toDateString(),
                'milestones' => $project->milestones->map(fn (Milestone $milestone) => [
                    'name' => $milestone->name,
                    'due_on' => $milestone->due_on->toDateString(),
                    'progress' => $milestone->progress(),
                ])->values()->all(),
            ])->all()),
            'money' => $page->show_documents && $this->erp->enabled() ? $this->money($page->client) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function money(Client $client): array
    {
        $today = $this->calendar->today()->toDateString();
        $account = $this->account->for($client, $today, $today);
        $documents = ErpDocument::query()->where('client_id', $client->id)
            ->whereNotIn('status', [DocumentStatus::Draft->value, DocumentStatus::Void->value])
            ->whereNotNull('token')
            ->with(['client', 'project'])->orderByDesc('issued_on')->orderByDesc('id')->limit(200)->get()
            ->map(fn (ErpDocument $document) => [
                ...array_intersect_key($this->documents->document($document), array_flip([
                    'type', 'state', 'number', 'title', 'currency', 'issued_on', 'due_on', 'total', 'balance',
                ])),
                'url' => DocumentLinks::client($document),
            ]);

        return [
            'currency' => $this->erp->settings()->currency,
            'owed' => $account['owed'],
            'late' => $account['late'],
            'quotes' => $documents->where('type', DocumentType::Quote->value)->values()->all(),
            'statements' => $documents->where('type', DocumentType::Statement->value)->values()->all(),
        ];
    }
}
