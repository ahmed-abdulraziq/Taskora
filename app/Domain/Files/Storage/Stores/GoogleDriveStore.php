<?php

namespace App\Domain\Files\Storage\Stores;

use App\Domain\Files\Storage\StorageException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * A folder in someone's Google Drive. Taskora sees only the files it put
 * there (the drive.file permission).
 */
class GoogleDriveStore extends SignedInStore
{
    private const API = 'https://www.googleapis.com/drive/v3';

    private const UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';

    public function account(): array
    {
        $user = (array) $this->send(fn () => $this->api()->get(self::API.'/about', ['fields' => 'user(emailAddress,permissionId)']))->json('user');

        return ['id' => (string) ($user['permissionId'] ?? ''), 'name' => (string) ($user['emailAddress'] ?? '')];
    }

    protected function makeFolder(string $name): array
    {
        $folder = $this->send(fn () => $this->api()->post(self::API.'/files?fields=id', [
            'name' => $name,
            'mimeType' => 'application/vnd.google-apps.folder',
        ]));

        return ['folder_id' => (string) $folder->json('id')];
    }

    protected function upload(string $localPath, string $name, string $mimeType): string
    {
        // The details first, then the bytes to the address it answers with.
        $session = $this->send(fn () => $this->api()->withHeaders(['X-Upload-Content-Type' => $mimeType])
            ->post(self::UPLOAD.'?uploadType=resumable&fields=id', ['name' => $name, 'parents' => [$this->connection->setting('folder_id')]]))
            ->header('Location');

        if (! str_starts_with($session, 'https://www.googleapis.com/')) {
            throw new StorageException(StorageException::REJECTED, 'unexpected upload address');
        }

        return (string) $this->send(fn () => $this->api(self::TRANSFER_SECONDS)->withBody($this->body($localPath), $mimeType)->put($session))->json('id');
    }

    public function read(string $path)
    {
        return $this->download(fn (PendingRequest $http) => $http->withToken($this->token())->get(self::API.'/files/'.rawurlencode($path).'?alt=media'));
    }

    protected function remove(string $path): void
    {
        $this->send(fn () => $this->api()->delete(self::API.'/files/'.rawurlencode($path)));
    }

    protected function reasonFor(Response $response): string
    {
        $reason = (string) $response->json('error.errors.0.reason');

        return match (true) {
            $response->status() === 401 => StorageException::CREDENTIALS,
            $response->status() === 404 => StorageException::NOT_FOUND,
            $reason === 'storageQuotaExceeded' => StorageException::FULL,
            in_array($reason, ['userRateLimitExceeded', 'rateLimitExceeded', 'dailyLimitExceeded'], true) => StorageException::THROTTLED,
            $response->status() === 403 => StorageException::PERMISSION,
            default => StorageException::REJECTED,
        };
    }
}
