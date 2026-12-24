<?php

namespace App\Domain\Files\Storage\Stores;

use App\Domain\Files\Storage\StorageException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * A folder in someone's OneDrive, or in a SharePoint site's documents when
 * the company gave the site's address.
 */
class OneDriveStore extends SignedInStore
{
    private const API = 'https://graph.microsoft.com/v1.0';

    /** What one request may carry. */
    private const MAX_BYTES = 250 * 1024 * 1024;

    public function account(): array
    {
        $user = $this->send(fn () => $this->api()->get(self::API.'/me', ['$select' => 'id,mail,userPrincipalName']));

        return ['id' => (string) $user->json('id'), 'name' => (string) ($user->json('mail') ?: $user->json('userPrincipalName'))];
    }

    protected function makeFolder(string $name): array
    {
        $drive = (string) $this->send(fn () => $this->api()->get(self::API.$this->drivePath(), ['$select' => 'id']))->json('id');
        $folder = $this->send(fn () => $this->api()->post(self::API.'/drives/'.rawurlencode($drive).'/root/children', [
            'name' => $name,
            'folder' => (object) [],
            '@microsoft.graph.conflictBehavior' => 'rename',
        ]));

        return ['drive_id' => $drive, 'folder_id' => (string) $folder->json('id')];
    }

    protected function upload(string $localPath, string $name, string $mimeType): string
    {
        if (filesize($localPath) > self::MAX_BYTES) {
            throw new StorageException(StorageException::TOO_BIG);
        }

        $url = $this->item($this->connection->setting('folder_id')).':/'.rawurlencode($name).':/content';

        return (string) $this->send(fn () => $this->api(self::TRANSFER_SECONDS)->withBody($this->body($localPath), $mimeType)->put($url))->json('id');
    }

    public function read(string $path)
    {
        return $this->download(fn (PendingRequest $http) => $http->withToken($this->token())->get($this->item($path).'/content'));
    }

    protected function remove(string $path): void
    {
        $this->send(fn () => $this->api()->delete($this->item($path)));
    }

    protected function reasonFor(Response $response): string
    {
        return match (true) {
            $response->status() === 401 => StorageException::CREDENTIALS,
            $response->json('error.code') === 'quotaLimitReached' => StorageException::FULL,
            $response->status() === 403 => StorageException::PERMISSION,
            $response->status() === 404 => StorageException::NOT_FOUND,
            $response->status() === 413 => StorageException::TOO_BIG,
            default => StorageException::REJECTED,
        };
    }

    private function item(string $id): string
    {
        return self::API.'/drives/'.rawurlencode($this->connection->setting('drive_id')).'/items/'.rawurlencode($id);
    }

    /**
     * The signed-in person's drive, or the site's documents.
     */
    private function drivePath(): string
    {
        $site = $this->connection->setting('site');

        if ($site === '') {
            return '/me/drive';
        }

        $host = (string) parse_url($site, PHP_URL_HOST);
        $path = trim((string) parse_url($site, PHP_URL_PATH), '/');
        $address = self::API.'/sites/'.$host;

        if ($path !== '') {
            $address .= ':/'.implode('/', array_map(fn (string $part) => rawurlencode(rawurldecode($part)), explode('/', $path)));
        }

        try {
            $id = (string) $this->send(fn () => $this->api()->get($address))->json('id');
        } catch (StorageException $e) {
            throw $e->reason === StorageException::NOT_FOUND ? new StorageException(StorageException::PLACE, 'site') : $e;
        }

        return '/sites/'.rawurlencode($id).'/drive';
    }
}
