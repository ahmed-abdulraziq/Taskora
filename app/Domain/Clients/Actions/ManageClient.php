<?php

namespace App\Domain\Clients\Actions;

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Support\FinancialRecords;
use App\Domain\Projects\Models\Project;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes, archives and removes a company's clients (T-508). An
 * archived client keeps its projects and hours but can't be picked for a
 * project any more; removing one leaves its projects without a client.
 */
class ManageClient
{
    public function __construct(private FinancialRecords $records) {}

    /**
     * @param  array<string, mixed>  $data  name, contact_name, contact_email, notes
     */
    public function create(Company $company, array $data): Client
    {
        $this->ensureUniqueName($company->id, (string) $data['name']);

        return Client::query()->create([
            'company_id' => $company->id,
            ...$this->fields($data),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Client $client, array $data): Client
    {
        $this->ensureUniqueName($client->company_id, (string) $data['name'], $client->id);
        $client->fill($this->fields($data))->save();

        return $client;
    }

    public function archive(Client $client, bool $archived = true): Client
    {
        $client->forceFill(['archived_at' => $archived ? ($client->archived_at ?? now()) : null])->save();

        return $client;
    }

    public function delete(Client $client): void
    {
        $this->records->assertClientDeletable($client);
        Project::withoutGlobalScopes()->where('client_id', $client->id)->update(['client_id' => null]);
        $client->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function fields(array $data): array
    {
        $clean = fn (string $key): ?string => is_string($data[$key] ?? null) && trim($data[$key]) !== '' ? trim($data[$key]) : null;
        $email = $clean('contact_email');

        return [
            'name' => trim((string) $data['name']),
            'contact_name' => $clean('contact_name'),
            'contact_email' => $email !== null ? mb_strtolower($email) : null,
            'notes' => $clean('notes'),
        ];
    }

    private function ensureUniqueName(int $companyId, string $name, ?int $ignore = null): void
    {
        $exists = Client::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => __('clients.errors.name_taken')]);
        }
    }
}
