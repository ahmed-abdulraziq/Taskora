<?php

use App\Http\Controllers\Settings\AccountDataController;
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

// An account its person asked to delete (T-603): signing in lands here.
Route::middleware(['auth'])->group(function () {
    Route::get('account/leaving', [AccountDataController::class, 'leaving'])->name('account.leaving');
    Route::post('account/keep', [AccountDataController::class, 'keep'])->middleware('throttle:10,1')->name('account.keep');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Everything Taskora holds about the person, as a ZIP (T-603).
    Route::post('settings/export', [AccountDataController::class, 'export'])->middleware('throttle:3,60')->name('profile.export');
    Route::get('settings/export/{export}', [AccountDataController::class, 'download'])->middleware('signed')->name('profile.export.download');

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
