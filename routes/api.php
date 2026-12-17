<?php

use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\MeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Taskora API, version 1
|--------------------------------------------------------------------------
|
| Everything the web app can do is also reachable here, for the mobile app
| and integrations. Requests authenticate with a Sanctum token sent as
| "Authorization: Bearer <token>", and pick a language with Accept-Language.
|
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('ping', fn () => ['status' => 'ok', 'version' => 'v1'])->name('ping');

    Route::post('auth/token', [AuthTokenController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('auth.token.store');

    Route::middleware('auth:sanctum')->group(function () {
        Route::delete('auth/token', [AuthTokenController::class, 'destroy'])->name('auth.token.destroy');

        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::patch('me/locale', [MeController::class, 'updateLocale'])->name('me.locale.update');
    });
});
