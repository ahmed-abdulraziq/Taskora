<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\PushDevice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Notes where to push a signed-in phone's notifications (T-705). A phone
 * has one owner at a time: when someone else signs in on it, it stops
 * getting the previous person's notifications.
 */
class RegisterPushDevice
{
    public function handle(User $user, PersonalAccessToken $session, string $token, string $platform): PushDevice
    {
        return DB::transaction(function () use ($user, $session, $token, $platform) {
            PushDevice::query()
                ->where('token', $token)
                ->where('personal_access_token_id', '!=', $session->getKey())
                ->delete();

            return PushDevice::query()->updateOrCreate(
                ['personal_access_token_id' => $session->getKey()],
                ['user_id' => $user->id, 'token' => $token, 'platform' => $platform],
            );
        });
    }
}
