<?php

namespace App\Domain\Files\Storage\Stores;

use App\Domain\Files\Enums\StorageProvider;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Storage\CompanyStore;
use App\Domain\Files\Storage\StorageException;
use Aws\Exception\AwsException;
use Aws\ResultInterface;
use Aws\S3\S3Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * Amazon S3 and the services that speak its language: Google Cloud
 * Storage (with HMAC keys), Cloudflare R2, Backblaze B2 and Wasabi. The
 * address is always worked out from the service, the region and the
 * account, never typed, so nobody can point the server somewhere else.
 */
class S3Store implements CompanyStore
{
    private ?S3Client $client = null;

    public function __construct(private StorageConnection $connection) {}

    public function put(string $localPath, string $name, string $mimeType): string
    {
        $key = trim($this->connection->setting('folder'), '/').'/'.$name;

        // No ACL: buckets are private as they come, and some refuse one.
        $this->run('PutObject', ['Key' => $key, 'SourceFile' => $localPath, 'ContentType' => $mimeType]);

        return $key;
    }

    public function read(string $path)
    {
        return HttpStore::toFile($this->run('GetObject', ['Key' => $path])->get('Body'));
    }

    public function delete(string $path): void
    {
        try {
            $this->run('DeleteObject', ['Key' => $path]);
        } catch (StorageException $e) {
            if ($e->reason !== StorageException::NOT_FOUND) {
                throw $e;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return ResultInterface<string, mixed>
     */
    private function run(string $command, array $arguments): ResultInterface
    {
        try {
            $client = $this->client ??= $this->client();

            return $client->execute($client->getCommand($command, ['Bucket' => $this->connection->setting('bucket'), ...$arguments]));
        } catch (AwsException $e) {
            throw new StorageException($this->reasonFor($e), $this->connection->provider->value.' '.$e->getAwsErrorCode());
        }
    }

    private function reasonFor(AwsException $e): string
    {
        $status = (int) $e->getStatusCode();

        return match (true) {
            $e->isConnectionError() => StorageException::UNAVAILABLE,
            in_array($e->getAwsErrorCode(), ['InvalidAccessKeyId', 'SignatureDoesNotMatch', 'InvalidSecurity', 'ExpiredToken', 'Unauthorized'], true) => StorageException::CREDENTIALS,
            $e->getAwsErrorCode() === 'NoSuchBucket' => StorageException::PLACE,
            in_array($e->getAwsErrorCode(), ['PermanentRedirect', 'AuthorizationHeaderMalformed', 'IllegalLocationConstraintException'], true), $status === 301 => StorageException::REGION,
            $e->getAwsErrorCode() === 'QuotaExceeded' => StorageException::FULL,
            $status === 401 => StorageException::CREDENTIALS,
            $status === 403 => StorageException::PERMISSION,
            $status === 404 => StorageException::NOT_FOUND,
            $status === 429, $e->getAwsErrorCode() === 'SlowDown' => StorageException::THROTTLED,
            $status >= 500, $status === 0 => StorageException::UNAVAILABLE,
            default => StorageException::REJECTED,
        };
    }

    private function client(): S3Client
    {
        $provider = $this->connection->provider;
        $region = $this->connection->setting('region') ?: 'auto';
        $endpoint = match ($provider) {
            StorageProvider::GoogleCloud => 'https://storage.googleapis.com',
            StorageProvider::CloudflareR2 => 'https://'.$this->connection->setting('account').'.r2.cloudflarestorage.com',
            StorageProvider::Backblaze => "https://s3.{$region}.backblazeb2.com",
            StorageProvider::Wasabi => "https://s3.{$region}.wasabisys.com",
            default => null,
        };

        return new S3Client([
            'version' => '2006-03-01',
            'region' => $region,
            ...($endpoint ? ['endpoint' => $endpoint] : []),
            // A bucket's name goes in the path: names with dots have no
            // certificate as part of the host.
            'use_path_style_endpoint' => $endpoint !== null || str_contains($this->connection->setting('bucket'), '.'),
            'credentials' => ['key' => $this->connection->credential('key'), 'secret' => $this->connection->credential('secret')],
            // Nothing from this server's own AWS settings.
            'use_aws_shared_config_files' => false,
            'ignore_configured_endpoint_urls' => true,
            // The newer checksums are Amazon's own; the others refuse them.
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
            'retries' => 2,
            'http' => ['connect_timeout' => 10, 'timeout' => 300],
            'http_handler' => $this->send(...),
        ]);
    }

    /**
     * Sends the client's signed requests through Laravel's HTTP client,
     * like every other request the app makes.
     *
     * @param  array<string, mixed>  $options
     */
    private function send(RequestInterface $request, array $options): PromiseInterface
    {
        try {
            $response = Http::withOptions([])->buildClient()
                ->send($request, [...$options, 'http_errors' => false, 'allow_redirects' => false, 'laravel_data' => []]);
        } catch (Throwable $e) {
            return Create::rejectionFor(['exception' => $e, 'connection_error' => $e instanceof ConnectException, 'response' => null]);
        }

        // The client reads the error out of a rejected response.
        return $response->getStatusCode() < 300
            ? Create::promiseFor($response)
            : Create::rejectionFor(['exception' => new StorageException(StorageException::REJECTED), 'connection_error' => false, 'response' => $response]);
    }
}
