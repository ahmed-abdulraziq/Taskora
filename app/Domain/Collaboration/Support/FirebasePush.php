<?php

namespace App\Domain\Collaboration\Support;

use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Firebase Cloud Messaging (T-705), which reaches Android phones itself
 * and iPhones through Apple.
 * https://firebase.google.com/docs/reference/fcm/rest/v1/projects.messages
 */
class FirebasePush
{
    /** What an app's installation id looks like. */
    public const TOKEN = '/^[A-Za-z0-9_\-]{16,64}$/';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** Google's sign-ins last an hour. */
    private const KEEP_SECONDS = 3000;

    /** @var array{project_id: string, client_email: string, private_key: string}|null */
    private ?array $account = null;

    /**
     * Push one message to one phone.
     *
     * A busy or unreachable service is tried again here and then given up
     * on, so that a retried job never shows the other phones the same
     * thing twice.
     *
     * @param  array<string, mixed>  $message
     * @return bool false when the app is no longer on the phone
     */
    public function send(string $token, array $message): bool
    {
        $url = config('taskora.push.url').'/v1/projects/'.$this->account()['project_id'].'/messages:send';

        try {
            Http::timeout((int) config('taskora.push.timeout'))
                ->withToken($this->accessToken())
                ->retry([500, 2000], when: fn (Throwable $e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)))
                ->post($url, ['message' => ['fid' => $token, ...$message]]);
        } catch (RequestException $e) {
            if ($this->isGone($e)) {
                return false;
            }

            Log::warning('A push notification was not delivered.', [
                'status' => $e->response->status(),
                'error' => $e->response->json('error.message'),
            ]);
        } catch (ConnectionException $e) {
            Log::warning('A push notification was not delivered.', ['error' => $e->getMessage()]);
        }

        return true;
    }

    private function isGone(RequestException $e): bool
    {
        return in_array('UNREGISTERED', array_column((array) $e->response->json('error.details'), 'errorCode'), true);
    }

    /**
     * Signs in as the Firebase project's service account (RFC 7523).
     */
    public function accessToken(): string
    {
        $account = $this->account();

        return Cache::remember('firebase-push:'.sha1($account['client_email']), self::KEEP_SECONDS, function () use ($account) {
            $url = (string) config('taskora.push.sign_in_url');
            $now = now()->getTimestamp();

            $token = Http::asForm()
                ->timeout((int) config('taskora.push.timeout'))
                ->post($url, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => JWT::encode([
                        'iss' => $account['client_email'],
                        'scope' => self::SCOPE,
                        'aud' => $url,
                        'iat' => $now,
                        'exp' => $now + 3600,
                    ], $account['private_key'], 'RS256'),
                ])->throw()->json('access_token');

            return is_string($token) ? $token : throw new RuntimeException('Google gave no access token for Firebase.');
        });
    }

    /**
     * The service account's key file, as Firebase gives it.
     *
     * @return array{project_id: string, client_email: string, private_key: string}
     */
    private function account(): array
    {
        if ($this->account !== null) {
            return $this->account;
        }

        $path = (string) config('taskora.push.credentials');
        $account = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($account) || ! isset($account['project_id'], $account['client_email'], $account['private_key'])) {
            throw new RuntimeException('Push notifications are on, but FIREBASE_CREDENTIALS is not the path of a service account key file.');
        }

        return $this->account = [
            'project_id' => (string) $account['project_id'],
            'client_email' => (string) $account['client_email'],
            'private_key' => (string) $account['private_key'],
        ];
    }
}
