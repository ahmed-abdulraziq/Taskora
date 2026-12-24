<?php

namespace App\Domain\Files\Storage\Stores;

use App\Domain\Files\Storage\StorageException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * A folder in someone's Box.
 */
class BoxStore extends SignedInStore
{
    private const API = 'https://api.box.com/2.0';

    /** What one request may carry. */
    private const MAX_BYTES = 50 * 1024 * 1024;

    public function account(): array
    {
        $user = $this->send(fn () => $this->api()->get(self::API.'/users/me', ['fields' => 'id,login']));

        return ['id' => (string) $user->json('id'), 'name' => (string) $user->json('login')];
    }

    protected function makeFolder(string $name): array
    {
        $response = null;

        // Box doesn't rename on its own: a folder of that name is there.
        foreach ([$name, $name.' '.now()->format('Y-m-d His')] as $try) {
            $response = $this->send(function () use ($try) {
                $response = $this->api()->post(self::API.'/folders', ['name' => $try, 'parent' => ['id' => '0']]);

                return $response->status() === 409 ? new Response($response->toPsrResponse()->withStatus(200)) : $response;
            });

            if ($response->json('type') === 'folder') {
                return ['folder_id' => (string) $response->json('id')];
            }
        }

        throw new StorageException(StorageException::REJECTED, 'folder name taken');
    }

    protected function upload(string $localPath, string $name, string $mimeType): string
    {
        if (filesize($localPath) > self::MAX_BYTES) {
            throw new StorageException(StorageException::TOO_BIG);
        }

        // Box wants the details before the file.
        $attributes = (string) json_encode(['name' => $name, 'parent' => ['id' => $this->connection->setting('folder_id')]]);

        return (string) $this->send(fn () => $this->api(self::TRANSFER_SECONDS)
            ->attach('attributes', $attributes)
            ->attach('file', $this->body($localPath), 'file', ['Content-Type' => $mimeType])
            ->post('https://upload.box.com/api/2.0/files/content'))->json('entries.0.id');
    }

    public function read(string $path)
    {
        return $this->download(fn (PendingRequest $http) => $http->withToken($this->token())->get(self::API.'/files/'.rawurlencode($path).'/content'));
    }

    protected function remove(string $path): void
    {
        $this->send(fn () => $this->api()->delete(self::API.'/files/'.rawurlencode($path)));
    }

    protected function reasonFor(Response $response): string
    {
        $code = (string) $response->json('code');

        return match (true) {
            $response->status() === 401 => StorageException::CREDENTIALS,
            $code === 'storage_limit_exceeded' => StorageException::FULL,
            $code === 'file_size_limit_exceeded', $response->status() === 413 => StorageException::TOO_BIG,
            $response->status() === 403 => StorageException::PERMISSION,
            $response->status() === 404 => StorageException::NOT_FOUND,
            default => StorageException::REJECTED,
        };
    }
}
