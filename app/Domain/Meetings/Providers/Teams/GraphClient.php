<?php

namespace App\Domain\Meetings\Providers\Teams;

use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Providers\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Microsoft Graph for one company's connection (T-306). Tokens are kept
 * in the cache per company, so one company's token is never used for
 * another. Calls that Graph throttles (429) or that hit a busy server
 * (503) are retried after the time Graph asks for.
 */
class GraphClient
{
    public const GRAPH = 'https://graph.microsoft.com/v1.0';

    public const LOGIN = 'https://login.microsoftonline.com';

    /** Delegated permissions the organizer account grants. */
    public const SCOPES = [
        'offline_access', 'openid', 'profile', 'email', 'User.Read',
        'OnlineMeetings.ReadWrite', 'OnlineMeetingArtifact.Read.All', 'Calendars.Read',
    ];

    private const TRIES = 3;

    private const MAX_WAIT_SECONDS = 30;

    /**
     * A token for the app itself (client credentials), which is also how
     * the connection is tested.
     */
    public function appToken(MeetingConnection $connection, bool $fresh = false): string
    {
        $key = $this->cacheKey($connection, 'app');

        if (! $fresh && is_string($token = Cache::get($key))) {
            return $token;
        }

        $data = $this->tokenRequest($connection, [
            'grant_type' => 'client_credentials',
            'scope' => 'https://graph.microsoft.com/.default',
        ]);

        Cache::put($key, $data['access_token'], $this->lifetime($data));

        return $data['access_token'];
    }

    /**
     * A token for the organizer account, from its refresh token. Microsoft
     * may hand back a new refresh token, which replaces the old one.
     */
    public function organizerToken(MeetingConnection $connection): string
    {
        if (! $connection->organizerConnected()) {
            throw new ProviderException(ProviderException::ORGANIZER, 'not connected');
        }

        $key = $this->cacheKey($connection, 'organizer');

        if (is_string($token = Cache::get($key))) {
            return $token;
        }

        $data = $this->tokenRequest($connection, [
            'grant_type' => 'refresh_token',
            'refresh_token' => (string) $connection->organizer_refresh_token,
            'scope' => implode(' ', self::SCOPES),
        ]);

        if (isset($data['refresh_token']) && is_string($data['refresh_token']) && $data['refresh_token'] !== $connection->organizer_refresh_token) {
            $connection->forceFill(['organizer_refresh_token' => $data['refresh_token']])->save();
        }

        Cache::put($key, $data['access_token'], $this->lifetime($data));

        return $data['access_token'];
    }

    /**
     * Trades the sign-in's code for the organizer's tokens.
     *
     * @return array<string, mixed>
     */
    public function exchangeCode(MeetingConnection $connection, string $code, string $redirectUri): array
    {
        return $this->tokenRequest($connection, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', self::SCOPES),
        ]);
    }

    /**
     * Forgets the cached tokens, after the details or the organizer change.
     */
    public function forget(MeetingConnection $connection): void
    {
        Cache::forget($this->cacheKey($connection, 'app'));
        Cache::forget($this->cacheKey($connection, 'organizer'));
    }

    /**
     * Calls Graph. A 401 means the token is no good: the organizer's when
     * $asOrganizer, else the app's.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function send(string $method, string $path, string $token, array $body = [], array $query = [], array $headers = [], bool $asOrganizer = true): array
    {
        $url = str_starts_with($path, 'https://') ? $path : self::GRAPH.$path;

        for ($try = 1; ; $try++) {
            try {
                $request = $this->http()->withToken($token)->withHeaders($headers);
                $response = match (strtoupper($method)) {
                    'GET' => $request->get($url, $query),
                    'POST' => $request->post($url, $body),
                    'PATCH' => $request->patch($url, $body),
                    'DELETE' => $request->delete($url),
                    default => throw new \InvalidArgumentException('Unsupported method '.$method),
                };
            } catch (ConnectionException) {
                throw new ProviderException(ProviderException::UNAVAILABLE, 'Graph unreachable');
            }

            if (in_array($response->status(), [429, 503], true) && $try < self::TRIES) {
                Sleep::for($this->retryAfter($response, $try))->seconds();

                continue;
            }

            if ($response->successful()) {
                return (array) ($response->json() ?? []);
            }

            throw new ProviderException(match (true) {
                $response->status() === 401 => $asOrganizer ? ProviderException::ORGANIZER : ProviderException::CREDENTIALS,
                $response->status() === 403 => ProviderException::PERMISSION,
                $response->status() === 404 => ProviderException::NOT_FOUND,
                $response->status() === 429 => ProviderException::THROTTLED,
                $response->serverError() => ProviderException::UNAVAILABLE,
                default => ProviderException::REJECTED,
            }, 'HTTP '.$response->status().' '.$this->errorCode($response));
        }
    }

    /**
     * Every page of a Graph list.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, string>  $headers
     * @return list<array<string, mixed>>
     */
    public function all(string $path, string $token, array $query = [], array $headers = [], bool $asOrganizer = true, int $maxPages = 10): array
    {
        $items = [];
        $page = $this->send('GET', $path, $token, query: $query, headers: $headers, asOrganizer: $asOrganizer);

        for ($i = 1; ; $i++) {
            foreach ((array) ($page['value'] ?? []) as $item) {
                $items[] = (array) $item;
            }

            $next = $page['@odata.nextLink'] ?? null;

            if (! is_string($next) || ! str_starts_with($next, self::GRAPH) || $i >= $maxPages) {
                return $items;
            }

            $page = $this->send('GET', $next, $token, headers: $headers, asOrganizer: $asOrganizer);
        }
    }

    /**
     * @param  array<string, string>  $form
     * @return array<string, mixed>&array{access_token: string}
     */
    private function tokenRequest(MeetingConnection $connection, array $form): array
    {
        if (! $connection->isConfigured()) {
            throw new ProviderException(ProviderException::CREDENTIALS, 'not set up');
        }

        $url = self::LOGIN.'/'.rawurlencode((string) $connection->tenant_id).'/oauth2/v2.0/token';

        for ($try = 1; ; $try++) {
            try {
                $response = $this->http()->asForm()->post($url, [
                    'client_id' => (string) $connection->client_id,
                    'client_secret' => (string) $connection->client_secret,
                    ...$form,
                ]);
            } catch (ConnectionException) {
                throw new ProviderException(ProviderException::UNAVAILABLE, 'login unreachable');
            }

            if (in_array($response->status(), [429, 503], true) && $try < self::TRIES) {
                Sleep::for($this->retryAfter($response, $try))->seconds();

                continue;
            }

            $data = (array) ($response->json() ?? []);

            if ($response->successful() && isset($data['access_token']) && is_string($data['access_token'])) {
                /** @var array<string, mixed>&array{access_token: string} $data */
                return $data;
            }

            $error = (string) ($data['error'] ?? '');
            $codes = array_map('intval', (array) ($data['error_codes'] ?? []));

            // The organizer's grant no longer works: revoked, expired, the
            // password changed, or consent was withdrawn.
            if ($error === 'invalid_grant' && ! array_intersect($codes, [7000215, 7000222, 700016])) {
                Cache::forget($this->cacheKey($connection, 'organizer'));

                throw new ProviderException(ProviderException::ORGANIZER, $error);
            }

            if ($response->serverError()) {
                throw new ProviderException(ProviderException::UNAVAILABLE, 'login HTTP '.$response->status());
            }

            throw new ProviderException(
                in_array($error, ['invalid_client', 'unauthorized_client', 'invalid_request', 'invalid_tenant', 'invalid_grant'], true)
                    ? ProviderException::CREDENTIALS
                    : ProviderException::REJECTED,
                $error.($codes ? ' AADSTS'.$codes[0] : ''),
            );
        }
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout(20)->connectTimeout(10);
    }

    private function retryAfter(Response $response, int $try): int
    {
        $header = $response->header('Retry-After');
        $seconds = is_numeric($header) ? (int) $header : 2 ** $try;

        return max(1, min(self::MAX_WAIT_SECONDS, $seconds));
    }

    private function errorCode(Response $response): string
    {
        $code = $response->json('error.code');

        return is_string($code) ? mb_substr($code, 0, 80) : '';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function lifetime(array $data): int
    {
        // A little early, so a token never runs out in the middle of a call.
        return max(60, (int) ($data['expires_in'] ?? 3600) - 300);
    }

    /**
     * Per company and per set of details: new details mean new tokens.
     */
    private function cacheKey(MeetingConnection $connection, string $kind): string
    {
        $fingerprint = hash('sha256', implode('|', [
            $connection->tenant_id, $connection->client_id, $connection->client_secret,
            $kind === 'organizer' ? $connection->organizer_account_id : '',
        ]));

        return 'meetings:teams:'.$connection->company_id.':'.$kind.':'.substr($fingerprint, 0, 16);
    }
}
