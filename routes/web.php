<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::inertia('/', 'welcome', [
    'canRegister' => Features::enabled(Features::registration()),
])->name('home');

Route::post('locale', [LocaleController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // Placeholders for the main menu; each one is built in a later phase.
    Route::inertia('teams', 'coming-soon', ['section' => 'teams'])->name('teams.index');
    Route::inertia('calendar', 'coming-soon', ['section' => 'calendar'])->name('calendar.index');
    Route::inertia('time-tracker', 'coming-soon', ['section' => 'time'])->name('time.index');
    Route::inertia('my-tasks', 'coming-soon', ['section' => 'myTasks'])->name('my-tasks.index');
});

require __DIR__.'/settings.php';
