<?php

use App\Domain\Companies\Support\CompanySlug;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Companies\CompanyController;
use App\Http\Controllers\Companies\DashboardController;
use App\Http\Controllers\Companies\DepartmentController;
use App\Http\Controllers\Companies\InvitationController;
use App\Http\Controllers\Companies\MemberController;
use App\Http\Controllers\LocaleController;
use App\Http\Middleware\SetCurrentCompany;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::post('locale', [LocaleController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('locale.update');

// Sign in (or link an account) with Google or Microsoft.
Route::middleware('throttle:social')->group(function () {
    Route::get('auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('social.redirect');
    Route::get('auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('social.callback');
});

// The link in an invitation email. Open to guests.
Route::get('invitations/{token}', [InvitationController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('invitations.show');

Route::middleware(['auth', 'verified'])->group(function () {
    // Opens the last company used, or onboarding when there is none.
    Route::get('dashboard', [DashboardController::class, 'redirect'])->name('dashboard');

    Route::get('onboarding', [CompanyController::class, 'create'])->name('onboarding');
    Route::post('companies', [CompanyController::class, 'store'])
        ->middleware('throttle:companies')
        ->name('companies.store');

    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])
        ->middleware('throttle:10,1')
        ->name('invitations.accept');
    Route::post('invitations/pending/{invitation}/accept', [InvitationController::class, 'acceptPending'])
        ->whereNumber('invitation')
        ->middleware('throttle:10,1')
        ->name('invitations.accept-pending');
});

require __DIR__.'/settings.php';

/*
|--------------------------------------------------------------------------
| Inside a company: /{company-slug}/...
|--------------------------------------------------------------------------
|
| SetCurrentCompany checks membership and scopes every company-owned model
| to this company. Child models are looked up through the company, so an id
| from another company is a 404.
|
*/

Route::prefix('{company}')
    ->where(['company' => CompanySlug::PATTERN])
    ->middleware(['auth', 'verified', SetCurrentCompany::class])
    ->scopeBindings()
    ->group(function () {
        Route::get('dashboard', [DashboardController::class, 'show'])->name('company.dashboard');

        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::patch('members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
        Route::post('members/{member}/transfer-ownership', [MemberController::class, 'transfer'])->name('members.transfer');

        Route::post('invitations', [InvitationController::class, 'store'])
            ->middleware('throttle:invitations')
            ->name('invitations.store');
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');

        Route::get('departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::patch('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
        Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

        Route::get('company', [CompanyController::class, 'edit'])->name('company.edit');
        Route::post('company', [CompanyController::class, 'update'])->name('company.update');

        // Placeholders for the main menu; each one is built in a later phase.
        Route::inertia('teams', 'coming-soon', ['section' => 'teams'])->name('teams.index');
        Route::inertia('calendar', 'coming-soon', ['section' => 'calendar'])->name('calendar.index');
        Route::inertia('time-tracker', 'coming-soon', ['section' => 'time'])->name('time.index');
        Route::inertia('my-tasks', 'coming-soon', ['section' => 'myTasks'])->name('my-tasks.index');
    });
