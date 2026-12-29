<?php

namespace App\Domain\Files\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Files\Enums\StorageProvider;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Storage\CompanyStores;
use App\Domain\Files\Storage\SignInApps;
use App\Domain\Files\Storage\StorageException;
use App\Domain\Files\Storage\Stores\SignedInStore;
use App\Domain\Files\Support\CompanyFiles;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Settings → Storage: an Owner or Admin connects the company's own online
 * storage, picks where new files go, and removes storage that no longer
 * holds any. Nothing is saved until a file made it there and back.
 */
class ManageCompanyStorage
{
    public function __construct(private CompanyStores $stores, private SignInApps $apps, private CompanyFiles $files) {}

    /**
     * Connects storage that works with a key, or changes the key of one
     * already connected.
     *
     * @param  array<string, string|null>  $data  the provider's fields
     */
    public function connectWithKey(Company $company, User $actor, StorageProvider $provider, array $data): StorageConnection
    {
        $settings = array_filter([
            'bucket' => $data['bucket'] ?? null,
            'region' => $data['region'] ?? null,
            'account' => $data['account'] ?? null,
        ]);
        $id = implode('/', $settings);

        return $this->save($company, $actor, $provider, [
            'credentials' => array_filter(['key' => $data['key'] ?? null, 'secret' => $data['secret'] ?? null]),
            'account_id' => $id,
            'account_name' => $data['bucket'],
        ], [...$settings, 'folder' => 'taskora/'.$company->slug]);
    }

    /**
     * Connects the drive the admin just signed in to.
     */
    public function connectWithSignIn(Company $company, User $actor, StorageProvider $provider, string $code, string $redirectUri, string $site = ''): StorageConnection
    {
        $tokens = $this->apps->exchange($provider, $code, $redirectUri);
        $store = $this->stores->open(new StorageConnection(['company_id' => $company->id, 'provider' => $provider, 'credentials' => $tokens]));
        assert($store instanceof SignedInStore);
        $account = $store->account();

        return $this->save($company, $actor, $provider, [
            'credentials' => $tokens,
            'account_id' => $account['id'].($site !== '' ? '|'.$site : ''),
            'account_name' => mb_substr($account['name'].($site !== '' ? ' · '.$site : ''), 0, 255),
        ], array_filter([
            // Drives refuse some characters in names.
            'folder' => trim('Taskora '.trim(mb_substr(preg_replace('/[^\p{L}\p{M}\p{N} -]+/u', ' ', $company->name) ?? '', 0, 60))),
            'site' => $site,
        ]));
    }

    /**
     * Tries a connection now and remembers what came of it.
     */
    public function test(StorageConnection $connection): void
    {
        try {
            $this->stores->check($connection);
        } catch (StorageException $e) {
            // The person who asked sees the answer: no email.
            $connection->forceFill(['alerted_at' => now()]);
            $this->stores->failed($connection, $e);

            throw $e;
        }

        $connection->forceFill(['problem' => null, 'alerted_at' => null, 'checked_at' => now()])->save();
    }

    /**
     * Where new files go from now on: a connection, or null for the
     * platform's storage. Files already stored stay where they are.
     */
    public function use(Company $company, User $actor, ?StorageConnection $connection): void
    {
        DB::transaction(function () use ($company, $actor, $connection) {
            StorageConnection::withoutGlobalScopes()->where('company_id', $company->id)
                ->when($connection, fn ($q) => $q->whereKeyNot($connection?->id))
                ->update(['active' => false]);
            $connection?->forceFill(['active' => true])->save();
            AuditLog::record($actor, 'storage.used', $connection, $this->about($connection));
        });
    }

    public function remove(StorageConnection $connection, User $actor): void
    {
        DB::transaction(function () use ($connection, $actor) {
            // Uploads lock the company too, so none lands here meanwhile.
            Company::query()->whereKey($connection->company_id)->lockForUpdate()->first();

            if ($connection->active || $this->files->countOn($connection->company_id, $connection->disk()) > 0) {
                throw ValidationException::withMessages(['connection' => __('storage.errors.has_files')]);
            }

            $connection->delete();
            AuditLog::record($actor, 'storage.removed', null, $this->about($connection));
        });
    }

    /**
     * @param  array{credentials: array<string, mixed>, account_id: string, account_name: string|null}  $values
     * @param  array<string, string>  $settings
     */
    private function save(Company $company, User $actor, StorageProvider $provider, array $values, array $settings): StorageConnection
    {
        // The same account or bucket again: new keys for it, and the folder
        // its files are in stays.
        $connection = StorageConnection::withoutGlobalScopes()
            ->where('company_id', $company->id)->where('provider', $provider->value)->where('account_id', $values['account_id'])
            ->first() ?? new StorageConnection(['company_id' => $company->id, 'provider' => $provider]);

        $connection->fill([
            ...$values,
            'settings' => [...$settings, ...($connection->settings ?? [])],
            'connected_by' => $actor->id,
        ]);

        $tried = $connection->replicate();
        $this->stores->check($tried);

        $connection->settings = $tried->settings;
        $connection->credentials = $tried->credentials;
        $connection->forceFill(['problem' => null, 'alerted_at' => null, 'checked_at' => now()])->save();
        AuditLog::record($actor, 'storage.connected', $connection, $this->about($connection));
        $this->use($company, $actor, $connection);

        return $connection;
    }

    /**
     * @return array<string, string>
     */
    private function about(?StorageConnection $connection): array
    {
        return [
            'storage' => $connection ? $connection->provider->label() : (string) config('app.name'),
            'account' => (string) $connection?->account_name,
        ];
    }
}
