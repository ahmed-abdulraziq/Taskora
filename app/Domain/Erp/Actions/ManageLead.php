<?php

namespace App\Domain\Erp\Actions;

use App\Domain\Clients\Actions\ManageClient;
use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Enums\LeadStage;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Models\LeadNote;
use App\Domain\Erp\Support\Erp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Follows someone up until they are a client, or aren't going to be. A
 * quote for them, or winning them, makes them a client.
 */
class ManageLead
{
    public function __construct(private Erp $erp, private ManageClient $clients, private SaveDocument $documents) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, User $actor, array $data): Lead
    {
        // Someone has to follow it up.
        $data['owner_id'] ??= $actor->id;
        $this->checkOwner((int) $data['owner_id']);

        return Lead::query()->create([...$data, 'company_id' => $company->id, 'stage' => LeadStage::New, 'created_by' => $actor->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Lead $lead, array $data): Lead
    {
        $lead->fill($data);

        if ($lead->isDirty('owner_id') && $lead->owner_id !== null) {
            $this->checkOwner($lead->owner_id);
        }

        // Another day, or another person, is worth another reminder.
        if ($lead->isDirty(['next_on', 'owner_id'])) {
            $lead->reminded_at = null;
        }

        $lead->save();

        return $lead;
    }

    public function delete(Lead $lead): void
    {
        $lead->delete();
    }

    public function note(Lead $lead, User $actor, string $body): LeadNote
    {
        return $lead->notes()->create(['company_id' => $lead->company_id, 'user_id' => $actor->id, 'body' => trim($body)]);
    }

    /**
     * @param  User|null  $actor  null when the client's own answer moved it
     */
    public function move(Lead $lead, LeadStage $stage, ?User $actor, ?string $reason = null): Lead
    {
        return DB::transaction(function () use ($lead, $stage, $actor, $reason) {
            $lead = Lead::query()->lockForUpdate()->findOrFail($lead->id);

            if ($lead->stage === $stage) {
                return $lead;
            }

            if ($stage === LeadStage::Lost && blank($reason)) {
                throw ValidationException::withMessages(['reason' => __('erp.leads.reason_needed')]);
            }

            if ($stage === LeadStage::Won) {
                $this->client($lead);
            }

            $lead->forceFill([
                'stage' => $stage,
                'closed_at' => $stage->isOpen() ? null : now(),
                'lost_reason' => $stage === LeadStage::Lost ? $reason : null,
            ])->save();
            $lead->notes()->create([
                'company_id' => $lead->company_id, 'user_id' => $actor?->id, 'stage' => $stage,
                'body' => $stage === LeadStage::Lost ? $reason : null,
            ]);

            return $lead;
        });
    }

    /**
     * Starts a draft quote for them, as a client from here on.
     */
    public function quote(Lead $lead, User $actor): ErpDocument
    {
        return DB::transaction(function () use ($lead, $actor) {
            $lead = Lead::query()->lockForUpdate()->findOrFail($lead->id);

            if (! $lead->stage->isOpen()) {
                throw ValidationException::withMessages(['lead' => __('erp.leads.closed')]);
            }

            $quote = $this->documents->create(DocumentType::Quote, $actor, ['client_id' => $this->client($lead)->id, 'lead_id' => $lead->id]);
            $this->move($lead, LeadStage::Quoted, $actor);

            return $quote;
        });
    }

    /**
     * The client the lead is: the one it became, the company's client of
     * the same name, or a new one. An archived one comes back.
     */
    private function client(Lead $lead): Client
    {
        $client = $lead->client()->first()
            ?? Client::query()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($lead->name))])->first()
            ?? $this->clients->create(Company::query()->findOrFail($lead->company_id), [
                'name' => $lead->name,
                'contact_name' => $lead->contact_name,
                'contact_email' => $lead->email,
                'notes' => implode("\n", array_filter([$lead->phone, $lead->note])),
            ]);

        if ($client->isArchived()) {
            $this->clients->archive($client, false);
        }

        if ($lead->client_id !== $client->id) {
            $lead->forceFill(['client_id' => $client->id])->save();
        }

        return $client;
    }

    private function checkOwner(int $userId): void
    {
        if (! $this->erp->sellers()->contains('id', $userId)) {
            throw ValidationException::withMessages(['owner_id' => __('erp.errors.unknown_target')]);
        }
    }
}
