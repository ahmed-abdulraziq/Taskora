<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Identity\Exceptions\SocialSignInException;
use App\Models\User;

/**
 * Removes a linked Google or Microsoft account, unless it is the user's last
 * way to sign in (no password, no passkey, no other linked account).
 */
class UnlinkSocialAccount
{
    public function handle(User $user, SocialProvider $provider): void
    {
        $account = $user->socialAccounts()->where('provider', $provider)->first();

        if (! $account) {
            return;
        }

        $otherMethods = ($user->hasPassword() ? 1 : 0)
            + $user->passkeys()->count()
            + $user->socialAccounts()->where('provider', '!=', $provider)->count();

        if ($otherMethods === 0) {
            throw new SocialSignInException('last_method', $provider->label());
        }

        $account->delete();
    }
}
