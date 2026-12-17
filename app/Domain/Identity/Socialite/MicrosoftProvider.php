<?php

namespace App\Domain\Identity\Socialite;

use GuzzleHttp\RequestOptions;
use Illuminate\Support\Arr;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

/**
 * "Sign in with Microsoft" (work, school and personal accounts) through the
 * Microsoft identity platform v2 endpoints and Microsoft Graph.
 *
 * Kept in the app instead of adding a third-party package: it is the
 * standard OAuth 2 code flow and needs only these endpoints.
 */
class MicrosoftProvider extends AbstractProvider implements ProviderInterface
{
    /** @var list<string> */
    protected $scopes = ['openid', 'profile', 'email', 'User.Read'];

    protected $scopeSeparator = ' ';

    protected function tenant(): string
    {
        return (string) config('services.microsoft.tenant', 'common');
    }

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase(
            'https://login.microsoftonline.com/'.$this->tenant().'/oauth2/v2.0/authorize',
            $state,
        );
    }

    protected function getTokenUrl(): string
    {
        return 'https://login.microsoftonline.com/'.$this->tenant().'/oauth2/v2.0/token';
    }

    /**
     * @param  string  $token
     * @return array<string, mixed>
     */
    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->get('https://graph.microsoft.com/v1.0/me', [
            RequestOptions::HEADERS => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$token,
            ],
            RequestOptions::QUERY => [
                '$select' => 'id,displayName,mail,userPrincipalName',
            ],
        ]);

        return (array) json_decode((string) $response->getBody(), true);
    }

    /**
     * @param  array<string, mixed>  $user
     */
    protected function mapUserToObject(array $user): User
    {
        $email = Arr::get($user, 'mail') ?: Arr::get($user, 'userPrincipalName');

        return (new User)->setRaw($user)->map([
            'id' => Arr::get($user, 'id'),
            'nickname' => null,
            'name' => Arr::get($user, 'displayName'),
            'email' => is_string($email) && str_contains($email, '@') ? $email : null,
            'avatar' => null,
        ]);
    }
}
