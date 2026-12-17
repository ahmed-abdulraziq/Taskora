<?php

namespace App\Domain\Shared\Actions;

use App\Domain\Shared\Enums\Locale;
use App\Models\User;

/**
 * Saves the interface language a user picked.
 *
 * Used by both the web app (Http\Controllers\LocaleController) and the
 * mobile API (Http\Controllers\Api\V1\MeController), so the rule lives here
 * and never in a controller.
 */
class UpdateUserLocale
{
    public function handle(User $user, Locale $locale): User
    {
        $user->forceFill(['locale' => $locale->value])->save();

        return $user;
    }
}
