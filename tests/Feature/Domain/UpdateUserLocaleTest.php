<?php

use App\Domain\Shared\Actions\UpdateUserLocale;
use App\Domain\Shared\Enums\Locale;
use App\Models\User;

it('stores the chosen locale on the user', function () {
    $user = User::factory()->create(['locale' => null]);

    app(UpdateUserLocale::class)->handle($user, Locale::English);

    expect($user->fresh()->locale)->toBe('en');
});
