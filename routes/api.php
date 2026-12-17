<?php

use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ProjectSetupController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\TeamController;
use App\Http\Controllers\Api\V1\TimeController;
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

            Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
            Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
            Route::patch('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
            Route::delete('teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');

            // Projects are addressed by key: /api/v1/projects/VTX.
            Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
            Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
            Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
            Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
            Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
            Route::post('projects/{project}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
            Route::delete('projects/{project}/archive', [ProjectController::class, 'restore'])->name('projects.restore');
            Route::put('projects/{project}/members/{user}', [ProjectController::class, 'setMember'])->name('projects.members.update');
            Route::delete('projects/{project}/members/{user}', [ProjectController::class, 'removeMember'])->name('projects.members.destroy');

            Route::scopeBindings()->group(function () {
                Route::get('projects/{project}/statuses', [ProjectSetupController::class, 'statuses'])->name('projects.statuses.index');
                Route::post('projects/{project}/statuses', [ProjectSetupController::class, 'storeStatus'])->name('projects.statuses.store');
                Route::patch('projects/{project}/statuses/{status}', [ProjectSetupController::class, 'updateStatus'])->name('projects.statuses.update');
                Route::delete('projects/{project}/statuses/{status}', [ProjectSetupController::class, 'destroyStatus'])->name('projects.statuses.destroy');
                Route::get('projects/{project}/labels', [ProjectSetupController::class, 'labels'])->name('projects.labels.index');
                Route::post('projects/{project}/labels', [ProjectSetupController::class, 'storeLabel'])->name('projects.labels.store');
                Route::patch('projects/{project}/labels/{label}', [ProjectSetupController::class, 'updateLabel'])->name('projects.labels.update');
                Route::delete('projects/{project}/labels/{label}', [ProjectSetupController::class, 'destroyLabel'])->name('projects.labels.destroy');

                Route::get('projects/{project}/tasks', [TaskController::class, 'index'])->name('projects.tasks.index');
                Route::post('projects/{project}/tasks', [TaskController::class, 'store'])->name('projects.tasks.store');
                Route::delete('tasks/{task}/dependencies/{blocker}', [TaskController::class, 'removeDependency'])->name('tasks.dependencies.destroy');
            });

            Route::get('my-tasks', [TaskController::class, 'mine'])->name('my-tasks.index');
            Route::get('tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
            Route::patch('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
            Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
            Route::post('tasks/{task}/move', [TaskController::class, 'move'])->name('tasks.move');
            Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
            Route::post('tasks/{task}/dependencies', [TaskController::class, 'addDependency'])->name('tasks.dependencies.store');

            Route::get('dashboard', DashboardController::class)->name('dashboard');

            // Time tracking.
            Route::get('timer', [TimeController::class, 'timer'])->name('timer.show');
            Route::post('timer', [TimeController::class, 'start'])->name('timer.start');
            Route::delete('timer', [TimeController::class, 'stop'])->name('timer.stop');
            Route::get('time-entries', [TimeController::class, 'index'])->name('time-entries.index');
            Route::post('time-entries', [TimeController::class, 'store'])->name('time-entries.store');
            Route::patch('time-entries/{timeEntry}', [TimeController::class, 'update'])->name('time-entries.update');
            Route::delete('time-entries/{timeEntry}', [TimeController::class, 'destroy'])->name('time-entries.destroy');
            Route::get('timesheet', [TimeController::class, 'week'])->name('timesheet.show');
            Route::put('timesheet/cells', [TimeController::class, 'cell'])->name('timesheet.cell');
            Route::post('timesheet/submit', [TimeController::class, 'submit'])->name('timesheet.submit');
            Route::get('time-reports', [TimeController::class, 'report'])->name('time-reports.show');

            Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
            Route::post('timesheets/{timesheet}/approve', [ApprovalController::class, 'approve'])->name('timesheets.approve');
            Route::post('timesheets/{timesheet}/reject', [ApprovalController::class, 'reject'])->name('timesheets.reject');
            Route::post('timesheets/{timesheet}/reopen', [ApprovalController::class, 'reopen'])->name('timesheets.reopen');
        });
    });
});
