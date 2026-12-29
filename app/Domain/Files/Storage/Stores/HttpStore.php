<?php

namespace App\Domain\Files\Storage\Stores;

use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Storage\CompanyStore;
use App\Domain\Files\Storage\StorageException;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Psr\Http\Message\StreamInterface;

/**
 * What the stores reached over plain HTTP share: timeouts, waiting when a
 * service asks to, and temporary files for downloads.
 */
abstract class HttpStore implements CompanyStore
{
    private const TRIES = 3;

    private const MAX_WAIT_SECONDS = 15;

    /** Uploads and downloads of the biggest files plans allow. */
    protected const TRANSFER_SECONDS = 300;

    public function __construct(protected StorageConnection $connection) {}

    /**
     * Why a failed response failed, as a StorageException reason.
     */
    abstract protected function reasonFor(Response $response): string;

    /**
     * Sends a request, again when the service is busy, and throws when it
     * fails.
     *
     * @param  callable(): Response  $send  called once per try, so a body is opened anew
     */
    protected function send(callable $send): Response
    {
        for ($try = 1; ; $try++) {
            try {
                $response = $send();
            } catch (ConnectionException) {
                throw new StorageException(StorageException::UNAVAILABLE, $this->connection->provider->value.' unreachable');
            }

            if ($response->successful()) {
                return $response;
            }

            $reason = match (true) {
                $response->status() === 429 => StorageException::THROTTLED,
                $response->status() === 507 => StorageException::FULL,
                $response->serverError() => StorageException::UNAVAILABLE,
                default => $this->reasonFor($response),
            };

            if (in_array($reason, [StorageException::THROTTLED, StorageException::UNAVAILABLE], true) && $try < self::TRIES) {
                Sleep::for($this->wait($response, $try))->seconds();

                continue;
            }

            throw new StorageException($reason, $this->connection->provider->value.' HTTP '.$response->status());
        }
    }

    protected function http(int $seconds = 30): PendingRequest
    {
        return Http::timeout($seconds)->connectTimeout(10);
    }

    /**
     * Downloads what $send asks for into a temporary file.
     *
     * @param  callable(PendingRequest): Response  $send
     * @return resource
     */
    protected function download(callable $send)
    {
        $response = $this->send(fn () => $send($this->http(self::TRANSFER_SECONDS)));

        return self::toFile($response->toPsrResponse()->getBody());
    }

    /**
     * @return resource
     */
    public static function toFile(StreamInterface $body)
    {
        $file = tmpfile() ?: throw new StorageException(StorageException::REJECTED, 'no temporary file');

        if ($body->isSeekable()) {
            $body->rewind();
        }

        while (! $body->eof()) {
            fwrite($file, $body->read(1 << 20));
        }

        rewind($file);

        return $file;
    }

    protected function body(string $localPath): StreamInterface
    {
        return Utils::streamFor(Utils::tryFopen($localPath, 'rb'));
    }

    private function wait(Response $response, int $try): int
    {
        $header = $response->header('Retry-After');

        return max(1, min(self::MAX_WAIT_SECONDS, is_numeric($header) ? (int) $header : 2 ** $try));
    }
}
