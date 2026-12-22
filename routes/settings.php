<?php

use App\Http\Controllers\Settings\ConnectedAccountsController;
use App\Http\Controllers\Settings\DevicesController;
use App\Http\Controllers\Settings\NotificationSettingsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Middleware\RequirePasswordIfSet;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePasswordIfSet::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/connected-accounts', [ConnectedAccountsController::class, 'edit'])->name('connected-accounts.edit');
    Route::delete('settings/connected-accounts/{provider}', [ConnectedAccountsController::class, 'destroy'])->name('connected-accounts.destroy');

    Route::get('settings/devices', [DevicesController::class, 'edit'])->name('devices.edit');
    Route::delete('settings/devices', [DevicesController::class, 'destroyAll'])->name('devices.destroy-all');
    Route::delete('settings/devices/{token}', [DevicesController::class, 'destroy'])->whereNumber('token')->name('devices.destroy');

    Route::get('settings/notifications', [NotificationSettingsController::class, 'edit'])->name('notification-settings.edit');
    Route::put('settings/notifications', [NotificationSettingsController::class, 'update'])->name('notification-settings.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
