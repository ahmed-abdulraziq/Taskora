<?php

namespace App\Domain\Files\Storage;

use App\Domain\Files\Enums\StorageProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * The platform's own app with each service people sign in to (Google,
 * Microsoft, Dropbox, Box), from config/taskora.php. One app serves every
 * company: each signs in with its own account and gets its own tokens. A
 * service without an app shows as "coming soon".
 */
class SignInApps
{
    /** Only the files Taskora makes itself, not the rest of the drive. */
    public const GOOGLE_SCOPE = 'https://www.googleapis.com/auth/drive.file';

    public function ready(StorageProvider $provider): bool
    {
        return ! $provider->signsIn() || (filled($this->app($provider)['client_id'] ?? null) && filled($this->app($provider)['client_secret'] ?? null));
    }

    /**
     * @param  bool  $site  whether files go to a SharePoint site, which needs a wider permission
     */
    public function authorizationUrl(StorageProvider $provider, string $state, string $redirectUri, bool $site = false): string
    {
        $extra = match ($provider) {
            StorageProvider::GoogleDrive => ['scope' => self::GOOGLE_SCOPE, 'access_type' => 'offline', 'prompt' => 'consent'],
            StorageProvider::OneDrive => ['scope' => 'offline_access User.Read '.($site ? 'Sites.ReadWrite.All' : 'Files.ReadWrite'), 'prompt' => 'select_account'],
            StorageProvider::Dropbox => ['scope' => 'account_info.read files.content.write files.content.read', 'token_access_type' => 'offline'],
            default => [],
        };

        return $this->endpoints($provider)[0].'?'.http_build_query([
            'client_id' => $this->app($provider)['client_id'] ?? '',
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'state' => $state,
            ...$extra,
        ]);
    }

    /**
     * Trades the sign-in's code for tokens.
     *
     * @return array{access_token: string, refresh_token: string, expires_at: int}
     */
    public function exchange(StorageProvider $provider, string $code, string $redirectUri): array
    {
        $data = $this->token($provider, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri]);

        // Google lets people untick a permission while signing in.
        if ($provider === StorageProvider::GoogleDrive && ! in_array(self::GOOGLE_SCOPE, explode(' ', (string) ($data['scope'] ?? '')), true)) {
            throw new StorageException(StorageException::PERMISSION, 'scope not granted');
        }

        return $this->tokens($data, '');
    }

    /**
     * Fresh tokens. Microsoft and Box replace the refresh token too, and
     * Box's old one stops working at once.
     *
     * @return array{access_token: string, refresh_token: string, expires_at: int}
     */
    public function refresh(StorageProvider $provider, string $refreshToken): array
    {
        return $this->tokens($this->token($provider, ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]), $refreshToken);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{access_token: string, refresh_token: string, expires_at: int}
     */
    private function tokens(array $data, string $refreshToken): array
    {
        $refreshToken = (string) ($data['refresh_token'] ?? $refreshToken);

        if ($refreshToken === '') {
            throw new StorageException(StorageException::CREDENTIALS, 'no refresh token');
        }

        return [
            'access_token' => (string) $data['access_token'],
            'refresh_token' => $refreshToken,
            'expires_at' => now()->getTimestamp() + (int) ($data['expires_in'] ?? 3600),
        ];
    }

    /**
     * @param  array<string, string>  $form
     * @return array<string, mixed>
     */
    private function token(StorageProvider $provider, array $form): array
    {
        $app = $this->app($provider);

        try {
            $response = Http::asForm()->acceptJson()->timeout(20)->connectTimeout(10)->post($this->endpoints($provider)[1], [
                'client_id' => (string) ($app['client_id'] ?? ''),
                'client_secret' => (string) ($app['client_secret'] ?? ''),
                ...$form,
            ]);
        } catch (ConnectionException) {
            throw new StorageException(StorageException::UNAVAILABLE, $provider->value.' sign-in unreachable');
        }

        $data = (array) ($response->json() ?? []);

        if ($response->successful() && is_string($data['access_token'] ?? null)) {
            return $data;
        }

        $error = is_string($data['error'] ?? null) ? mb_substr($data['error'], 0, 60) : '';

        throw new StorageException(match (true) {
            $response->status() === 429 => StorageException::THROTTLED,
            $response->serverError() => StorageException::UNAVAILABLE,
            // The platform's own app is set up wrong: not the company's to fix.
            in_array($error, ['invalid_client', 'unauthorized_client'], true) => StorageException::REJECTED,
            default => StorageException::CREDENTIALS,
        }, $provider->value.' sign-in '.$error);
    }

    /**
     * @return array{0: string, 1: string} where to sign in, and where codes become tokens
     */
    private function endpoints(StorageProvider $provider): array
    {
        return match ($provider) {
            StorageProvider::GoogleDrive => ['https://accounts.google.com/o/oauth2/v2/auth', 'https://oauth2.googleapis.com/token'],
            StorageProvider::OneDrive => ['https://login.microsoftonline.com/common/oauth2/v2.0/authorize', 'https://login.microsoftonline.com/common/oauth2/v2.0/token'],
            StorageProvider::Dropbox => ['https://www.dropbox.com/oauth2/authorize', 'https://api.dropboxapi.com/oauth2/token'],
            StorageProvider::Box => ['https://account.box.com/api/oauth2/authorize', 'https://api.box.com/oauth2/token'],
            default => throw new InvalidArgumentException($provider->value.' has no sign-in.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function app(StorageProvider $provider): array
    {
        return (array) config('taskora.storage.apps.'.$provider->value, []);
    }
}
