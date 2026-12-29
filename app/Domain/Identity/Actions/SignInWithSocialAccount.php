<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Data\SocialProfile;
use App\Domain\Identity\Exceptions\SocialSignInException;
use App\Domain\Identity\Models\SocialAccount;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds or creates the Taskora user for a Google or Microsoft sign-in.
 *
 * 1. The provider account is already linked: that user.
 * 2. A user with the same email exists: linked to it, but only when the
 *    provider proves the email belongs to this person (see
 *    SocialProvider::trustsEmailFor). Otherwise the person signs in the
 *    usual way and links the account from their settings.
 * 3. Nobody has that email: a new user with the name, email and photo,
 *    and no password.
 */
class SignInWithSocialAccount
{
    public function handle(SocialProfile $profile): User
    {
        $account = SocialAccount::query()
            ->where('provider', $profile->provider)
            ->where('provider_user_id', $profile->id)
            ->first();

        if ($account) {
            $account->forceFill([
                'email' => $profile->email ?? $account->email,
                'avatar_url' => $profile->avatarUrl ?? $account->avatar_url,
                'last_used_at' => now(),
            ])->save();

            return $account->user;
        }

        if (! $profile->email) {
            throw new SocialSignInException('no_email', $profile->provider->label());
        }

        $trusted = $profile->provider->trustsEmailFor($profile->emailVerified);
        $existing = User::query()->where('email', Str::lower($profile->email))->first()
            ?? User::query()->where('email', $profile->email)->first();

        if ($existing) {
            if (! $trusted) {
                throw new SocialSignInException('link_required', $profile->provider->label());
            }

            $verified = ! $existing->hasVerifiedEmail();

            DB::transaction(function () use ($existing, $profile) {
                if (! $existing->hasVerifiedEmail()) {
                    $existing->markEmailAsVerified();
                }

                $this->link($existing, $profile);
            });

            // The provider just proved the email: companies that let its
            // domain in can take them now (T-119).
            if ($verified) {
                event(new Verified($existing));
            }

            return $existing;
        }

        $user = DB::transaction(function () use ($profile, $trusted) {
            $user = new User;
            $user->forceFill([
                'name' => $profile->name ?: Str::before((string) $profile->email, '@'),
                'email' => Str::lower((string) $profile->email),
                'avatar_url' => $profile->avatarUrl,
                'password' => null,
                'email_verified_at' => $trusted ? now() : null,
            ])->save();
            // The sign-in buttons say that continuing accepts the terms (T-602).
            $user->recordTermsAccepted();

            $this->link($user, $profile);

            return $user;
        });

        if ($trusted) {
            event(new Verified($user));
        }

        return $user;
    }

    private function link(User $user, SocialProfile $profile): void
    {
        $user->socialAccounts()->create([
            'provider' => $profile->provider,
            'provider_user_id' => $profile->id,
            'email' => $profile->email,
            'avatar_url' => $profile->avatarUrl,
            'last_used_at' => now(),
        ]);

        if (! $user->avatar_url && $profile->avatarUrl) {
            $user->forceFill(['avatar_url' => $profile->avatarUrl])->save();
        }
    }
}
