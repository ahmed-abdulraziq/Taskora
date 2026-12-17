<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Data\SocialProfile;
use App\Domain\Identity\Exceptions\SocialSignInException;
use App\Domain\Identity\Models\SocialAccount;
use App\Models\User;

/**
 * Links a Google or Microsoft account to a user who is already signed in
 * (from Settings > Connected accounts). The email may differ from the
 * user's own: being signed in is the proof.
 */
class LinkSocialAccount
{
    public function handle(User $user, SocialProfile $profile): SocialAccount
    {
        $taken = SocialAccount::query()
            ->where('provider', $profile->provider)
            ->where('provider_user_id', $profile->id)
            ->first();

        if ($taken && $taken->user_id !== $user->id) {
            throw new SocialSignInException('already_linked_elsewhere', $profile->provider->label());
        }

        if ($taken) {
            return $taken;
        }

        if ($user->socialAccounts()->where('provider', $profile->provider)->exists()) {
            throw new SocialSignInException('provider_already_linked', $profile->provider->label());
        }

        return $user->socialAccounts()->create([
            'provider' => $profile->provider,
            'provider_user_id' => $profile->id,
            'email' => $profile->email,
            'avatar_url' => $profile->avatarUrl,
            'last_used_at' => now(),
        ]);
    }
}
