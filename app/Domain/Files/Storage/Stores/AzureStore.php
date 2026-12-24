<?php

namespace App\Domain\Files\Storage\Stores;

use App\Domain\Files\Storage\StorageException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Microsoft Azure Blob Storage: a container in the company's storage
 * account, with the account's key (Shared Key).
 */
class AzureStore extends HttpStore
{
    private const VERSION = '2021-12-02';

    public function put(string $localPath, string $name, string $mimeType): string
    {
        $path = trim($this->connection->setting('folder'), '/').'/'.$name;
        $size = (int) filesize($localPath);

        $this->send(fn () => $this->signed($this->http(self::TRANSFER_SECONDS), 'PUT', $path, [
            'x-ms-blob-type' => 'BlockBlob',
        ], $size, $mimeType)->withBody($this->body($localPath), $mimeType)->withHeaders(['Content-Length' => (string) $size])->put($this->url($path)));

        return $path;
    }

    public function read(string $path)
    {
        return $this->download(fn (PendingRequest $http) => $this->signed($http, 'GET', $path)->get($this->url($path)));
    }

    public function delete(string $path): void
    {
        try {
            $this->send(fn () => $this->signed($this->http(), 'DELETE', $path)->send('DELETE', $this->url($path)));
        } catch (StorageException $e) {
            if ($e->reason !== StorageException::NOT_FOUND) {
                throw $e;
            }
        }
    }

    protected function reasonFor(Response $response): string
    {
        return match (true) {
            $response->header('x-ms-error-code') === 'AuthenticationFailed', $response->status() === 401 => StorageException::CREDENTIALS,
            $response->status() === 403 => StorageException::PERMISSION,
            $response->header('x-ms-error-code') === 'ContainerNotFound' => StorageException::PLACE,
            $response->status() === 404 => StorageException::NOT_FOUND,
            $response->status() === 413 => StorageException::TOO_BIG,
            default => StorageException::REJECTED,
        };
    }

    private function url(string $path): string
    {
        return 'https://'.$this->connection->setting('account').'.blob.core.windows.net'.$this->resource($path);
    }

    private function resource(string $path): string
    {
        return '/'.$this->connection->setting('bucket').'/'.implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }

    /**
     * Adds the date, version and Shared Key signature.
     *
     * @param  array<string, string>  $headers  more x-ms- headers
     */
    private function signed(PendingRequest $http, string $method, string $path, array $headers = [], int $length = 0, string $type = ''): PendingRequest
    {
        $account = $this->connection->setting('account');
        $headers += ['x-ms-date' => gmdate('D, d M Y H:i:s').' GMT', 'x-ms-version' => self::VERSION];
        ksort($headers);
        $canonical = '';

        foreach ($headers as $name => $value) {
            $canonical .= $name.':'.$value."\n";
        }

        // Verb, encoding, language, length, MD5, type, then the date and
        // conditions, all empty here.
        $toSign = implode("\n", [$method, '', '', $length ?: '', '', $type, '', '', '', '', '', '', ''])
            .$canonical.'/'.$account.$this->resource($path);
        $signature = base64_encode(hash_hmac('sha256', $toSign, (string) base64_decode($this->connection->credential('secret')), true));

        return $http->withHeaders([...$headers, 'Authorization' => "SharedKey {$account}:{$signature}"]);
    }
}
