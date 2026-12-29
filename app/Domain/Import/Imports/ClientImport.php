<?php

namespace App\Domain\Import\Imports;

use App\Domain\Clients\Actions\ManageClient;
use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\UpdateClientDetails;
use App\Domain\Import\Support\SheetImport;
use App\Models\User;

/**
 * The company's clients. With the ERP on, their registered details come
 * too, for whoever may change them.
 */
class ClientImport extends SheetImport
{
    private const LEGAL = ['legal_name', 'tax_number', 'registration_number', 'street', 'city', 'postal_code'];

    public function __construct(private Company $company, private bool $withLegal) {}

    public function key(): string
    {
        return 'clients';
    }

    public function columns(): array
    {
        return ['name', 'contact_name', 'contact_email', 'notes', ...($this->withLegal ? self::LEGAL : [])];
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email:rfc', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'tax_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'registration_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'street' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:80'],
            'postal_code' => ['nullable', 'string', 'max:12'],
        ];
    }

    protected function inspect(array $rows): array
    {
        $taken = Client::query()->pluck('name')->mapWithKeys(fn ($name) => [mb_strtolower(trim((string) $name)) => 'taken'])->all();
        $out = [];

        foreach ($rows as $row) {
            $name = mb_strtolower($row['name'] ?? '');
            $why = $taken[$name] ?? null;
            $out[] = ['values' => $row, 'error' => $why === null ? null : $this->error($why)];
            $taken[$name] ??= 'twice';
        }

        return $out;
    }

    protected function save(array $rows, User $actor): void
    {
        $clients = app(ManageClient::class);
        $details = app(UpdateClientDetails::class);

        foreach ($rows as $row) {
            $client = $clients->create($this->company, $row);
            $legal = array_filter(array_intersect_key($row, array_flip(self::LEGAL)), fn (string $value) => $value !== '');

            if ($this->withLegal && $legal !== []) {
                $details->handle($client, ['legal' => $legal]);
            }
        }
    }

    protected function examples(): array
    {
        return [
            ['name' => (string) __('imports.clients.example.name'), 'contact_name' => (string) __('imports.clients.example.contact'), 'contact_email' => 'sara@example.com', 'legal_name' => (string) __('imports.clients.example.name'), 'tax_number' => '300000000000003', 'city' => (string) __('imports.clients.example.city')],
            ['name' => (string) __('imports.clients.example.other')],
        ];
    }
}
