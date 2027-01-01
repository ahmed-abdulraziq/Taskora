<?php

use App\Http\Controllers\Platform\PlatformCompanyController;
use App\Http\Controllers\Platform\PlatformController;
use App\Http\Controllers\Platform\PlatformMarketController;
use App\Http\Controllers\Platform\PlatformUserController;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\RequirePasswordIfSet;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| The platform admin panel (T-605)
|--------------------------------------------------------------------------
|
| For the people who run Taskora, not for companies: super admins only
| (set with `php artisan taskora:super-admin`), with two-factor sign-in on
| and the password confirmed. Everyone else gets a 404. Every change made
| here is logged in platform_audit_logs.
|
*/

Route::prefix('admin')
    ->name('platform.')
    ->middleware(['auth', 'verified', EnsureSuperAdmin::class, RequirePasswordIfSet::class])
    ->group(function () {
        Route::get('/', [PlatformController::class, 'overview'])->name('overview');
        Route::get('log', [PlatformController::class, 'log'])->name('log');

        Route::get('companies', [PlatformCompanyController::class, 'index'])->name('companies.index');
        Route::get('companies/{platformCompany}', [PlatformCompanyController::class, 'show'])->whereNumber('platformCompany')->name('companies.show');
        Route::put('companies/{platformCompany}/limits', [PlatformCompanyController::class, 'limits'])->whereNumber('platformCompany')->name('companies.limits');
        Route::post('companies/{platformCompany}/suspension', [PlatformCompanyController::class, 'suspend'])->whereNumber('platformCompany')->name('companies.suspend');
        Route::delete('companies/{platformCompany}/suspension', [PlatformCompanyController::class, 'restore'])->whereNumber('platformCompany')->name('companies.restore');

        // The freelancer marketplace: reports, and who asked for a badge.
        Route::get('market', [PlatformMarketController::class, 'index'])->name('market.index');
        Route::post('market/reports/{report}/close', [PlatformMarketController::class, 'close'])->whereNumber('report')->name('market.close');
        Route::post('market/{type}/{id}/visibility', [PlatformMarketController::class, 'visibility'])->whereIn('type', ['profile', 'project'])->whereNumber('id')->name('market.visibility');
        Route::post('market/verifications/{profile}', [PlatformMarketController::class, 'verification'])->whereNumber('profile')->name('market.verification');

        Route::get('users', [PlatformUserController::class, 'index'])->name('users.index');
        Route::post('users/{platformUser}/suspension', [PlatformUserController::class, 'suspend'])->whereNumber('platformUser')->name('users.suspend');
        Route::delete('users/{platformUser}/suspension', [PlatformUserController::class, 'restore'])->whereNumber('platformUser')->name('users.restore');
    });
