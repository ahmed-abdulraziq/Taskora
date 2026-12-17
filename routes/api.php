<?php

use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Middleware\SetCurrentCompany;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Taskora API, version 1
|--------------------------------------------------------------------------
|
| Everything the web app can do is also reachable here, for the mobile app
| and integrations. Requests authenticate with a Sanctum token sent as
| "Authorization: Bearer <token>", and pick a language with Accept-Language.
| Endpoints inside a company take its slug in the "X-Company" header.
|
*/

Route::prefix('v1')->name('api.v1.')->middleware('throttle:api')->group(function () {
    Route::get('ping', fn () => ['status' => 'ok', 'version' => 'v1'])->name('ping');

    Route::post('auth/token', [AuthTokenController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('auth.token.store');

    Route::middleware('auth:sanctum')->group(function () {
        Route::delete('auth/token', [AuthTokenController::class, 'destroy'])->name('auth.token.destroy');

        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::patch('me/locale', [MeController::class, 'updateLocale'])->name('me.locale.update');

        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::post('companies', [CompanyController::class, 'store'])
            ->middleware(['verified', 'throttle:companies'])
            ->name('companies.store');

        Route::middleware(SetCurrentCompany::class)->group(function () {
            Route::get('company', [CompanyController::class, 'current'])->name('company.show');
            Route::get('members', [MemberController::class, 'index'])->name('members.index');
            Route::post('invitations', [MemberController::class, 'invite'])
                ->middleware('throttle:invitations')
                ->name('invitations.store');
            Route::get('departments', [MemberController::class, 'departments'])->name('departments.index');
        });
    });
});
