<?php

namespace App\Domain\Files\Storage;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Files\Enums\StorageProvider;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Notifications\CompanyStorageNeedsAttention;
use App\Domain\Files\Storage\Stores\AzureStore;
use App\Domain\Files\Storage\Stores\BoxStore;
use App\Domain\Files\Storage\Stores\DropboxStore;
use App\Domain\Files\Storage\Stores\GoogleDriveStore;
use App\Domain\Files\Storage\Stores\OneDriveStore;
use App\Domain\Files\Storage\Stores\S3Store;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Opens a company's own storage, tries it out, and keeps track of whether
 * it works.
 */
class CompanyStores
{
    /** Admins hear about the same broken storage at most this often. */
    private const ALERT_HOURS = 24;

    public function __construct(private SignInApps $apps) {}

    public function open(StorageConnection $connection): CompanyStore
    {
        return match ($connection->provider) {
            StorageProvider::GoogleDrive => new GoogleDriveStore($connection, $this->apps),
            StorageProvider::OneDrive => new OneDriveStore($connection, $this->apps),
            StorageProvider::Dropbox => new DropboxStore($connection, $this->apps),
            StorageProvider::Box => new BoxStore($connection, $this->apps),
            StorageProvider::Azure => new AzureStore($connection),
            default => new S3Store($connection),
        };
    }

    /**
     * Stores a small file, reads it back and deletes it, so a missing
     * permission shows now rather than at someone's first upload.
     */
    public function check(StorageConnection $connection): void
    {
        $store = $this->open($connection);
        $text = 'Taskora connection check '.Str::random(16);
        $file = tempnam(sys_get_temp_dir(), 'taskora');

        if ($file === false) {
            throw new StorageException(StorageException::REJECTED, 'no temporary file');
        }

        try {
            file_put_contents($file, $text);
            $path = $store->put($file, 'taskora-check-'.Str::lower(Str::random(12)).'.txt', 'text/plain');
            $read = stream_get_contents($store->read($path));
            $store->delete($path);
        } finally {
            @unlink($file);
        }

        if ($read !== $text) {
            throw new StorageException(StorageException::REJECTED, 'read back something else');
        }
    }

    public function worked(StorageConnection $connection): void
    {
        if ($connection->problem !== null || $connection->checked_at === null) {
            $connection->forceFill(['problem' => null, 'alerted_at' => null, 'checked_at' => now()])->save();
        }
    }

    /**
     * Logs a failure and, when only the company can fix it, marks the
     * connection and emails its Owners and Admins.
     */
    public function failed(StorageConnection $connection, StorageException $e): void
    {
        Log::warning('Company storage call failed', [
            'company_id' => $connection->company_id,
            'provider' => $connection->provider->value,
            'reason' => $e->reason,
            'detail' => $e->getMessage(),
        ]);

        if (! $e->needsAttention() || ! $connection->exists) {
            return;
        }

        $alert = $connection->alerted_at === null || $connection->alerted_at->lt(now()->subHours(self::ALERT_HOURS));
        $connection->forceFill([
            'problem' => $e->reason,
            'checked_at' => now(),
            ...($alert ? ['alerted_at' => now()] : []),
        ])->save();
        $company = $alert ? Company::query()->find($connection->company_id) : null;

        if (! $company) {
            return;
        }

        $admins = User::query()
            ->whereIn('id', $company->memberships()->whereIn('role', [CompanyRole::Owner, CompanyRole::Admin])->where('status', MemberStatus::Active)->select('user_id'))
            ->get();

        foreach ($admins as $admin) {
            $admin->notify((new CompanyStorageNeedsAttention($company->name, $company->slug, $connection->provider, $e->reason))
                ->locale($admin->locale ?: ($company->locale ?: app()->getLocale())));
        }
    }
}
