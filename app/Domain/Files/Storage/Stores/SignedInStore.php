<?php

namespace App\Domain\Files\Storage\Stores;

use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Storage\SignInApps;
use App\Domain\Files\Storage\StorageException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * What the drives people sign in to share: tokens renewed when they run
 * out, and one folder that Taskora makes and keeps its files in.
 */
abstract class SignedInStore extends HttpStore
{
    /** Renew this long before a token runs out, so an upload can finish. */
    private const MARGIN_SECONDS = 600;

    public function __construct(StorageConnection $connection, private SignInApps $apps)
    {
        parent::__construct($connection);
    }

    /**
     * Who signed in.
     *
     * @return array{id: string, name: string}
     */
    abstract public function account(): array;

    /**
     * Makes the folder and returns the settings that find it again.
     *
     * @return array<string, string>
     */
    abstract protected function makeFolder(string $name): array;

    abstract protected function upload(string $localPath, string $name, string $mimeType): string;

    abstract protected function remove(string $path): void;

    public function put(string $localPath, string $name, string $mimeType): string
    {
        if ($this->connection->setting('folder_id') === '') {
            $this->newFolder();

            return $this->upload($localPath, $name, $mimeType);
        }

        try {
            return $this->upload($localPath, $name, $mimeType);
        } catch (StorageException $e) {
            // Someone deleted the folder: make it again.
            if ($e->reason !== StorageException::NOT_FOUND) {
                throw $e;
            }

            $this->newFolder();

            return $this->upload($localPath, $name, $mimeType);
        }
    }

    public function delete(string $path): void
    {
        try {
            $this->remove($path);
        } catch (StorageException $e) {
            if ($e->reason !== StorageException::NOT_FOUND) {
                throw $e;
            }
        }
    }

    private function newFolder(): void
    {
        $settings = $this->makeFolder($this->connection->setting('folder') ?: 'Taskora');
        $this->connection->settings = [...($this->connection->settings ?? []), ...$settings];

        if ($this->connection->exists) {
            $this->connection->save();
        }
    }

    protected function api(int $seconds = 30): PendingRequest
    {
        return $this->http($seconds)->withToken($this->token());
    }

    /**
     * A token that is good for the next while. Two requests at once must
     * not both renew it: Box accepts each refresh token only once.
     */
    protected function token(): string
    {
        if ($this->connection->credential('access_token') !== '' && ! $this->expiring()) {
            return $this->connection->credential('access_token');
        }

        if (! $this->connection->exists) {
            throw new InvalidArgumentException('A new connection starts with fresh tokens.');
        }

        try {
            return Cache::lock('storage-token:'.$this->connection->id, 60)->block(30, function () {
                $latest = StorageConnection::withoutGlobalScopes()->find($this->connection->id)
                    ?? throw new StorageException(StorageException::CREDENTIALS, 'connection removed');
                $this->connection->credentials = $latest->credentials;

                if ($this->expiring()) {
                    $latest->credentials = $this->apps->refresh($latest->provider, $latest->credential('refresh_token'));
                    $latest->save();
                    $this->connection->credentials = $latest->credentials;
                }

                $this->connection->syncOriginalAttribute('credentials');

                return $this->connection->credential('access_token');
            });
        } catch (LockTimeoutException) {
            throw new StorageException(StorageException::UNAVAILABLE, 'token lock');
        }
    }

    private function expiring(): bool
    {
        return (int) $this->connection->credential('expires_at') - self::MARGIN_SECONDS < now()->getTimestamp();
    }
}
