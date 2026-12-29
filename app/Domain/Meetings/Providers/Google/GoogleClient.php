<?php

namespace App\Domain\Meetings\Providers\Google;

use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Providers\ProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Google's APIs for one company's Google Meet connection: the company's
 * own OAuth client and the organizer account it signed in once. Tokens
 * are cached per company and per set of details, so no two companies
 * ever share one, and neither the secret nor a token is ever put in a
 * message or a log.
 */
class GoogleClient
{
    public const AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN = 'https://oauth2.googleapis.com/token';

    public const USERINFO = 'https://openidconnect.googleapis.com/v1/userinfo';

    public const MEET = 'https://meet.googleapis.com/v2';

    public const CALENDAR = 'https://www.googleapis.com/calendar/v3';

    public const PEOPLE = 'https://people.googleapis.com/v1';

    private const SCOPE = 'https://www.googleapis.com/auth/';

    /** Without this one, Taskora can't make meetings. */
    public const REQUIRED_SCOPE = self::SCOPE.'meetings.space.created';

    public const SCOPES = [
        'openid', 'email', 'profile',
        self::REQUIRED_SCOPE,
        self::SCOPE.'meetings.space.readonly',
        self::SCOPE.'calendar.events.readonly',
        self::SCOPE.'directory.readonly',
    ];

    private const TRIES = 3;

    private const MAX_WAIT_SECONDS = 30;

    /**
     * Checks the client ID and secret. Google has no token for an app on
     * its own, so this offers a refresh token that can't work: Google
     * says the grant is bad when it knows the client, and the client is
     * bad when it doesn't.
     */
    public function checkClient(MeetingConnection $connection): void
    {
        try {
            $this->tokenRequest($connection, [
                'grant_type' => 'refresh_token',
                'refresh_token' => 'taskora-connection-check',
            ]);
        } catch (ProviderException $e) {
            if ($e->reason === ProviderException::ORGANIZER) {
                return;
            }

            throw $e;
        }
    }

    /**
     * A token for the organizer account, from its refresh token.
     */
    public function organizerToken(MeetingConnection $connection): string
    {
        if (! $connection->organizerConnected()) {
            throw new ProviderException(ProviderException::ORGANIZER, 'not connected');
        }

        $key = $this->cacheKey($connection);

        if (is_string($token = Cache::get($key))) {
            return $token;
        }

        $data = $this->tokenRequest($connection, [
            'grant_type' => 'refresh_token',
            'refresh_token' => (string) $connection->organizer_refresh_token,
        ]);

        $token = (string) $data['access_token'];
        Cache::put($key, $token, max(60, (int) ($data['expires_in'] ?? 3600) - 300));

        return $token;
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
        ]);
    }

    public function forget(MeetingConnection $connection): void
    {
        Cache::forget($this->cacheKey($connection));
    }

    /**
     * Calls one of Google's APIs as the organizer. Retries when Google
     * asks to slow down, waiting as long as it says.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>|string  $query  a string keeps repeated names (sources=a&sources=b)
     * @return array<string, mixed>
     */
    public function send(string $method, string $url, string $token, array $body = [], array|string $query = []): array
    {
        if (! preg_match('#^https://[a-z0-9.-]+\.googleapis\.com/#', $url)) {
            throw new \InvalidArgumentException('Not a Google API address.');
        }

        if (is_string($query) && $query !== '') {
            $url .= (str_contains($url, '?') ? '&' : '?').$query;
            $query = [];
        }

        for ($try = 1; ; $try++) {
            try {
                $request = $this->http()->withToken($token);
                $response = match (strtoupper($method)) {
                    // No query option at all when it's in the address: an
                    // empty one would wipe the address's own.
                    'GET' => is_array($query) && $query !== [] ? $request->get($url, $query) : $request->get($url),
                    // Google wants a JSON object, even an empty one.
                    'POST' => $request->withBody((string) json_encode((object) $body), 'application/json')->post($url),
                    default => throw new \InvalidArgumentException('Unsupported method '.$method),
                };
            } catch (ConnectionException) {
                throw new ProviderException(ProviderException::UNAVAILABLE, 'Google unreachable');
            }

            $throttled = in_array($response->status(), [429, 503], true) || $this->rateLimited($response);

            if ($throttled && $try < self::TRIES) {
                Sleep::for($this->retryAfter($response, $try))->seconds();

                continue;
            }

            if ($response->successful()) {
                return (array) ($response->json() ?? []);
            }

            throw new ProviderException(match (true) {
                $throttled => ProviderException::THROTTLED,
                $response->status() === 401 => ProviderException::ORGANIZER,
                $response->status() === 403 => ProviderException::PERMISSION,
                $response->status() === 404 => ProviderException::NOT_FOUND,
                $response->serverError() => ProviderException::UNAVAILABLE,
                default => ProviderException::REJECTED,
            }, 'HTTP '.$response->status().' '.$this->errorStatus($response));
        }
    }

    /**
     * Every page of a Google list.
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    public function all(string $url, string $token, string $itemsKey, array $query = [], int $maxPages = 5): array
    {
        $items = [];

        for ($page = 1; ; $page++) {
            $data = $this->send('GET', $url, $token, query: $query);

            foreach ((array) ($data[$itemsKey] ?? []) as $item) {
                $items[] = (array) $item;
            }

            $next = $data['nextPageToken'] ?? null;

            if (! is_string($next) || $next === '' || $page >= $maxPages) {
                return $items;
            }

            $query['pageToken'] = $next;
        }
    }

    /**
     * @param  array<string, string>  $form
     * @return array<string, mixed> with a string access_token
     */
    private function tokenRequest(MeetingConnection $connection, array $form): array
    {
        if (! $connection->isConfigured()) {
            throw new ProviderException(ProviderException::CREDENTIALS, 'not set up');
        }

        for ($try = 1; ; $try++) {
            try {
                $response = $this->http()->asForm()->post(self::TOKEN, [
                    'client_id' => (string) $connection->client_id,
                    'client_secret' => (string) $connection->client_secret,
                    ...$form,
                ]);
            } catch (ConnectionException) {
                throw new ProviderException(ProviderException::UNAVAILABLE, 'Google sign-in unreachable');
            }

            if (in_array($response->status(), [429, 503], true) && $try < self::TRIES) {
                Sleep::for($this->retryAfter($response, $try))->seconds();

                continue;
            }

            $data = (array) ($response->json() ?? []);

            if ($response->successful() && is_string($data['access_token'] ?? null)) {
                return $data;
            }

            $error = (string) ($data['error'] ?? '');

            // The organizer's grant no longer works: revoked, expired, the
            // password changed, or the account was suspended.
            if ($error === 'invalid_grant') {
                $this->forget($connection);

                throw new ProviderException(ProviderException::ORGANIZER, $error);
            }

            if ($response->serverError()) {
                throw new ProviderException(ProviderException::UNAVAILABLE, 'sign-in HTTP '.$response->status());
            }

            throw new ProviderException(
                in_array($error, ['invalid_client', 'unauthorized_client', 'invalid_request', 'deleted_client', 'disabled_client'], true)
                    ? ProviderException::CREDENTIALS
                    : ProviderException::REJECTED,
                $error,
            );
        }
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout(20)->connectTimeout(10);
    }

    /**
     * Some Google APIs say "slow down" with a 403 instead of a 429.
     */
    private function rateLimited(Response $response): bool
    {
        if ($response->status() !== 403) {
            return false;
        }

        $reason = $response->json('error.errors.0.reason');

        return $response->json('error.status') === 'RESOURCE_EXHAUSTED'
            || (is_string($reason) && str_contains(mb_strtolower($reason), 'ratelimitexceeded'));
    }

    private function retryAfter(Response $response, int $try): int
    {
        $header = $response->header('Retry-After');
        $seconds = is_numeric($header) ? (int) $header : 2 ** $try;

        return max(1, min(self::MAX_WAIT_SECONDS, $seconds));
    }

    private function errorStatus(Response $response): string
    {
        $status = $response->json('error.status');

        return is_string($status) ? mb_substr($status, 0, 80) : '';
    }

    /**
     * Per company and per set of details: new details mean new tokens.
     */
    private function cacheKey(MeetingConnection $connection): string
    {
        $fingerprint = hash('sha256', implode('|', [
            $connection->client_id, $connection->client_secret, $connection->organizer_account_id,
        ]));

        return 'meetings:google:'.$connection->company_id.':organizer:'.substr($fingerprint, 0, 16);
    }
}
