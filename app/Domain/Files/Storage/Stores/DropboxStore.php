<?php

namespace App\Domain\Files\Storage\Stores;

use App\Domain\Files\Storage\StorageException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * A folder in someone's Dropbox. With an "App folder" app it is inside
 * Apps/, the only part Taskora can see.
 */
class DropboxStore extends SignedInStore
{
    private const API = 'https://api.dropboxapi.com/2';

    private const CONTENT = 'https://content.dropboxapi.com/2';

    /** What one request may carry. */
    private const MAX_BYTES = 150 * 1024 * 1024;

    public function account(): array
    {
        // Dropbox takes the word null for "no arguments", not an empty body.
        $user = $this->send(fn () => $this->api()->withBody('null', 'application/json')->post(self::API.'/users/get_current_account'));

        return ['id' => (string) $user->json('account_id'), 'name' => (string) $user->json('email')];
    }

    protected function makeFolder(string $name): array
    {
        $folder = $this->send(fn () => $this->api()->post(self::API.'/files/create_folder_v2', ['path' => '/'.$name, 'autorename' => true]));

        return ['folder_id' => (string) $folder->json('metadata.id')];
    }

    protected function upload(string $localPath, string $name, string $mimeType): string
    {
        if (filesize($localPath) > self::MAX_BYTES) {
            throw new StorageException(StorageException::TOO_BIG);
        }

        $arguments = ['path' => $this->connection->setting('folder_id').'/'.$name, 'mode' => 'add', 'autorename' => true, 'mute' => true];

        return (string) $this->send(fn () => $this->api(self::TRANSFER_SECONDS)->withHeaders(['Dropbox-API-Arg' => $this->header($arguments)])
            ->withBody($this->body($localPath), 'application/octet-stream')->post(self::CONTENT.'/files/upload'))->json('id');
    }

    public function read(string $path)
    {
        return $this->download(fn (PendingRequest $http) => $http->withToken($this->token())
            ->withHeaders(['Dropbox-API-Arg' => $this->header(['path' => $path])])
            ->withBody('', 'application/octet-stream')->post(self::CONTENT.'/files/download'));
    }

    protected function remove(string $path): void
    {
        $this->send(fn () => $this->api()->post(self::API.'/files/delete_v2', ['path' => $path]));
    }

    protected function reasonFor(Response $response): string
    {
        $error = (string) $response->json('error_summary');

        return match (true) {
            $response->status() === 401 && str_starts_with($error, 'missing_scope') => StorageException::PERMISSION,
            $response->status() === 401 => StorageException::CREDENTIALS,
            $response->status() === 403 => StorageException::PERMISSION,
            str_contains($error, 'insufficient_space') => StorageException::FULL,
            str_contains($error, 'not_found') => StorageException::NOT_FOUND,
            str_contains($error, 'too_many_write_operations') => StorageException::THROTTLED,
            str_contains($error, 'no_write_permission') => StorageException::PERMISSION,
            default => StorageException::REJECTED,
        };
    }

    /**
     * Arguments as a header: JSON in plain ASCII.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function header(array $arguments): string
    {
        return (string) json_encode($arguments, JSON_UNESCAPED_SLASHES);
    }
}
