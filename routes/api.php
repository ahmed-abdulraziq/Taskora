<?php

use App\Http\Controllers\Api\V1\AppController;
use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\AssetController;
use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\ClientPageController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\ErpAdvanceController;
use App\Http\Controllers\Api\V1\ErpAttendanceController;
use App\Http\Controllers\Api\V1\ErpAttendanceSetupController;
use App\Http\Controllers\Api\V1\ErpContractController;
use App\Http\Controllers\Api\V1\ErpController;
use App\Http\Controllers\Api\V1\ErpDocumentController;
use App\Http\Controllers\Api\V1\ErpExpenseController;
use App\Http\Controllers\Api\V1\ErpHomeWorkController;
use App\Http\Controllers\Api\V1\ErpLeadController;
use App\Http\Controllers\Api\V1\ErpLeaveController;
use App\Http\Controllers\Api\V1\ErpPayrollController;
use App\Http\Controllers\Api\V1\ErpSettlementController;
use App\Http\Controllers\Api\V1\ErpStockController;
use App\Http\Controllers\Api\V1\FileController;
use App\Http\Controllers\Api\V1\HandbookController;
use App\Http\Controllers\Api\V1\HiringController;
use App\Http\Controllers\Api\V1\JobApplicationController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MeetingController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PerformanceController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ProjectSetupController;
use App\Http\Controllers\Api\V1\ProjectTemplateController;
use App\Http\Controllers\Api\V1\RequestFormController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\StaffRequestController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\TeamController;
use App\Http\Controllers\Api\V1\TimeController;
use App\Http\Middleware\EnforceSignInRules;
use App\Http\Middleware\EnsureErpEnabled;
use App\Http\Middleware\EnsureStockEnabled;
use App\Http\Middleware\SetCurrentCompany;
use Illuminate\Broadcasting\BroadcastController;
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

    Route::get('app', AppController::class)->name('app.show');

    Route::post('auth/token', [AuthTokenController::class, 'store'])
        ->middleware('throttle:api-token')
        ->name('auth.token.store');

    // Back from signing in on the web, with a code (T-702).
    Route::post('auth/browser', [AuthTokenController::class, 'browser'])
        ->middleware('throttle:social')
        ->name('auth.browser');

    // The app's own Google or Microsoft sign-in sends its ID token here.
    Route::post('auth/{provider}', [AuthTokenController::class, 'social'])
        ->whereIn('provider', ['google', 'microsoft'])
        ->middleware('throttle:api-token')
        ->name('auth.social');

    Route::middleware('auth:sanctum')->group(function () {
        Route::delete('auth/token', [AuthTokenController::class, 'destroy'])->name('auth.token.destroy');
        Route::get('me/devices', [AuthTokenController::class, 'index'])->name('me.devices.index');
        Route::delete('me/devices/{token}', [AuthTokenController::class, 'revoke'])->whereNumber('token')->name('me.devices.destroy');

        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::patch('me/locale', [MeController::class, 'updateLocale'])->name('me.locale.update');

        Route::delete('me', [MeController::class, 'destroy'])->middleware('throttle:api-token')->name('me.destroy');
        Route::put('me/push-device', [MeController::class, 'savePushDevice'])->name('me.push-device.update');
        Route::delete('me/push-device', [MeController::class, 'removePushDevice'])->name('me.push-device.destroy');

        // Signs a live updates channel for the app, as /broadcasting/auth
        // does for the web.
        Route::post('broadcasting/auth', [BroadcastController::class, 'authenticate'])->name('broadcasting.auth');

        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::post('companies', [CompanyController::class, 'store'])
            ->middleware(['verified', 'throttle:companies'])
            ->name('companies.store');

        Route::middleware([SetCurrentCompany::class, EnforceSignInRules::class])->group(function () {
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

            // A client's own page and its link.
            Route::get('clients/{client}/page', [ClientPageController::class, 'show'])->name('clients.page.show');
            Route::put('clients/{client}/page', [ClientPageController::class, 'update'])->name('clients.page.update');
            Route::post('clients/{client}/page/renew', [ClientPageController::class, 'renew'])->name('clients.page.renew');
            Route::delete('clients/{client}/page', [ClientPageController::class, 'destroy'])->name('clients.page.destroy');

            // What the company lends its people.
            Route::get('assets', [AssetController::class, 'index'])->name('assets.index');
            Route::post('assets', [AssetController::class, 'store'])->name('assets.store');
            Route::get('assets/{companyAsset}', [AssetController::class, 'show'])->whereNumber('companyAsset')->name('assets.show');
            Route::put('assets/{companyAsset}', [AssetController::class, 'update'])->whereNumber('companyAsset')->name('assets.update');
            Route::delete('assets/{companyAsset}', [AssetController::class, 'destroy'])->whereNumber('companyAsset')->name('assets.destroy');
            Route::put('assets/{companyAsset}/retired', [AssetController::class, 'retire'])->whereNumber('companyAsset')->name('assets.retire');
            Route::post('assets/{companyAsset}/give', [AssetController::class, 'give'])->whereNumber('companyAsset')->name('assets.give');
            Route::put('assets/{companyAsset}/due', [AssetController::class, 'due'])->whereNumber('companyAsset')->name('assets.due');
            Route::post('assets/{companyAsset}/take-back', [AssetController::class, 'takeBack'])->whereNumber('companyAsset')->name('assets.take-back');
            Route::post('assets/{companyAsset}/confirm', [AssetController::class, 'confirm'])->whereNumber('companyAsset')->name('assets.confirm');

            // The handbook and announcements, and who read them.
            Route::get('handbook', [HandbookController::class, 'index'])->name('handbook.index');
            Route::post('handbook', [HandbookController::class, 'store'])->name('handbook.store');
            Route::get('handbook/{companyPage}', [HandbookController::class, 'show'])->whereNumber('companyPage')->name('handbook.show');
            Route::put('handbook/{companyPage}', [HandbookController::class, 'update'])->whereNumber('companyPage')->name('handbook.update');
            Route::delete('handbook/{companyPage}', [HandbookController::class, 'destroy'])->whereNumber('companyPage')->name('handbook.destroy');
            Route::get('handbook/{companyPage}/readers', [HandbookController::class, 'readers'])->whereNumber('companyPage')->name('handbook.readers');
            Route::post('handbook/{companyPage}/confirm', [HandbookController::class, 'confirm'])->whereNumber('companyPage')->name('handbook.confirm');
            Route::post('handbook/{companyPage}/remind', [HandbookController::class, 'remind'])->whereNumber('companyPage')->middleware('throttle:5,1')->name('handbook.remind');

            // What people ask the company for, and who approves it.
            Route::get('request-types', [StaffRequestController::class, 'types'])->name('request-types.index');
            Route::post('request-types', [StaffRequestController::class, 'storeType'])->name('request-types.store');
            Route::put('request-types/{requestType}', [StaffRequestController::class, 'updateType'])->whereNumber('requestType')->name('request-types.update');
            Route::delete('request-types/{requestType}', [StaffRequestController::class, 'destroyType'])->whereNumber('requestType')->name('request-types.destroy');
            Route::post('request-types/{requestType}/requests', [StaffRequestController::class, 'store'])->whereNumber('requestType')->middleware('throttle:20,1')->name('requests.store');
            Route::get('requests', [StaffRequestController::class, 'index'])->name('requests.index');
            Route::get('requests/{staffRequest}', [StaffRequestController::class, 'show'])->whereNumber('staffRequest')->name('requests.show');
            Route::post('requests/{staffRequest}/approve', [StaffRequestController::class, 'approve'])->whereNumber('staffRequest')->name('requests.approve');
            Route::post('requests/{staffRequest}/reject', [StaffRequestController::class, 'reject'])->whereNumber('staffRequest')->name('requests.reject');
            Route::post('requests/{staffRequest}/cancel', [StaffRequestController::class, 'cancel'])->whereNumber('staffRequest')->name('requests.cancel');

            // Jobs the company is hiring for, and who applied.
            Route::get('jobs', [HiringController::class, 'index'])->name('jobs.index');
            Route::post('jobs', [HiringController::class, 'store'])->name('jobs.store');
            Route::get('jobs/{jobOpening}', [HiringController::class, 'show'])->whereNumber('jobOpening')->name('jobs.show');
            Route::put('jobs/{jobOpening}', [HiringController::class, 'update'])->whereNumber('jobOpening')->name('jobs.update');
            Route::delete('jobs/{jobOpening}', [HiringController::class, 'destroy'])->whereNumber('jobOpening')->name('jobs.destroy');
            Route::get('jobs/{jobOpening}/applications', [HiringController::class, 'applications'])->whereNumber('jobOpening')->name('jobs.applications.index');
            Route::prefix('jobs/{jobOpening}/applications/{application}')->scopeBindings()->whereNumber(['jobOpening', 'application'])->name('jobs.applications.')->group(function () {
                Route::get('/', [JobApplicationController::class, 'show'])->name('show');
                Route::get('cv', [JobApplicationController::class, 'cv'])->name('cv');
                Route::post('stage', [JobApplicationController::class, 'move'])->name('move');
                Route::post('hire', [JobApplicationController::class, 'hire'])->name('hire');
                Route::post('notes', [JobApplicationController::class, 'note'])->name('note');
                Route::delete('/', [JobApplicationController::class, 'destroy'])->name('destroy');
            });

            // Public forms and what came in from them.
            Route::get('forms', [RequestFormController::class, 'index'])->name('forms.index');
            Route::post('forms', [RequestFormController::class, 'store'])->name('forms.store');
            Route::get('forms/{requestForm}', [RequestFormController::class, 'show'])->whereNumber('requestForm')->name('forms.show');
            Route::put('forms/{requestForm}', [RequestFormController::class, 'update'])->whereNumber('requestForm')->name('forms.update');
            Route::delete('forms/{requestForm}', [RequestFormController::class, 'destroy'])->whereNumber('requestForm')->name('forms.destroy');
            Route::get('forms/{requestForm}/entries', [RequestFormController::class, 'entries'])->whereNumber('requestForm')->name('forms.entries.index');
            Route::delete('forms/{requestForm}/entries/{entry}', [RequestFormController::class, 'destroyEntry'])->scopeBindings()->whereNumber(['requestForm', 'entry'])->name('forms.entries.destroy');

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

            Route::get('project-templates', [ProjectTemplateController::class, 'index'])->name('project-templates.index');
            Route::post('projects/{project}/template', [ProjectTemplateController::class, 'store'])->name('projects.template.store');
            Route::delete('project-templates/{projectTemplate}', [ProjectTemplateController::class, 'destroy'])->whereNumber('projectTemplate')->name('project-templates.destroy');

            Route::scopeBindings()->group(function () {
                Route::get('projects/{project}/budget', [ProjectSetupController::class, 'budget'])->name('projects.budget.show');
                Route::put('projects/{project}/budget', [ProjectSetupController::class, 'setBudget'])->name('projects.budget.update');
                Route::delete('projects/{project}/budget', [ProjectSetupController::class, 'removeBudget'])->name('projects.budget.destroy');
                Route::get('projects/{project}/statuses', [ProjectSetupController::class, 'statuses'])->name('projects.statuses.index');
                Route::post('projects/{project}/statuses', [ProjectSetupController::class, 'storeStatus'])->name('projects.statuses.store');
                Route::patch('projects/{project}/statuses/{status}', [ProjectSetupController::class, 'updateStatus'])->name('projects.statuses.update');
                Route::delete('projects/{project}/statuses/{status}', [ProjectSetupController::class, 'destroyStatus'])->name('projects.statuses.destroy');
                Route::get('projects/{project}/labels', [ProjectSetupController::class, 'labels'])->name('projects.labels.index');
                Route::post('projects/{project}/labels', [ProjectSetupController::class, 'storeLabel'])->name('projects.labels.store');
                Route::patch('projects/{project}/labels/{label}', [ProjectSetupController::class, 'updateLabel'])->name('projects.labels.update');
                Route::delete('projects/{project}/labels/{label}', [ProjectSetupController::class, 'destroyLabel'])->name('projects.labels.destroy');
                Route::get('projects/{project}/task-fields', [ProjectSetupController::class, 'taskFields'])->name('projects.task-fields.index');
                Route::post('projects/{project}/task-fields', [ProjectSetupController::class, 'storeTaskField'])->name('projects.task-fields.store');
                Route::put('projects/{project}/task-fields/{taskField}', [ProjectSetupController::class, 'updateTaskField'])->name('projects.task-fields.update');
                Route::delete('projects/{project}/task-fields/{taskField}', [ProjectSetupController::class, 'destroyTaskField'])->name('projects.task-fields.destroy');

                Route::get('projects/{project}/tasks', [TaskController::class, 'index'])->name('projects.tasks.index');
                Route::post('projects/{project}/tasks', [TaskController::class, 'store'])->name('projects.tasks.store');
                Route::delete('tasks/{task}/dependencies/{blocker}', [TaskController::class, 'removeDependency'])->name('tasks.dependencies.destroy');
            });

            Route::get('my-tasks', [TaskController::class, 'mine'])->name('my-tasks.index');
            Route::get('tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
            Route::patch('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
            Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
            Route::put('tasks/{task}/repeat', [TaskController::class, 'repeat'])->name('tasks.repeat.update');
            Route::delete('tasks/{task}/repeat', [TaskController::class, 'stopRepeating'])->name('tasks.repeat.destroy');
            Route::post('tasks/{task}/move', [TaskController::class, 'move'])->name('tasks.move');
            Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
            Route::post('tasks/{task}/dependencies', [TaskController::class, 'addDependency'])->name('tasks.dependencies.store');

            // Comments and the bell (T-401, T-403).
            Route::get('tasks/{task}/comments', [CommentController::class, 'forTask'])->name('tasks.comments.index');
            Route::post('tasks/{task}/comments', [CommentController::class, 'storeForTask'])->name('tasks.comments.store');
            Route::get('projects/{project}/comments', [CommentController::class, 'forProject'])->name('projects.comments.index');
            Route::post('projects/{project}/comments', [CommentController::class, 'storeForProject'])->name('projects.comments.store');
            Route::patch('comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
            Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
            Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
            Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');

            Route::get('performance', [PerformanceController::class, 'index'])->name('performance.index');
            Route::get('performance/{user}', [PerformanceController::class, 'show'])->whereNumber('user')->name('performance.show');
            Route::get('performance/{user}/reviews', [ReviewController::class, 'index'])->whereNumber('user')->name('reviews.index');
            Route::post('performance/{user}/reviews', [ReviewController::class, 'store'])->whereNumber('user')->name('reviews.store');
            Route::get('reviews/{performanceReview}', [ReviewController::class, 'show'])->name('reviews.show');
            Route::put('reviews/{performanceReview}', [ReviewController::class, 'update'])->name('reviews.update');
            Route::delete('reviews/{performanceReview}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
            Route::post('reviews/{performanceReview}/share', [ReviewController::class, 'share'])->name('reviews.share');
            Route::post('reviews/{performanceReview}/take-back', [ReviewController::class, 'takeBack'])->name('reviews.takeBack');
            Route::post('reviews/{performanceReview}/acknowledge', [ReviewController::class, 'acknowledge'])->name('reviews.acknowledge');
            Route::get('dashboard', DashboardController::class)->name('dashboard');
            Route::get('search', SearchController::class)->name('search');

            // Meetings (T-310 to T-314).
            Route::get('meetings', [MeetingController::class, 'index'])->name('meetings.index');
            Route::post('meetings', [MeetingController::class, 'store'])->middleware('throttle:invitations')->name('meetings.store');
            Route::get('meetings/{meeting}', [MeetingController::class, 'show'])->name('meetings.show');
            Route::patch('meetings/{meeting}', [MeetingController::class, 'update'])->name('meetings.update');
            Route::post('meetings/{meeting}/cancel', [MeetingController::class, 'cancel'])->name('meetings.cancel');
            Route::post('meetings/{meeting}/respond', [MeetingController::class, 'respond'])->name('meetings.respond');
            Route::put('meetings/{meeting}/agenda', [MeetingController::class, 'agenda'])->name('meetings.agenda.update');
            Route::put('meetings/{meeting}/minutes', [MeetingController::class, 'minutes'])->name('meetings.minutes.update');
            Route::post('meetings/{meeting}/summary', [MeetingController::class, 'summarize'])->middleware('throttle:10,1')->name('meetings.summary.store');
            Route::put('meetings/{meeting}/summary', [MeetingController::class, 'useSummary'])->name('meetings.summary.update');
            Route::delete('meetings/{meeting}/summary', [MeetingController::class, 'dismissSummary'])->name('meetings.summary.destroy');
            Route::put('meetings/{meeting}/attendance', [MeetingController::class, 'attendance'])->name('meetings.attendance.update');
            Route::post('meetings/{meeting}/attendance/confirm', [MeetingController::class, 'confirmAttendance'])->name('meetings.attendance.confirm');
            Route::post('meetings/{meeting}/action-items', [MeetingController::class, 'storeActionItem'])->name('meetings.action-items.store');
            Route::patch('meetings/{meeting}/action-items/{item}', [MeetingController::class, 'updateActionItem'])->whereNumber('item')->name('meetings.action-items.update');
            Route::delete('meetings/{meeting}/action-items/{item}', [MeetingController::class, 'destroyActionItem'])->whereNumber('item')->name('meetings.action-items.destroy');
            Route::post('meetings/{meeting}/action-items/{item}/task', [MeetingController::class, 'convertActionItem'])->whereNumber('item')->name('meetings.action-items.convert');
            Route::post('meetings/{meeting}/time', [MeetingController::class, 'logTime'])->name('meetings.time.store');
            Route::delete('meetings/{meeting}/time', [MeetingController::class, 'dismissTime'])->name('meetings.time.destroy');

            // Chat (T-410 to T-414).
            Route::get('chat', [ChatController::class, 'index'])->name('chat.index');
            Route::post('chat/direct', [ChatController::class, 'direct'])->name('chat.direct.store');
            Route::post('chat/groups', [ChatController::class, 'group'])->name('chat.groups.store');
            Route::get('chat/rooms', [ChatController::class, 'rooms'])->name('chat.rooms.index');
            Route::post('chat/rooms', [ChatController::class, 'room'])->name('chat.rooms.store');
            Route::get('chat/search', [ChatController::class, 'search'])->name('chat.search');
            Route::get('chat/settings', [ChatController::class, 'settings'])->name('chat.settings.show');
            Route::put('chat/settings', [ChatController::class, 'saveSettings'])->name('chat.settings.update');
            Route::patch('chat/messages/{message}', [ChatController::class, 'edit'])->name('chat.messages.update');
            Route::delete('chat/messages/{message}', [ChatController::class, 'destroy'])->name('chat.messages.destroy');
            Route::post('chat/messages/{message}/reactions', [ChatController::class, 'react'])->name('chat.messages.react');
            Route::post('chat/messages/{message}/pin', [ChatController::class, 'pin'])->name('chat.messages.pin');
            Route::post('chat/messages/{message}/task', [ChatController::class, 'task'])->name('chat.messages.task');
            Route::get('chat/{conversation}', [ChatController::class, 'show'])->whereNumber('conversation')->name('chat.show');
            Route::patch('chat/{conversation}', [ChatController::class, 'update'])->whereNumber('conversation')->name('chat.update');
            Route::get('chat/{conversation}/messages', [ChatController::class, 'messages'])->whereNumber('conversation')->name('chat.messages.index');
            Route::post('chat/{conversation}/messages', [ChatController::class, 'send'])->whereNumber('conversation')->middleware('throttle:chat')->name('chat.messages.store');
            Route::post('chat/{conversation}/members', [ChatController::class, 'addMembers'])->whereNumber('conversation')->name('chat.members.store');
            Route::delete('chat/{conversation}/members/{user}', [ChatController::class, 'removeMember'])->whereNumber(['conversation', 'user'])->name('chat.members.destroy');
            Route::put('chat/{conversation}/members/{user}/role', [ChatController::class, 'role'])->whereNumber(['conversation', 'user'])->name('chat.members.role');
            Route::post('chat/{conversation}/join', [ChatController::class, 'join'])->whereNumber('conversation')->name('chat.join');
            Route::post('chat/{conversation}/archive', [ChatController::class, 'archive'])->whereNumber('conversation')->name('chat.archive');
            Route::post('chat/{conversation}/read', [ChatController::class, 'read'])->whereNumber('conversation')->name('chat.read');
            Route::post('chat/{conversation}/mute', [ChatController::class, 'mute'])->whereNumber('conversation')->name('chat.mute');

            // Files (T-406 to T-409) and task attachments (T-115).
            Route::get('files/tree', [FileController::class, 'tree'])->name('files.tree');
            Route::get('files/trash', [FileController::class, 'trash'])->name('files.trash');
            Route::get('files/activity', [FileController::class, 'activity'])->name('files.activity');
            Route::get('files', [FileController::class, 'index'])->name('files.index');
            Route::post('files', [FileController::class, 'store'])->middleware('throttle:uploads')->name('files.store');
            Route::get('files/{file}', [FileController::class, 'show'])->whereNumber('file')->name('files.show');
            Route::patch('files/{file}', [FileController::class, 'update'])->whereNumber('file')->name('files.update');
            Route::delete('files/{file}', [FileController::class, 'destroy'])->whereNumber('file')->name('files.destroy');
            Route::get('files/{file}/download', [FileController::class, 'download'])->whereNumber('file')->name('files.download');
            Route::post('files/{file}/versions/{version}/restore', [FileController::class, 'restoreVersion'])->name('files.versions.restore');
            Route::get('folders/{folder}', [FileController::class, 'folder'])->name('folders.show');
            Route::post('folders', [FileController::class, 'storeFolder'])->name('folders.store');
            Route::patch('folders/{folder}', [FileController::class, 'updateFolder'])->name('folders.update');
            Route::delete('folders/{folder}', [FileController::class, 'destroyFolder'])->name('folders.destroy');
            Route::post('trash/{type}/{id}/restore', [FileController::class, 'restore'])->whereIn('type', ['folder', 'file'])->whereNumber('id')->name('trash.restore');
            Route::delete('trash/{type}/{id}', [FileController::class, 'purge'])->whereIn('type', ['folder', 'file'])->whereNumber('id')->name('trash.purge');
            Route::post('items/{type}/{id}/shares', [FileController::class, 'share'])->whereIn('type', ['folder', 'file'])->whereNumber('id')
                ->middleware('throttle:invitations')->name('shares.store');
            Route::delete('shares/{grant}', [FileController::class, 'revoke'])->name('shares.destroy');
            Route::post('items/{type}/{id}/restrict', [FileController::class, 'restrict'])->whereIn('type', ['folder', 'file'])->whereNumber('id')->name('items.restrict');
            Route::post('items/{type}/{id}/reclaim', [FileController::class, 'reclaim'])->whereIn('type', ['folder', 'file'])->whereNumber('id')->name('items.reclaim');
            Route::get('access-requests', [FileController::class, 'requests'])->name('access-requests.index');
            Route::post('items/{type}/{id}/access-requests', [FileController::class, 'requestAccess'])->whereIn('type', ['folder', 'file'])->whereNumber('id')
                ->middleware('throttle:10,1')->name('access-requests.store');
            Route::post('access-requests/{accessRequest}/approve', [FileController::class, 'approve'])->name('access-requests.approve');
            Route::post('access-requests/{accessRequest}/reject', [FileController::class, 'reject'])->name('access-requests.reject');
            Route::get('tasks/{task}/attachments', [FileController::class, 'attachments'])->name('tasks.attachments.index');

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

            // The ERP section, while the company has it on.
            Route::middleware(EnsureErpEnabled::class)->prefix('erp')->name('erp.')->scopeBindings()->group(function () {
                Route::get('overview', [ErpController::class, 'overview'])->name('overview');
                Route::get('settings', [ErpController::class, 'settings'])->name('settings.show');
                Route::put('settings', [ErpController::class, 'updateSettings'])->name('settings.update');
                Route::get('items', [ErpController::class, 'items'])->name('items.index');
                Route::post('items', [ErpController::class, 'storeItem'])->name('items.store');
                Route::patch('items/{catalogItem}', [ErpController::class, 'updateItem'])->name('items.update');
                Route::post('items/{catalogItem}/archive', [ErpController::class, 'archiveItem'])->name('items.archive');
                Route::delete('items/{catalogItem}', [ErpController::class, 'destroyItem'])->name('items.destroy');
                Route::get('rates', [ErpController::class, 'rates'])->name('rates.index');
                Route::post('bill-rates', [ErpController::class, 'storeBillRate'])->name('bill-rates.store');
                Route::delete('bill-rates/{billRate}', [ErpController::class, 'destroyBillRate'])->name('bill-rates.destroy');
                Route::post('cost-rates', [ErpController::class, 'storeCostRate'])->name('cost-rates.store');
                Route::delete('cost-rates/{costRate}', [ErpController::class, 'destroyCostRate'])->name('cost-rates.destroy');
                Route::get('clients', [ErpController::class, 'clients'])->name('clients.index');
                Route::put('clients/{client}', [ErpController::class, 'updateClient'])->name('clients.update');
                Route::get('clients/{client}/account', [ErpController::class, 'clientAccount'])->name('clients.account');
                Route::post('clients/{client}/remind', [ErpController::class, 'remindClient'])->middleware('throttle:60,60')->name('clients.remind');
                Route::get('journal', [ErpController::class, 'journal'])->name('journal');
                // Purchasing and stock, when the company sells products.
                Route::middleware(EnsureStockEnabled::class)->group(function () {
                    Route::get('stock', [ErpStockController::class, 'stock'])->name('stock.index');
                    Route::get('stock/movements', [ErpStockController::class, 'movements'])->name('stock.movements');
                    Route::post('stock/count', [ErpStockController::class, 'count'])->name('stock.count');
                    Route::post('stock/{catalogItem}/take-out', [ErpStockController::class, 'takeOut'])->name('stock.take-out');
                    Route::get('suppliers', [ErpStockController::class, 'suppliers'])->name('suppliers.index');
                    Route::post('suppliers', [ErpStockController::class, 'storeSupplier'])->name('suppliers.store');
                    Route::patch('suppliers/{supplier}', [ErpStockController::class, 'updateSupplier'])->name('suppliers.update');
                    Route::post('suppliers/{supplier}/archive', [ErpStockController::class, 'archiveSupplier'])->name('suppliers.archive');
                    Route::delete('suppliers/{supplier}', [ErpStockController::class, 'destroySupplier'])->name('suppliers.destroy');
                    Route::get('purchases', [ErpStockController::class, 'purchases'])->name('purchases.index');
                    Route::post('purchases', [ErpStockController::class, 'store'])->name('purchases.store');
                    Route::get('purchases/{purchase}', [ErpStockController::class, 'show'])->whereNumber('purchase')->name('purchases.show');
                    Route::put('purchases/{purchase}', [ErpStockController::class, 'update'])->name('purchases.update');
                    Route::delete('purchases/{purchase}', [ErpStockController::class, 'destroy'])->name('purchases.destroy');
                    Route::get('purchases/{purchase}/pdf', [ErpStockController::class, 'pdf'])->name('purchases.pdf');
                    Route::post('purchases/{purchase}/order', [ErpStockController::class, 'order'])->name('purchases.order');
                    Route::post('purchases/{purchase}/reopen', [ErpStockController::class, 'reopen'])->name('purchases.reopen');
                    Route::post('purchases/{purchase}/cancel', [ErpStockController::class, 'cancel'])->name('purchases.cancel');
                    Route::post('purchases/{purchase}/close', [ErpStockController::class, 'close'])->name('purchases.close');
                    Route::post('purchases/{purchase}/receive', [ErpStockController::class, 'receive'])->name('purchases.receive');
                    Route::post('purchases/{purchase}/send-back', [ErpStockController::class, 'sendBack'])->name('purchases.send-back');
                    Route::post('purchases/{purchase}/payments', [ErpStockController::class, 'pay'])->name('purchases.payments.store');
                    Route::delete('purchases/{purchase}/payments/{payment}', [ErpStockController::class, 'destroyPayment'])->name('purchases.payments.destroy');
                });

                Route::get('profit', [ErpController::class, 'profit'])->name('profit.show');

                Route::get('leads', [ErpLeadController::class, 'index'])->name('leads.index');
                Route::get('leads/summary', [ErpLeadController::class, 'summary'])->name('leads.summary');
                Route::post('leads', [ErpLeadController::class, 'store'])->name('leads.store');
                Route::get('leads/{lead}', [ErpLeadController::class, 'show'])->name('leads.show');
                Route::patch('leads/{lead}', [ErpLeadController::class, 'update'])->name('leads.update');
                Route::delete('leads/{lead}', [ErpLeadController::class, 'destroy'])->name('leads.destroy');
                Route::post('leads/{lead}/stage', [ErpLeadController::class, 'move'])->name('leads.move');
                Route::post('leads/{lead}/notes', [ErpLeadController::class, 'storeNote'])->name('leads.notes.store');
                Route::post('leads/{lead}/quote', [ErpLeadController::class, 'quote'])->name('leads.quote');
                Route::get('documents', [ErpDocumentController::class, 'index'])->name('documents.index');
                Route::post('documents', [ErpDocumentController::class, 'store'])->name('documents.store');
                Route::get('unbilled', [ErpDocumentController::class, 'unbilled'])->name('unbilled.show');
                Route::post('statements/from-hours', [ErpDocumentController::class, 'build'])->name('statements.build');
                Route::get('documents/{document}', [ErpDocumentController::class, 'show'])->name('documents.show');
                Route::put('documents/{document}', [ErpDocumentController::class, 'update'])->name('documents.update');
                Route::delete('documents/{document}', [ErpDocumentController::class, 'destroy'])->name('documents.destroy');
                Route::get('documents/{document}/pdf', [ErpDocumentController::class, 'pdf'])->name('documents.pdf');
                Route::post('documents/{document}/issue', [ErpDocumentController::class, 'issue'])->middleware('throttle:120,60')->name('documents.issue');
                Route::post('documents/{document}/send', [ErpDocumentController::class, 'send'])->middleware('throttle:60,60')->name('documents.send');
                Route::post('documents/{document}/void', [ErpDocumentController::class, 'void'])->name('documents.void');
                Route::post('documents/{document}/copy', [ErpDocumentController::class, 'copy'])->name('documents.copy');
                Route::get('statement-repeats', [ErpDocumentController::class, 'repeats'])->name('statement-repeats.index');
                Route::put('documents/{document}/repeat', [ErpDocumentController::class, 'repeat'])->name('documents.repeat.update');
                Route::delete('documents/{document}/repeat', [ErpDocumentController::class, 'stopRepeating'])->name('documents.repeat.destroy');
                Route::post('documents/{document}/payments', [ErpDocumentController::class, 'storePayment'])->name('documents.payments.store');
                Route::delete('documents/{document}/payments/{payment}', [ErpDocumentController::class, 'destroyPayment'])->name('documents.payments.destroy');

                Route::get('expenses', [ErpExpenseController::class, 'index'])->name('expenses.index');
                Route::post('expenses', [ErpExpenseController::class, 'store'])->name('expenses.store');
                Route::get('expenses/{expense}', [ErpExpenseController::class, 'show'])->name('expenses.show');
                Route::put('expenses/{expense}', [ErpExpenseController::class, 'update'])->name('expenses.update');
                Route::delete('expenses/{expense}', [ErpExpenseController::class, 'destroy'])->name('expenses.destroy');
                Route::get('expenses/{expense}/receipt', [ErpExpenseController::class, 'receipt'])->name('expenses.receipt');
                Route::post('expenses/{expense}/approve', [ErpExpenseController::class, 'approve'])->name('expenses.approve');
                Route::post('expenses/{expense}/reject', [ErpExpenseController::class, 'reject'])->name('expenses.reject');
                Route::post('expenses/{expense}/reopen', [ErpExpenseController::class, 'reopen'])->name('expenses.reopen');
                Route::post('expenses/{expense}/reimburse', [ErpExpenseController::class, 'reimburse'])->name('expenses.reimburse');

                Route::get('me', [ErpAttendanceController::class, 'me'])->name('me');
                Route::get('leave', [ErpLeaveController::class, 'index'])->name('leave.index');
                Route::post('leave', [ErpLeaveController::class, 'store'])->middleware('throttle:60,60')->name('leave.store');
                Route::get('leave/balances', [ErpLeaveController::class, 'balances'])->name('leave.balances');
                Route::put('leave/allowances', [ErpLeaveController::class, 'setAllowance'])->name('leave.allowances.update');
                Route::get('leave/types', [ErpLeaveController::class, 'types'])->name('leave.types.index');
                Route::post('leave/types', [ErpLeaveController::class, 'storeType'])->name('leave.types.store');
                Route::patch('leave/types/{leaveType}', [ErpLeaveController::class, 'updateType'])->name('leave.types.update');
                Route::delete('leave/types/{leaveType}', [ErpLeaveController::class, 'destroyType'])->name('leave.types.destroy');
                Route::post('leave/{leaveRequest}/approve', [ErpLeaveController::class, 'approve'])->name('leave.approve');
                Route::post('leave/{leaveRequest}/reject', [ErpLeaveController::class, 'reject'])->name('leave.reject');
                Route::post('leave/{leaveRequest}/cancel', [ErpLeaveController::class, 'cancel'])->name('leave.cancel');
                Route::get('attendance', [ErpAttendanceController::class, 'show'])->name('attendance.show');
                Route::get('attendance/team', [ErpAttendanceController::class, 'team'])->name('attendance.team');
                Route::post('attendance', [ErpAttendanceController::class, 'store'])->name('attendance.store');
                Route::post('attendance/in', [ErpAttendanceController::class, 'clockIn'])->name('attendance.in');
                Route::post('attendance/out', [ErpAttendanceController::class, 'clockOut'])->name('attendance.out');
                Route::get('attendance/setup', [ErpAttendanceSetupController::class, 'show'])->name('attendance.setup');
                Route::put('attendance/setup', [ErpAttendanceSetupController::class, 'update'])->name('attendance.setup.update');
                Route::post('attendance/places', [ErpAttendanceSetupController::class, 'storePlace'])->name('attendance.places.store');
                Route::put('attendance/places/{workPlace}', [ErpAttendanceSetupController::class, 'updatePlace'])->name('attendance.places.update');
                Route::delete('attendance/places/{workPlace}', [ErpAttendanceSetupController::class, 'destroyPlace'])->name('attendance.places.destroy');
                Route::post('attendance/devices', [ErpAttendanceSetupController::class, 'storeDevice'])->middleware('throttle:20,60')->name('attendance.devices.store');
                Route::post('attendance/devices/{attendanceDevice}/approve', [ErpAttendanceSetupController::class, 'approveDevice'])->name('attendance.devices.approve');
                Route::delete('attendance/devices/{attendanceDevice}', [ErpAttendanceSetupController::class, 'destroyDevice'])->name('attendance.devices.destroy');
                Route::get('home', [ErpHomeWorkController::class, 'index'])->name('home.index');
                Route::post('home', [ErpHomeWorkController::class, 'store'])->middleware('throttle:60,60')->name('home.store');
                Route::post('home/{homeRequest}/approve', [ErpHomeWorkController::class, 'approve'])->name('home.approve');
                Route::post('home/{homeRequest}/reject', [ErpHomeWorkController::class, 'reject'])->name('home.reject');
                Route::post('home/{homeRequest}/cancel', [ErpHomeWorkController::class, 'cancel'])->name('home.cancel');
                Route::put('attendance/{attendanceEntry}', [ErpAttendanceController::class, 'update'])->name('attendance.update');
                Route::delete('attendance/{attendanceEntry}', [ErpAttendanceController::class, 'destroy'])->name('attendance.destroy');
                Route::get('advances', [ErpAdvanceController::class, 'index'])->name('advances.index');
                Route::post('advances', [ErpAdvanceController::class, 'store'])->middleware('throttle:30,60')->name('advances.store');
                Route::post('advances/{advance}/approve', [ErpAdvanceController::class, 'approve'])->name('advances.approve');
                Route::post('advances/{advance}/reject', [ErpAdvanceController::class, 'reject'])->name('advances.reject');
                Route::post('advances/{advance}/cancel', [ErpAdvanceController::class, 'cancel'])->name('advances.cancel');
                Route::post('advances/{advance}/pay', [ErpAdvanceController::class, 'pay'])->name('advances.pay');
                Route::post('advances/{advance}/repayments', [ErpAdvanceController::class, 'storeRepayment'])->name('advances.repayments.store');
                Route::delete('advances/{advance}/repayments/{repayment}', [ErpAdvanceController::class, 'destroyRepayment'])->name('advances.repayments.destroy');

                // Contracts and salaries: for whoever runs payroll. Everyone
                // reads their own payslips.
                Route::get('contracts', [ErpContractController::class, 'index'])->name('contracts.index');
                Route::get('contracts/mine', [ErpPayrollController::class, 'contracts'])->name('contracts.mine');
                Route::get('contracts/people/{user}', [ErpContractController::class, 'show'])->name('contracts.show');
                Route::post('contracts/people/{user}', [ErpContractController::class, 'store'])->name('contracts.store');
                Route::put('contracts/people/{user}/file', [ErpContractController::class, 'saveFile'])->name('contracts.person.update');
                Route::put('contracts/{contract}', [ErpContractController::class, 'update'])->name('contracts.update');
                Route::post('contracts/{contract}/end', [ErpContractController::class, 'end'])->name('contracts.end');
                Route::delete('contracts/{contract}', [ErpContractController::class, 'destroy'])->name('contracts.destroy');
                Route::get('contracts/{contract}/file', [ErpContractController::class, 'file'])->name('contracts.file');
                Route::post('contracts/{contract}/file', [ErpContractController::class, 'attach'])->name('contracts.file.store');
                Route::delete('contracts/{contract}/file', [ErpContractController::class, 'detach'])->name('contracts.file.destroy');
                Route::get('settlements', [ErpSettlementController::class, 'mine'])->name('settlements.mine');
                Route::post('contracts/{contract}/settlement', [ErpSettlementController::class, 'store'])->name('settlements.store');
                Route::get('settlements/{settlement}', [ErpSettlementController::class, 'show'])->name('settlements.show');
                Route::put('settlements/{settlement}', [ErpSettlementController::class, 'update'])->name('settlements.update');
                Route::delete('settlements/{settlement}', [ErpSettlementController::class, 'destroy'])->name('settlements.destroy');
                Route::post('settlements/{settlement}/approve', [ErpSettlementController::class, 'approve'])->name('settlements.approve');
                Route::post('settlements/{settlement}/reopen', [ErpSettlementController::class, 'reopen'])->name('settlements.reopen');
                Route::post('settlements/{settlement}/pay', [ErpSettlementController::class, 'pay'])->name('settlements.pay');
                Route::get('settlements/{settlement}/pdf', [ErpSettlementController::class, 'pdf'])->name('settlements.pdf');
                Route::get('contracts/{contract}/settlement', [ErpSettlementController::class, 'suggest'])->name('settlements.suggest');
                Route::get('payroll', [ErpPayrollController::class, 'index'])->name('payroll.index');
                Route::post('payroll', [ErpPayrollController::class, 'store'])->middleware('throttle:60,60')->name('payroll.store');
                Route::get('payroll/settings', [ErpPayrollController::class, 'settings'])->name('payroll.settings');
                Route::put('payroll/settings', [ErpPayrollController::class, 'updateSettings'])->name('payroll.settings.update');
                Route::put('payroll/rules', [ErpPayrollController::class, 'updateRules'])->name('payroll.rules.update');
                Route::put('payroll/wages-file', [ErpPayrollController::class, 'updateWagesFile'])->name('payroll.wages-file.update');
                Route::post('payroll/rates', [ErpPayrollController::class, 'storeRate'])->name('payroll.rates.store');
                Route::post('payroll/rates/review', [ErpPayrollController::class, 'review'])->name('payroll.rates.review');
                Route::delete('payroll/rates/{payrollRate}', [ErpPayrollController::class, 'destroyRate'])->name('payroll.rates.destroy');
                Route::get('payroll/{payroll}', [ErpPayrollController::class, 'show'])->whereNumber('payroll')->name('payroll.show');
                Route::delete('payroll/{payroll}', [ErpPayrollController::class, 'destroy'])->name('payroll.destroy');
                Route::get('payroll/{payroll}/export', [ErpPayrollController::class, 'export'])->name('payroll.export');
                Route::post('payroll/{payroll}/refresh', [ErpPayrollController::class, 'refresh'])->name('payroll.refresh');
                Route::post('payroll/{payroll}/approve', [ErpPayrollController::class, 'approve'])->name('payroll.approve');
                Route::post('payroll/{payroll}/reopen', [ErpPayrollController::class, 'reopen'])->name('payroll.reopen');
                Route::post('payroll/{payroll}/pay', [ErpPayrollController::class, 'pay'])->name('payroll.pay');
                Route::get('payroll/{payroll}/wages', [ErpPayrollController::class, 'wages'])->name('payroll.wages');
                Route::get('payroll/{payroll}/wages/check', [ErpPayrollController::class, 'checkWages'])->name('payroll.wages.check');
                Route::get('payslips', [ErpPayrollController::class, 'mine'])->name('payslips.index');
                Route::get('payslips/{payslip}/pdf', [ErpPayrollController::class, 'pdf'])->name('payslips.pdf');
                Route::post('payslips/{payslip}/lines', [ErpPayrollController::class, 'storeLine'])->name('payslips.lines.store');
                Route::delete('payslips/{payslip}/lines/{line}', [ErpPayrollController::class, 'destroyLine'])->name('payslips.lines.destroy');
                Route::put('payslips/{payslip}/advance', [ErpPayrollController::class, 'setAdvance'])->name('payslips.advance.update');
                Route::put('payslips/{payslip}/overtime', [ErpPayrollController::class, 'setOvertime'])->name('payslips.overtime.update');
            });
        });
    });
});
