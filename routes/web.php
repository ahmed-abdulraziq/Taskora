<?php

use App\Domain\Companies\Support\CompanySlug;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Companies\CompanyController;
use App\Http\Controllers\Companies\DashboardController;
use App\Http\Controllers\Companies\DepartmentController;
use App\Http\Controllers\Companies\InvitationController;
use App\Http\Controllers\Companies\MemberController;
use App\Http\Controllers\Companies\TeamController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Projects\MyTasksController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\ProjectSettingsController;
use App\Http\Controllers\Projects\TaskController;
use App\Http\Controllers\Time\ApprovalController;
use App\Http\Controllers\Time\TimeEntryController;
use App\Http\Controllers\Time\TimeTrackerController;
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

        // Teams and workload.
        Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
        Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
        Route::patch('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
        Route::delete('teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');

        // Projects: /acme/projects/VTX (list) and /acme/projects/VTX/board.
        Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
        Route::get('projects/{project}/board', [ProjectController::class, 'show'])->name('projects.board');
        Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
        Route::post('projects/{project}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
        Route::delete('projects/{project}/archive', [ProjectController::class, 'restore'])->name('projects.restore');

        Route::get('projects/{project}/settings', [ProjectSettingsController::class, 'edit'])->name('projects.settings');
        Route::post('projects/{project}/members', [ProjectSettingsController::class, 'addMember'])->name('projects.members.store');
        Route::patch('projects/{project}/members/{user}', [ProjectSettingsController::class, 'updateMember'])
            ->withoutScopedBindings()->name('projects.members.update');
        Route::delete('projects/{project}/members/{user}', [ProjectSettingsController::class, 'removeMember'])
            ->withoutScopedBindings()->name('projects.members.destroy');
        Route::post('projects/{project}/statuses', [ProjectSettingsController::class, 'storeStatus'])->name('projects.statuses.store');
        Route::post('projects/{project}/statuses/reorder', [ProjectSettingsController::class, 'reorderStatuses'])->name('projects.statuses.reorder');
        Route::patch('projects/{project}/statuses/{status}', [ProjectSettingsController::class, 'updateStatus'])->name('projects.statuses.update');
        Route::delete('projects/{project}/statuses/{status}', [ProjectSettingsController::class, 'destroyStatus'])->name('projects.statuses.destroy');
        Route::post('projects/{project}/labels', [ProjectSettingsController::class, 'storeLabel'])->name('projects.labels.store');
        Route::patch('projects/{project}/labels/{label}', [ProjectSettingsController::class, 'updateLabel'])->name('projects.labels.update');
        Route::delete('projects/{project}/labels/{label}', [ProjectSettingsController::class, 'destroyLabel'])->name('projects.labels.destroy');

        // Tasks.
        Route::post('projects/{project}/tasks', [TaskController::class, 'store'])->name('tasks.store');
        Route::post('projects/{project}/tasks/reorder', [TaskController::class, 'reorder'])->name('tasks.reorder');
        Route::patch('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
        Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
        Route::post('tasks/{task}/move', [TaskController::class, 'move'])->name('tasks.move');
        Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
        Route::post('tasks/{task}/dependencies', [TaskController::class, 'addDependency'])->name('tasks.dependencies.store');
        Route::delete('tasks/{task}/dependencies/{blocker}', [TaskController::class, 'removeDependency'])->name('tasks.dependencies.destroy');

        Route::get('my-tasks', MyTasksController::class)->name('my-tasks.index');

        // Time tracking: the timer, entries, the weekly timesheet and its approval.
        Route::get('time-tracker', [TimeTrackerController::class, 'show'])->name('time.index');
        Route::get('time-tracker/export', [TimeTrackerController::class, 'export'])->name('time.export');
        Route::post('time/timer', [TimeEntryController::class, 'start'])->name('time.timer.start');
        Route::delete('time/timer', [TimeEntryController::class, 'stop'])->name('time.timer.stop');
        Route::post('time/entries', [TimeEntryController::class, 'store'])->name('time.entries.store');
        Route::patch('time/entries/{timeEntry}', [TimeEntryController::class, 'update'])->name('time.entries.update');
        Route::delete('time/entries/{timeEntry}', [TimeEntryController::class, 'destroy'])->name('time.entries.destroy');
        Route::put('time/timesheet/cell', [TimeEntryController::class, 'cell'])->name('time.timesheet.cell');
        Route::post('time/timesheet/submit', [TimeEntryController::class, 'submit'])->name('time.timesheet.submit');

        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('timesheets/{timesheet}/approve', [ApprovalController::class, 'approve'])->name('timesheets.approve');
        Route::post('timesheets/{timesheet}/reject', [ApprovalController::class, 'reject'])->name('timesheets.reject');
        Route::post('timesheets/{timesheet}/reopen', [ApprovalController::class, 'reopen'])->name('timesheets.reopen');

        // Placeholders for the main menu; each one is built in a later phase.
        Route::inertia('calendar', 'coming-soon', ['section' => 'calendar'])->name('calendar.index');
    });
