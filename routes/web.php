<?php

use App\Domain\Companies\Support\CompanySlug;
use App\Domain\Files\Enums\StorageProvider;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Http\Controllers\Assets\AssetController;
use App\Http\Controllers\Auth\AppSignInController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Calendar\CalendarController;
use App\Http\Controllers\Chat\ChatController;
use App\Http\Controllers\Chat\MessageController;
use App\Http\Controllers\Clients\ClientController;
use App\Http\Controllers\Clients\ClientPageController;
use App\Http\Controllers\Clients\SharedClientPageController;
use App\Http\Controllers\Collaboration\CommentController;
use App\Http\Controllers\Collaboration\NotificationController;
use App\Http\Controllers\Companies\AdminPanelController;
use App\Http\Controllers\Companies\AuditLogController;
use App\Http\Controllers\Companies\CompanyController;
use App\Http\Controllers\Companies\CompanySecurityController;
use App\Http\Controllers\Companies\CompanyStorageController;
use App\Http\Controllers\Companies\CustomRoleController;
use App\Http\Controllers\Companies\DashboardController;
use App\Http\Controllers\Companies\DeletedCompanyController;
use App\Http\Controllers\Companies\DepartmentController;
use App\Http\Controllers\Companies\DomainJoinController;
use App\Http\Controllers\Companies\GitHubIntegrationController;
use App\Http\Controllers\Companies\HolidayController;
use App\Http\Controllers\Companies\IntegrationController;
use App\Http\Controllers\Companies\InvitationController;
use App\Http\Controllers\Companies\JoinRequestController;
use App\Http\Controllers\Companies\MemberController;
use App\Http\Controllers\Companies\SignInRulesController;
use App\Http\Controllers\Companies\TeamController;
use App\Http\Controllers\Erp\AdvanceController;
use App\Http\Controllers\Erp\AttendanceController;
use App\Http\Controllers\Erp\AttendanceSetupController;
use App\Http\Controllers\Erp\CatalogController;
use App\Http\Controllers\Erp\ContractController;
use App\Http\Controllers\Erp\DocumentController;
use App\Http\Controllers\Erp\ErpClientController;
use App\Http\Controllers\Erp\ErpController;
use App\Http\Controllers\Erp\ExpenseController;
use App\Http\Controllers\Erp\HomeWorkController;
use App\Http\Controllers\Erp\JournalController;
use App\Http\Controllers\Erp\LeadController;
use App\Http\Controllers\Erp\LeaveController;
use App\Http\Controllers\Erp\PayrollController;
use App\Http\Controllers\Erp\ProfitController;
use App\Http\Controllers\Erp\PurchaseController;
use App\Http\Controllers\Erp\RateController;
use App\Http\Controllers\Erp\SettlementController;
use App\Http\Controllers\Erp\SharedDocumentController;
use App\Http\Controllers\Erp\StockController;
use App\Http\Controllers\Erp\SupplierController;
use App\Http\Controllers\Files\FileAccessController;
use App\Http\Controllers\Files\FileAdminController;
use App\Http\Controllers\Files\FileBlobController;
use App\Http\Controllers\Files\FileController;
use App\Http\Controllers\Files\SharedLinkController;
use App\Http\Controllers\Files\TaskAttachmentController;
use App\Http\Controllers\Handbook\HandbookController;
use App\Http\Controllers\Hiring\HiringController;
use App\Http\Controllers\Hiring\JobApplicationController;
use App\Http\Controllers\Hiring\PublicJobsController;
use App\Http\Controllers\Import\ImportController;
use App\Http\Controllers\Intake\PublicFormController;
use App\Http\Controllers\Intake\RequestFormController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Market\FreelanceController;
use App\Http\Controllers\Market\MarketController;
use App\Http\Controllers\Market\MarketOfferController;
use App\Http\Controllers\Market\MyFreelanceController;
use App\Http\Controllers\Market\MyOfferController;
use App\Http\Controllers\Meetings\MeetingController;
use App\Http\Controllers\Meetings\MeetingSummaryController;
use App\Http\Controllers\Meetings\MeetingWorkController;
use App\Http\Controllers\Meetings\OnlineMeetingController;
use App\Http\Controllers\Meetings\RsvpController;
use App\Http\Controllers\Performance\PerformanceController;
use App\Http\Controllers\Performance\ReviewController;
use App\Http\Controllers\Projects\MilestoneController;
use App\Http\Controllers\Projects\MyTasksController;
use App\Http\Controllers\Projects\ProjectBudgetController;
use App\Http\Controllers\Projects\ProjectChannelController;
use App\Http\Controllers\Projects\ProjectController;
use App\Http\Controllers\Projects\ProjectRepositoryController;
use App\Http\Controllers\Projects\ProjectSettingsController;
use App\Http\Controllers\Projects\ProjectTemplateController;
use App\Http\Controllers\Projects\SprintController;
use App\Http\Controllers\Projects\TaskController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Requests\RequestTypeController;
use App\Http\Controllers\Requests\StaffRequestController;
use App\Http\Controllers\Search\SearchController;
use App\Http\Controllers\Site\PublicPageController;
use App\Http\Controllers\Time\ApprovalController;
use App\Http\Controllers\Time\TimeEntryController;
use App\Http\Controllers\Time\TimeTrackerController;
use App\Http\Controllers\Webhooks\GitHubWebhookController;
use App\Http\Middleware\EnforceSignInRules;
use App\Http\Middleware\EnsureErpEnabled;
use App\Http\Middleware\EnsureMarketOpen;
use App\Http\Middleware\EnsureStockEnabled;
use App\Http\Middleware\SetCurrentCompany;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// The public pages (T-601, T-602), each language at ?lang=ar or ?lang=en.
Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('terms', [PublicPageController::class, 'legal'])->defaults('page', 'terms')->name('terms');
Route::get('privacy', [PublicPageController::class, 'legal'])->defaults('page', 'privacy')->name('privacy');
Route::get('sitemap.xml', [PublicPageController::class, 'sitemap'])->name('sitemap');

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

    // The phone app signs in through the browser (T-702).
    Route::middleware('throttle:social')->group(function () {
        Route::get('app/sign-in', [AppSignInController::class, 'show'])->name('app-sign-in.show');
        Route::post('app/sign-in', [AppSignInController::class, 'store'])->name('app-sign-in.store');
        Route::post('app/sign-in/change', [AppSignInController::class, 'change'])->name('app-sign-in.change');
    });

    // Companies an Owner deleted and can bring back for 14 days (T-603).
    Route::get('companies/deleted', [DeletedCompanyController::class, 'index'])->name('companies.deleted');
    Route::post('companies/deleted/{deletedCompany}/restore', [DeletedCompanyController::class, 'restore'])
        ->whereNumber('deletedCompany')
        ->middleware('throttle:10,1')
        ->name('companies.restore');
    Route::post('companies', [CompanyController::class, 'store'])
        ->middleware('throttle:companies')
        ->name('companies.store');

    // Joining a company by the verified email domain (T-119). Not under
    // {company}: the person isn't a member yet.
    Route::post('companies/{joinable:slug}/join', [DomainJoinController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('companies.join');

    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])
        ->middleware('throttle:10,1')
        ->name('invitations.accept');
    Route::post('invitations/pending/{invitation}/accept', [InvitationController::class, 'acceptPending'])
        ->whereNumber('invitation')
        ->middleware('throttle:10,1')
        ->name('invitations.accept-pending');

    // Back from signing in the organizer account (T-307). One address for
    // every company, entered once in the company's own app.
    Route::get('integrations/{provider}/callback', [IntegrationController::class, 'callback'])
        ->whereIn('provider', MeetingProvider::onlineValues())
        ->middleware('throttle:10,1')
        ->name('integrations.callback');

    // Back from signing in to a drive for the company's files. One address
    // for every company, entered once in the platform's app.
    Route::get('integrations/storage/{provider}/callback', [CompanyStorageController::class, 'callback'])
        ->whereIn('provider', StorageProvider::signInValues())
        ->middleware('throttle:10,1')
        ->name('company.storage.callback');
});

// Where each company's GitHub sends pushes and pull requests (T-505),
// signed with the company's own secret instead of a session.
Route::post('webhooks/github/{hook}', GitHubWebhookController::class)
    ->where('hook', '[a-z0-9]{32}')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.github');

// A company's jobs, for anyone, and applying to one without an account.
// The freelancer marketplace: anyone reads it, and a freelancer's side
// needs an account but no company.
Route::prefix('freelance')->name('freelance.')->middleware([EnsureMarketOpen::class, 'throttle:shared-links'])->group(function () {
    Route::get('/', [FreelanceController::class, 'index'])->name('index');
    Route::get('projects/{project}', [FreelanceController::class, 'project'])->whereNumber('project')->name('projects.show');
    Route::get('people', [FreelanceController::class, 'people'])->name('people.index');
    Route::get('people/{slug}', [FreelanceController::class, 'person'])->where('slug', '[a-z0-9-]+')->name('people.show');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('my', [MyFreelanceController::class, 'index'])->name('my');
        Route::get('my/profile', [MyFreelanceController::class, 'edit'])->name('profile');
        Route::put('my/profile', [MyFreelanceController::class, 'update'])->name('profile.update');
        Route::post('my/verification', [MyFreelanceController::class, 'verify'])->middleware('throttle:10,60')->name('profile.verify');
        Route::post('reports', [FreelanceController::class, 'report'])->middleware('throttle:10,60')->name('report');
        Route::post('projects/{project}/offers', [MyOfferController::class, 'store'])->whereNumber('project')->middleware('throttle:market-posts')->name('offers.store');
        Route::prefix('my/offers/{offer}')->whereNumber(['offer', 'upload'])->name('offers.')->group(function () {
            Route::get('/', [MyOfferController::class, 'show'])->name('show');
            Route::delete('/', [MyOfferController::class, 'destroy'])->name('destroy');
            Route::post('messages', [MyOfferController::class, 'message'])->middleware('throttle:chat')->name('message');
            Route::post('accept', [MyOfferController::class, 'accept'])->name('accept');
            Route::post('cancel', [MyOfferController::class, 'cancel'])->name('cancel');
            Route::post('deliveries', [MyOfferController::class, 'deliver'])->middleware('throttle:chat')->name('deliver');
            Route::post('received', [MyOfferController::class, 'received'])->name('received');
            Route::post('review', [MyOfferController::class, 'review'])->name('review');
            Route::get('files/{kind}/{upload}', [MyOfferController::class, 'file'])->whereIn('kind', ['messages', 'deliveries'])->name('file');
        });
    });
});

Route::get('jobs/{slug}', [PublicJobsController::class, 'index'])->middleware('throttle:shared-links')->name('public-jobs.index');
Route::get('jobs/{slug}/{job}', [PublicJobsController::class, 'show'])->whereNumber('job')->middleware('throttle:shared-links')->name('public-jobs.show');
Route::post('jobs/{slug}/{job}', [PublicJobsController::class, 'store'])->whereNumber('job')->middleware('throttle:public-forms')->name('public-jobs.store');

// A company's form, for anyone with its link, also inside the company's
// own site, where there's no session to check a CSRF token against.
Route::get('forms/{token}', [PublicFormController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{20}')->middleware('throttle:shared-links')->name('public-forms.show');
Route::post('forms/{token}', [PublicFormController::class, 'store'])
    ->where('token', '[A-Za-z0-9]{20}')->withoutMiddleware(PreventRequestForgery::class)->middleware('throttle:public-forms')->name('public-forms.store');

// File bytes, through a link signed for a few minutes after an access check.
Route::get('files/blob/{version}', FileBlobController::class)
    ->whereNumber('version')
    ->middleware('signed')
    ->name('files.blob');

// Answering a meeting invite from the email, without signing in (T-310).
Route::middleware(['signed', 'throttle:shared-links'])->group(function () {
    Route::get('meetings/rsvp/{attendee}/{response}', [RsvpController::class, 'show'])->whereNumber('attendee')->name('meetings.rsvp.show');
    Route::post('meetings/rsvp/{attendee}/{response}', [RsvpController::class, 'store'])->whereNumber('attendee')->name('meetings.rsvp.store');
});

// Share links for people outside the company: the token is the key.
Route::middleware('throttle:shared-links')->group(function () {
    Route::get('shared/{token}', [SharedLinkController::class, 'show'])->name('files.shared.show');
    Route::get('shared/{token}/files/{file}', [SharedLinkController::class, 'download'])
        ->whereNumber('file')
        ->name('files.shared.download');

    // A quote or a statement of dues, for the company's client (ERP).
    Route::get('shared/clients/{token}', [SharedClientPageController::class, 'show'])->name('client-pages.show');
    Route::get('shared/documents/{token}', [SharedDocumentController::class, 'show'])->name('erp.shared.show');
    Route::get('shared/documents/{token}/pdf', [SharedDocumentController::class, 'pdf'])->name('erp.shared.pdf');
    Route::post('shared/documents/{token}/answer', [SharedDocumentController::class, 'respond'])
        ->middleware('throttle:10,1')
        ->name('erp.shared.respond');
});

require __DIR__.'/settings.php';
require __DIR__.'/platform.php';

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
    ->middleware(['auth', 'verified', SetCurrentCompany::class, EnforceSignInRules::class])
    ->scopeBindings()
    ->group(function () {
        // When the company requires a sign-in the session hasn't done (T-121).
        Route::get('sign-in-required', [SignInRulesController::class, 'show'])->name('company.sign-in-rules');
        Route::post('sign-in-required/provider', [SignInRulesController::class, 'provider'])
            ->middleware('throttle:10,1')->name('company.sign-in-rules.provider');

        Route::get('dashboard', [DashboardController::class, 'show'])->name('company.dashboard');
        Route::post('getting-started/hide', [DashboardController::class, 'hideGettingStarted'])->name('company.getting-started.hide');
        Route::get('search', SearchController::class)->middleware('throttle:120,1')->name('search');

        // What someone finished, for them, their manager and the Owner.
        Route::get('performance/{user?}', [PerformanceController::class, 'show'])->whereNumber('user')->withoutScopedBindings()->name('performance.show');
        Route::post('performance/{user}/reviews', [ReviewController::class, 'store'])->whereNumber('user')->withoutScopedBindings()->name('reviews.store');
        Route::get('reviews/{performanceReview}', [ReviewController::class, 'show'])->name('reviews.show');
        Route::put('reviews/{performanceReview}', [ReviewController::class, 'update'])->name('reviews.update');
        Route::delete('reviews/{performanceReview}', [ReviewController::class, 'destroy'])->name('reviews.destroy');
        Route::post('reviews/{performanceReview}/share', [ReviewController::class, 'share'])->name('reviews.share');
        Route::post('reviews/{performanceReview}/take-back', [ReviewController::class, 'takeBack'])->name('reviews.takeBack');
        Route::post('reviews/{performanceReview}/acknowledge', [ReviewController::class, 'acknowledge'])->name('reviews.acknowledge');

        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::patch('members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
        Route::post('members/{member}/transfer-ownership', [MemberController::class, 'transfer'])->name('members.transfer');
        Route::post('members/{member}/deactivate', [MemberController::class, 'deactivate'])->name('members.deactivate');
        Route::post('members/{member}/reactivate', [MemberController::class, 'reactivate'])->name('members.reactivate');
        Route::post('join-requests/{joinRequest}/approve', [JoinRequestController::class, 'approve'])->name('join-requests.approve');
        Route::post('join-requests/{joinRequest}/reject', [JoinRequestController::class, 'reject'])->name('join-requests.reject');

        Route::post('invitations', [InvitationController::class, 'store'])
            ->middleware('throttle:invitations')
            ->name('invitations.store');
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
        // Bulk invite from a CSV (T-120): check the file, then send.
        Route::post('invitations/import/preview', [InvitationController::class, 'preview'])
            ->middleware('throttle:20,1')->name('invitations.import.preview');
        Route::post('invitations/import', [InvitationController::class, 'import'])
            ->middleware('throttle:5,1')->name('invitations.import');

        Route::get('departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::patch('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
        Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');

        Route::get('company', [CompanyController::class, 'edit'])->name('company.edit');
        // The admin panel and the company's own roles (T-509).
        Route::get('admin', [AdminPanelController::class, 'show'])->name('company.admin');
        Route::get('roles', [CustomRoleController::class, 'index'])->name('roles.index');
        Route::post('roles', [CustomRoleController::class, 'store'])->name('roles.store');
        Route::put('roles/{customRole}', [CustomRoleController::class, 'update'])->name('roles.update');
        Route::delete('roles/{customRole}', [CustomRoleController::class, 'destroy'])->name('roles.destroy');
        // Settings → Security: domain, joining, required sign-in (T-119, T-121).
        Route::get('company/security', [CompanySecurityController::class, 'edit'])->name('company.security.edit');
        Route::put('company/security', [CompanySecurityController::class, 'update'])->name('company.security.update');
        Route::post('company/security/verify', [CompanySecurityController::class, 'verify'])
            ->middleware('throttle:10,1')->name('company.security.verify');
        Route::post('company', [CompanyController::class, 'update'])->name('company.update');
        // Settings → Holidays (T-118).
        Route::post('company/holidays', [HolidayController::class, 'store'])->name('company.holidays.store');
        Route::delete('company/holidays/{holiday}', [HolidayController::class, 'destroy'])->name('company.holidays.destroy');
        Route::delete('company', [CompanyController::class, 'destroy'])->middleware('throttle:6,1')->name('company.destroy');
        Route::post('company/export', [CompanyController::class, 'export'])->middleware('throttle:3,60')->name('company.export');
        Route::get('company/exports/{export}', [CompanyController::class, 'download'])
            ->middleware('signed')->name('company.exports.download');

        // Settings → Storage: the company's own online storage.
        Route::get('storage', [CompanyStorageController::class, 'show'])->name('company.storage.show');
        Route::post('storage/use', [CompanyStorageController::class, 'use'])->name('company.storage.use');
        Route::post('storage/move', [CompanyStorageController::class, 'move'])->middleware('throttle:10,1')->name('company.storage.move');
        Route::post('storage/connect/{provider}', [CompanyStorageController::class, 'store'])->whereIn('provider', StorageProvider::keyValues())
            ->middleware('throttle:10,1')->name('company.storage.connect');
        Route::post('storage/sign-in/{provider}', [CompanyStorageController::class, 'signIn'])->whereIn('provider', StorageProvider::signInValues())
            ->middleware('throttle:10,1')->name('company.storage.sign-in');
        Route::post('storage/{storageConnection}/test', [CompanyStorageController::class, 'test'])->whereNumber('storageConnection')
            ->middleware('throttle:10,1')->name('company.storage.test');
        Route::delete('storage/{storageConnection}', [CompanyStorageController::class, 'destroy'])->whereNumber('storageConnection')->name('company.storage.destroy');

        // Settings → Integrations (T-305, T-307): the company's own Teams.
        Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations.index');
        Route::put('integrations/{provider}', [IntegrationController::class, 'update'])->whereIn('provider', MeetingProvider::onlineValues())->name('integrations.update');
        Route::delete('integrations/{provider}', [IntegrationController::class, 'destroy'])->whereIn('provider', MeetingProvider::onlineValues())->name('integrations.destroy');
        Route::post('integrations/{provider}/test', [IntegrationController::class, 'test'])->whereIn('provider', MeetingProvider::onlineValues())
            ->middleware('throttle:10,1')->name('integrations.test');
        Route::post('integrations/{provider}/organizer', [IntegrationController::class, 'connect'])->whereIn('provider', MeetingProvider::onlineValues())->name('integrations.organizer.connect');
        Route::delete('integrations/{provider}/organizer', [IntegrationController::class, 'disconnect'])->whereIn('provider', MeetingProvider::onlineValues())->name('integrations.organizer.disconnect');

        // Settings → Integrations → GitHub (T-505).
        Route::post('integrations/github', [GitHubIntegrationController::class, 'enable'])->name('integrations.github.enable');
        Route::post('integrations/github/secret', [GitHubIntegrationController::class, 'rotate'])->middleware('throttle:10,1')->name('integrations.github.rotate');
        Route::post('integrations/github/pause', [GitHubIntegrationController::class, 'pause'])->name('integrations.github.pause');
        Route::delete('integrations/github', [GitHubIntegrationController::class, 'destroy'])->name('integrations.github.destroy');

        Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('audit/export', [AuditLogController::class, 'export'])->name('audit.export');

        // Teams and workload.
        Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
        Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
        Route::patch('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
        Route::delete('teams/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');

        // Clients (T-508).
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
        Route::post('handbook/{companyPage}/confirm', [HandbookController::class, 'confirm'])->whereNumber('companyPage')->name('handbook.confirm');
        Route::post('handbook/{companyPage}/remind', [HandbookController::class, 'remind'])->whereNumber('companyPage')->middleware('throttle:5,1')->name('handbook.remind');

        // What people ask the company for, and who approves it.
        Route::get('requests', [StaffRequestController::class, 'index'])->name('requests.index');
        Route::post('requests/types', [RequestTypeController::class, 'store'])->name('requests.types.store');
        Route::post('requests/types/start', [RequestTypeController::class, 'start'])->name('requests.types.start');
        Route::put('requests/types/{requestType}', [RequestTypeController::class, 'update'])->whereNumber('requestType')->name('requests.types.update');
        Route::delete('requests/types/{requestType}', [RequestTypeController::class, 'destroy'])->whereNumber('requestType')->name('requests.types.destroy');
        Route::post('requests/types/{requestType}/requests', [StaffRequestController::class, 'store'])->whereNumber('requestType')->middleware('throttle:20,1')->name('requests.store');
        Route::post('requests/{staffRequest}/approve', [StaffRequestController::class, 'approve'])->whereNumber('staffRequest')->name('requests.approve');
        Route::post('requests/{staffRequest}/reject', [StaffRequestController::class, 'reject'])->whereNumber('staffRequest')->name('requests.reject');
        Route::post('requests/{staffRequest}/cancel', [StaffRequestController::class, 'cancel'])->whereNumber('staffRequest')->name('requests.cancel');

        // Jobs the company is hiring for, and who applied.
        Route::get('hiring', [HiringController::class, 'index'])->name('hiring.index');
        Route::post('hiring', [HiringController::class, 'store'])->name('hiring.store');
        Route::get('hiring/{jobOpening}', [HiringController::class, 'show'])->whereNumber('jobOpening')->name('hiring.show');
        Route::put('hiring/{jobOpening}', [HiringController::class, 'update'])->whereNumber('jobOpening')->name('hiring.update');
        Route::delete('hiring/{jobOpening}', [HiringController::class, 'destroy'])->whereNumber('jobOpening')->name('hiring.destroy');
        Route::prefix('hiring/{jobOpening}/applications/{application}')->whereNumber(['jobOpening', 'application'])->name('hiring.applications.')->group(function () {
            Route::get('/', [JobApplicationController::class, 'show'])->name('show');
            Route::get('cv', [JobApplicationController::class, 'cv'])->name('cv');
            Route::post('stage', [JobApplicationController::class, 'move'])->name('move');
            Route::post('hire', [JobApplicationController::class, 'hire'])->name('hire');
            Route::post('notes', [JobApplicationController::class, 'note'])->name('note');
            Route::delete('/', [JobApplicationController::class, 'destroy'])->name('destroy');
        });

        // Work posted for freelancers, and everything up to paying them.
        Route::middleware(EnsureMarketOpen::class)->prefix('market')->name('market.')->group(function () {
            Route::get('/', [MarketController::class, 'index'])->name('index');
            Route::post('/', [MarketController::class, 'store'])->middleware('throttle:market-posts')->name('store');
            Route::prefix('{marketProject}')->whereNumber('marketProject')->group(function () {
                Route::get('/', [MarketController::class, 'show'])->name('show');
                Route::put('/', [MarketController::class, 'update'])->name('update');
                Route::post('status', [MarketController::class, 'status'])->name('status');
                Route::delete('/', [MarketController::class, 'destroy'])->name('destroy');
            });
            Route::prefix('{marketProject}/offers/{offer}')->whereNumber(['marketProject', 'offer', 'upload'])->name('offers.')->group(function () {
                Route::get('/', [MarketOfferController::class, 'show'])->name('show');
                Route::post('messages', [MarketOfferController::class, 'message'])->middleware('throttle:chat')->name('message');
                Route::post('decline', [MarketOfferController::class, 'decline'])->name('decline');
                Route::put('agreement', [MarketOfferController::class, 'propose'])->name('propose');
                Route::post('cancel', [MarketOfferController::class, 'cancel'])->name('cancel');
                Route::post('response', [MarketOfferController::class, 'respond'])->name('respond');
                Route::post('paid', [MarketOfferController::class, 'paid'])->name('paid');
                Route::post('review', [MarketOfferController::class, 'review'])->name('review');
                Route::get('files/{kind}/{upload}', [MarketOfferController::class, 'file'])->whereIn('kind', ['messages', 'deliveries'])->name('file');
            });
        });

        // Public forms and what came in from them.
        Route::get('forms', [RequestFormController::class, 'index'])->name('forms.index');
        Route::post('forms', [RequestFormController::class, 'store'])->name('forms.store');
        Route::get('forms/{requestForm}', [RequestFormController::class, 'show'])->whereNumber('requestForm')->name('forms.show');
        Route::put('forms/{requestForm}', [RequestFormController::class, 'update'])->whereNumber('requestForm')->name('forms.update');
        Route::delete('forms/{requestForm}', [RequestFormController::class, 'destroy'])->whereNumber('requestForm')->name('forms.destroy');
        Route::delete('forms/{requestForm}/entries/{entry}', [RequestFormController::class, 'destroyEntry'])->whereNumber(['requestForm', 'entry'])->name('forms.entries.destroy');

        Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
        Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
        Route::patch('clients/{client}', [ClientController::class, 'update'])->name('clients.update');
        Route::post('clients/{client}/archive', [ClientController::class, 'archive'])->name('clients.archive');
        Route::delete('clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');
        Route::put('clients/{client}/page', [ClientPageController::class, 'update'])->name('clients.page.update');
        Route::post('clients/{client}/page/renew', [ClientPageController::class, 'renew'])->name('clients.page.renew');
        Route::delete('clients/{client}/page', [ClientPageController::class, 'destroy'])->name('clients.page.destroy');

        // Clients, catalogue items and a project's tasks from an Excel file
        // or a CSV: check the file, then add its rows.
        Route::prefix('imports')->whereIn('target', ['clients', 'items', 'tasks'])->name('imports.')->group(function () {
            Route::get('template/{target}/{project?}', [ImportController::class, 'template'])->name('template');
            Route::post('check/{target}/{project?}', [ImportController::class, 'preview'])->middleware('throttle:20,1')->name('preview');
            Route::post('add/{target}/{project?}', [ImportController::class, 'store'])->middleware('throttle:10,1')->name('store');
        });

        // The ERP section: its settings page is where it's turned on, and
        // the rest is there only while it is.
        Route::get('erp/settings', [ErpController::class, 'settings'])->name('erp.settings');
        Route::post('erp/enable', [ErpController::class, 'enable'])->name('erp.enable');
        Route::middleware(EnsureErpEnabled::class)->prefix('erp')->name('erp.')->group(function () {
            Route::get('/', [ErpController::class, 'show'])->name('index');
            Route::put('settings', [ErpController::class, 'update'])->name('settings.update');
            Route::post('disable', [ErpController::class, 'disable'])->name('disable');

            Route::get('items', [CatalogController::class, 'index'])->name('items.index');
            Route::post('items', [CatalogController::class, 'store'])->name('items.store');
            Route::patch('items/{catalogItem}', [CatalogController::class, 'update'])->name('items.update');
            Route::post('items/{catalogItem}/archive', [CatalogController::class, 'archive'])->name('items.archive');
            Route::delete('items/{catalogItem}', [CatalogController::class, 'destroy'])->name('items.destroy');

            Route::get('rates', [RateController::class, 'index'])->name('rates.index');
            Route::post('rates', [RateController::class, 'store'])->name('rates.store');
            Route::delete('rates/{billRate}', [RateController::class, 'destroy'])->name('rates.destroy');
            Route::post('cost-rates', [RateController::class, 'storeCost'])->name('cost-rates.store');
            Route::delete('cost-rates/{costRate}', [RateController::class, 'destroyCost'])->name('cost-rates.destroy');

            Route::get('clients', [ErpClientController::class, 'index'])->name('clients.index');
            Route::put('clients/{client}', [ErpClientController::class, 'update'])->name('clients.update');
            Route::get('clients/{client}', [ErpClientController::class, 'show'])->whereNumber('client')->name('clients.show');
            Route::get('clients/{client}/pdf', [ErpClientController::class, 'pdf'])->name('clients.pdf');
            Route::post('clients/{client}/remind', [ErpClientController::class, 'remind'])->middleware('throttle:60,60')->name('clients.remind');

            Route::get('journal', [JournalController::class, 'index'])->name('journal.index');
            Route::get('journal/export', [JournalController::class, 'export'])->name('journal.export');

            // Possible clients, before there is a quote.
            Route::get('leads', [LeadController::class, 'index'])->name('leads.index');
            Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
            Route::get('leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
            Route::patch('leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
            Route::delete('leads/{lead}', [LeadController::class, 'destroy'])->name('leads.destroy');
            Route::post('leads/{lead}/stage', [LeadController::class, 'move'])->name('leads.move');
            Route::post('leads/{lead}/notes', [LeadController::class, 'storeNote'])->name('leads.notes.store');
            Route::post('leads/{lead}/quote', [LeadController::class, 'quote'])->name('leads.quote');

            Route::get('quotes', [DocumentController::class, 'quotes'])->name('quotes.index');
            Route::get('statements', [DocumentController::class, 'statements'])->name('statements.index');
            Route::get('statements/from-hours', [DocumentController::class, 'builder'])->name('statements.builder');
            Route::post('statements/from-hours', [DocumentController::class, 'build'])->name('statements.build');
            Route::get('documents/create', [DocumentController::class, 'create'])->name('documents.create');
            Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');
            Route::get('documents/{document}', [DocumentController::class, 'show'])->whereNumber('document')->name('documents.show');
            Route::get('documents/{document}/edit', [DocumentController::class, 'edit'])->name('documents.edit');
            Route::put('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
            Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
            Route::get('documents/{document}/pdf', [DocumentController::class, 'pdf'])->name('documents.pdf');
            Route::post('documents/{document}/issue', [DocumentController::class, 'issue'])->middleware('throttle:120,60')->name('documents.issue');
            Route::post('documents/{document}/send', [DocumentController::class, 'send'])->middleware('throttle:60,60')->name('documents.send');
            Route::post('documents/{document}/void', [DocumentController::class, 'void'])->name('documents.void');
            Route::post('documents/{document}/copy', [DocumentController::class, 'copy'])->name('documents.copy');
            Route::put('documents/{document}/repeat', [DocumentController::class, 'repeat'])->name('documents.repeat.update');
            Route::delete('documents/{document}/repeat', [DocumentController::class, 'stopRepeating'])->name('documents.repeat.destroy');
            Route::post('documents/{document}/payments', [DocumentController::class, 'storePayment'])->name('documents.payments.store');
            Route::delete('documents/{document}/payments/{payment}', [DocumentController::class, 'destroyPayment'])->name('documents.payments.destroy');

            Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
            Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
            Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
            Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
            Route::get('expenses/{expense}/receipt', [ExpenseController::class, 'receipt'])->name('expenses.receipt');
            Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve'])->name('expenses.approve');
            Route::post('expenses/{expense}/reject', [ExpenseController::class, 'reject'])->name('expenses.reject');
            Route::post('expenses/{expense}/reopen', [ExpenseController::class, 'reopen'])->name('expenses.reopen');
            Route::post('expenses/{expense}/reimburse', [ExpenseController::class, 'reimburse'])->name('expenses.reimburse');

            // People: everyone's own page, leave, attendance and advances.
            Route::get('me', [ErpController::class, 'me'])->name('me');
            Route::get('leave', [LeaveController::class, 'index'])->name('leave.index');
            Route::post('leave', [LeaveController::class, 'store'])->middleware('throttle:60,60')->name('leave.store');
            Route::get('leave/balances', [LeaveController::class, 'balances'])->name('leave.balances');
            Route::put('leave/allowances', [LeaveController::class, 'setAllowance'])->name('leave.allowances.update');
            Route::post('leave/types', [LeaveController::class, 'storeType'])->name('leave.types.store');
            Route::patch('leave/types/{leaveType}', [LeaveController::class, 'updateType'])->name('leave.types.update');
            Route::delete('leave/types/{leaveType}', [LeaveController::class, 'destroyType'])->name('leave.types.destroy');
            Route::post('leave/{leaveRequest}/approve', [LeaveController::class, 'approve'])->name('leave.approve');
            Route::post('leave/{leaveRequest}/reject', [LeaveController::class, 'reject'])->name('leave.reject');
            Route::post('leave/{leaveRequest}/cancel', [LeaveController::class, 'cancel'])->name('leave.cancel');
            Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
            Route::post('attendance', [AttendanceController::class, 'store'])->name('attendance.store');
            Route::post('attendance/in', [AttendanceController::class, 'clockIn'])->name('attendance.in');
            Route::post('attendance/out', [AttendanceController::class, 'clockOut'])->name('attendance.out');
            Route::put('attendance/settings', [AttendanceController::class, 'settings'])->name('attendance.settings');
            Route::get('attendance/export', [AttendanceController::class, 'export'])->name('attendance.export');
            Route::get('attendance/setup', [AttendanceSetupController::class, 'show'])->name('attendance.setup');
            Route::post('attendance/places', [AttendanceSetupController::class, 'storePlace'])->name('attendance.places.store');
            Route::put('attendance/places/{workPlace}', [AttendanceSetupController::class, 'updatePlace'])->name('attendance.places.update');
            Route::delete('attendance/places/{workPlace}', [AttendanceSetupController::class, 'destroyPlace'])->name('attendance.places.destroy');
            Route::post('attendance/devices', [AttendanceSetupController::class, 'storeDevice'])->middleware('throttle:20,60')->name('attendance.devices.store');
            Route::post('attendance/devices/{attendanceDevice}/approve', [AttendanceSetupController::class, 'approveDevice'])->name('attendance.devices.approve');
            Route::delete('attendance/devices/{attendanceDevice}', [AttendanceSetupController::class, 'destroyDevice'])->name('attendance.devices.destroy');
            Route::get('home', [HomeWorkController::class, 'index'])->name('home.index');
            Route::post('home', [HomeWorkController::class, 'store'])->middleware('throttle:60,60')->name('home.store');
            Route::post('home/{homeRequest}/approve', [HomeWorkController::class, 'approve'])->name('home.approve');
            Route::post('home/{homeRequest}/reject', [HomeWorkController::class, 'reject'])->name('home.reject');
            Route::post('home/{homeRequest}/cancel', [HomeWorkController::class, 'cancel'])->name('home.cancel');
            Route::put('attendance/{attendanceEntry}', [AttendanceController::class, 'update'])->name('attendance.update');
            Route::delete('attendance/{attendanceEntry}', [AttendanceController::class, 'destroy'])->name('attendance.destroy');
            Route::get('advances', [AdvanceController::class, 'index'])->name('advances.index');
            Route::post('advances', [AdvanceController::class, 'store'])->middleware('throttle:30,60')->name('advances.store');
            Route::post('advances/{advance}/approve', [AdvanceController::class, 'approve'])->name('advances.approve');
            Route::post('advances/{advance}/reject', [AdvanceController::class, 'reject'])->name('advances.reject');
            Route::post('advances/{advance}/cancel', [AdvanceController::class, 'cancel'])->name('advances.cancel');
            Route::post('advances/{advance}/pay', [AdvanceController::class, 'pay'])->name('advances.pay');
            Route::post('advances/{advance}/repayments', [AdvanceController::class, 'storeRepayment'])->name('advances.repayments.store');
            Route::delete('advances/{advance}/repayments/{repayment}', [AdvanceController::class, 'destroyRepayment'])->name('advances.repayments.destroy');

            // Contracts and salaries: for whoever runs payroll. Everyone
            // reads their own payslips.
            Route::get('contracts', [ContractController::class, 'index'])->name('contracts.index');
            Route::get('contracts/people/{user}', [ContractController::class, 'show'])->name('contracts.show');
            Route::post('contracts/people/{user}', [ContractController::class, 'store'])->name('contracts.store');
            Route::put('contracts/people/{user}/file', [ContractController::class, 'saveFile'])->name('contracts.person.update');
            Route::put('contracts/{contract}', [ContractController::class, 'update'])->name('contracts.update');
            Route::post('contracts/{contract}/end', [ContractController::class, 'end'])->name('contracts.end');
            Route::delete('contracts/{contract}', [ContractController::class, 'destroy'])->name('contracts.destroy');
            Route::get('contracts/{contract}/file', [ContractController::class, 'file'])->name('contracts.file');
            Route::post('contracts/{contract}/file', [ContractController::class, 'attach'])->name('contracts.file.store');
            Route::delete('contracts/{contract}/file', [ContractController::class, 'detach'])->name('contracts.file.destroy');
            Route::post('contracts/{contract}/settlement', [SettlementController::class, 'store'])->name('settlements.store');
            Route::get('settlements/{settlement}', [SettlementController::class, 'show'])->name('settlements.show');
            Route::put('settlements/{settlement}', [SettlementController::class, 'update'])->name('settlements.update');
            Route::delete('settlements/{settlement}', [SettlementController::class, 'destroy'])->name('settlements.destroy');
            Route::post('settlements/{settlement}/approve', [SettlementController::class, 'approve'])->name('settlements.approve');
            Route::post('settlements/{settlement}/reopen', [SettlementController::class, 'reopen'])->name('settlements.reopen');
            Route::post('settlements/{settlement}/pay', [SettlementController::class, 'pay'])->name('settlements.pay');
            Route::get('settlements/{settlement}/pdf', [SettlementController::class, 'pdf'])->name('settlements.pdf');
            Route::get('payroll', [PayrollController::class, 'index'])->name('payroll.index');
            Route::post('payroll', [PayrollController::class, 'store'])->middleware('throttle:60,60')->name('payroll.store');
            Route::get('payroll/settings', [PayrollController::class, 'settings'])->name('payroll.settings');
            Route::put('payroll/settings', [PayrollController::class, 'updateSettings'])->name('payroll.settings.update');
            Route::put('payroll/rules', [PayrollController::class, 'updateRules'])->name('payroll.rules.update');
            Route::put('payroll/wages-file', [PayrollController::class, 'updateWagesFile'])->name('payroll.wages-file.update');
            Route::post('payroll/rates', [PayrollController::class, 'storeRate'])->name('payroll.rates.store');
            Route::post('payroll/rates/review', [PayrollController::class, 'review'])->name('payroll.rates.review');
            Route::delete('payroll/rates/{payrollRate}', [PayrollController::class, 'destroyRate'])->name('payroll.rates.destroy');
            Route::get('payroll/{payroll}', [PayrollController::class, 'show'])->whereNumber('payroll')->name('payroll.show');
            Route::delete('payroll/{payroll}', [PayrollController::class, 'destroy'])->name('payroll.destroy');
            Route::get('payroll/{payroll}/export', [PayrollController::class, 'export'])->name('payroll.export');
            Route::post('payroll/{payroll}/refresh', [PayrollController::class, 'refresh'])->name('payroll.refresh');
            Route::post('payroll/{payroll}/approve', [PayrollController::class, 'approve'])->name('payroll.approve');
            Route::post('payroll/{payroll}/reopen', [PayrollController::class, 'reopen'])->name('payroll.reopen');
            Route::post('payroll/{payroll}/pay', [PayrollController::class, 'pay'])->name('payroll.pay');
            Route::get('payroll/{payroll}/wages', [PayrollController::class, 'wages'])->name('payroll.wages');
            Route::get('payslips', [PayrollController::class, 'mine'])->name('payslips.index');
            Route::get('payslips/{payslip}/pdf', [PayrollController::class, 'pdf'])->name('payslips.pdf');
            Route::post('payslips/{payslip}/lines', [PayrollController::class, 'storeLine'])->name('payslips.lines.store');
            Route::delete('payslips/{payslip}/lines/{line}', [PayrollController::class, 'destroyLine'])->name('payslips.lines.destroy');
            Route::put('payslips/{payslip}/advance', [PayrollController::class, 'setAdvance'])->name('payslips.advance.update');
            Route::put('payslips/{payslip}/overtime', [PayrollController::class, 'setOvertime'])->name('payslips.overtime.update');

            // Purchasing and stock, when the company sells products.
            Route::middleware(EnsureStockEnabled::class)->group(function () {
                Route::get('stock', [StockController::class, 'index'])->name('stock.index');
                Route::get('stock/movements', [StockController::class, 'movements'])->name('stock.movements');
                Route::post('stock/count', [StockController::class, 'count'])->name('stock.count');
                Route::post('stock/{catalogItem}/take-out', [StockController::class, 'takeOut'])->name('stock.take-out');
                Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
                Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
                Route::patch('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
                Route::post('suppliers/{supplier}/archive', [SupplierController::class, 'archive'])->name('suppliers.archive');
                Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
                Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases.index');
                Route::get('purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
                Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store');
                Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->whereNumber('purchase')->name('purchases.show');
                Route::get('purchases/{purchase}/edit', [PurchaseController::class, 'edit'])->name('purchases.edit');
                Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update');
                Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy'])->name('purchases.destroy');
                Route::get('purchases/{purchase}/pdf', [PurchaseController::class, 'pdf'])->name('purchases.pdf');
                Route::post('purchases/{purchase}/order', [PurchaseController::class, 'order'])->name('purchases.order');
                Route::post('purchases/{purchase}/reopen', [PurchaseController::class, 'reopen'])->name('purchases.reopen');
                Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel');
                Route::post('purchases/{purchase}/close', [PurchaseController::class, 'close'])->name('purchases.close');
                Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->name('purchases.receive');
                Route::post('purchases/{purchase}/send-back', [PurchaseController::class, 'sendBack'])->name('purchases.send-back');
                Route::post('purchases/{purchase}/payments', [PurchaseController::class, 'pay'])->name('purchases.payments.store');
                Route::delete('purchases/{purchase}/payments/{payment}', [PurchaseController::class, 'destroyPayment'])->name('purchases.payments.destroy');
            });

            Route::get('profit', [ProfitController::class, 'index'])->name('profit.index');
            Route::get('profit/export', [ProfitController::class, 'export'])->name('profit.export');
        });

        // Projects: /acme/projects/VTX (list) and /acme/projects/VTX/board.
        Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
        Route::get('projects/{project}/board', [ProjectController::class, 'show'])->name('projects.board');
        Route::get('projects/{project}/files', [ProjectController::class, 'show'])->name('projects.files');
        Route::get('projects/{project}/members', [ProjectController::class, 'show'])->name('projects.members');
        Route::get('projects/{project}/activity', [ProjectController::class, 'show'])->name('projects.activity');
        Route::get('projects/{project}/github', [ProjectController::class, 'show'])->name('projects.github');
        Route::get('projects/{project}/timeline', [ProjectController::class, 'show'])->name('projects.timeline');
        Route::get('projects/{project}/backlog', [ProjectController::class, 'show'])->name('projects.backlog');
        Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
        Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
        Route::post('projects/{project}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
        Route::delete('projects/{project}/archive', [ProjectController::class, 'restore'])->name('projects.restore');

        Route::get('projects/{project}/settings', [ProjectSettingsController::class, 'edit'])->name('projects.settings');
        // Project settings → Teams channel (T-506).
        Route::put('projects/{project}/budget', [ProjectBudgetController::class, 'update'])->name('projects.budget.update');
        Route::delete('projects/{project}/budget', [ProjectBudgetController::class, 'destroy'])->name('projects.budget.destroy');
        Route::put('projects/{project}/channel', [ProjectChannelController::class, 'update'])->name('projects.channel.update');
        Route::post('projects/{project}/channel/test', [ProjectChannelController::class, 'test'])->middleware('throttle:10,1')->name('projects.channel.test');
        Route::delete('projects/{project}/channel', [ProjectChannelController::class, 'destroy'])->name('projects.channel.destroy');
        // Project settings → GitHub: the repositories linked to the project.
        Route::post('projects/{project}/repositories', [ProjectRepositoryController::class, 'store'])->name('projects.repositories.store');
        Route::delete('projects/{project}/repositories/{repository}', [ProjectRepositoryController::class, 'destroy'])->name('projects.repositories.destroy');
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
        Route::post('projects/{project}/task-fields', [ProjectSettingsController::class, 'storeTaskField'])->name('projects.task-fields.store');
        Route::post('projects/{project}/task-fields/reorder', [ProjectSettingsController::class, 'reorderTaskFields'])->name('projects.task-fields.reorder');
        Route::put('projects/{project}/task-fields/{taskField}', [ProjectSettingsController::class, 'updateTaskField'])->name('projects.task-fields.update');
        Route::delete('projects/{project}/task-fields/{taskField}', [ProjectSettingsController::class, 'destroyTaskField'])->name('projects.task-fields.destroy');

        // Milestones (T-304).
        Route::post('projects/{project}/template', [ProjectTemplateController::class, 'store'])->name('projects.template.store');
        Route::delete('project-templates/{projectTemplate}', [ProjectTemplateController::class, 'destroy'])->whereNumber('projectTemplate')->name('project-templates.destroy');
        Route::post('projects/{project}/milestones', [MilestoneController::class, 'store'])->name('projects.milestones.store');
        Route::patch('projects/{project}/milestones/{milestone}', [MilestoneController::class, 'update'])->name('projects.milestones.update');
        Route::delete('projects/{project}/milestones/{milestone}', [MilestoneController::class, 'destroy'])->name('projects.milestones.destroy');

        // Sprints and the backlog (T-501).
        Route::post('projects/{project}/sprints', [SprintController::class, 'store'])->name('projects.sprints.store');
        Route::patch('projects/{project}/sprints/{sprint}', [SprintController::class, 'update'])->name('projects.sprints.update');
        Route::delete('projects/{project}/sprints/{sprint}', [SprintController::class, 'destroy'])->name('projects.sprints.destroy');
        Route::post('projects/{project}/sprints/{sprint}/start', [SprintController::class, 'start'])->name('projects.sprints.start');
        Route::post('projects/{project}/sprints/{sprint}/complete', [SprintController::class, 'complete'])->name('projects.sprints.complete');
        Route::post('projects/{project}/backlog/move', [SprintController::class, 'moveTasks'])->name('projects.backlog.move');

        // Tasks.
        Route::post('projects/{project}/tasks', [TaskController::class, 'store'])->name('tasks.store');
        Route::post('projects/{project}/tasks/reorder', [TaskController::class, 'reorder'])->name('tasks.reorder');
        Route::patch('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
        Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
        Route::put('tasks/{task}/repeat', [TaskController::class, 'repeat'])->name('tasks.repeat.update');
        Route::delete('tasks/{task}/repeat', [TaskController::class, 'stopRepeating'])->name('tasks.repeat.destroy');
        Route::post('tasks/{task}/move', [TaskController::class, 'move'])->name('tasks.move');
        Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
        Route::post('tasks/{task}/dependencies', [TaskController::class, 'addDependency'])->name('tasks.dependencies.store');
        Route::delete('tasks/{task}/dependencies/{blocker}', [TaskController::class, 'removeDependency'])->name('tasks.dependencies.destroy');

        Route::get('my-tasks', MyTasksController::class)->name('my-tasks.index');

        // Comments on tasks and projects (T-401).
        Route::post('tasks/{task}/comments', [CommentController::class, 'storeForTask'])->name('tasks.comments.store');
        Route::post('projects/{project}/comments', [CommentController::class, 'storeForProject'])->name('projects.comments.store');
        Route::patch('comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
        Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

        // Notifications (T-403): the page, and the bell's actions.
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/open', [NotificationController::class, 'open'])
            ->whereUuid('notification')->name('notifications.open');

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

        // Reports (T-507, T-511): projects, people and departments, with CSV and PDF.
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [ReportController::class, 'export'])->middleware('throttle:10,1')->name('reports.export');
        Route::get('reports/exports/{report}', [ReportController::class, 'download'])
            ->middleware('signed')->name('reports.exports.download');

        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('timesheets/{timesheet}/approve', [ApprovalController::class, 'approve'])->name('timesheets.approve');
        Route::post('timesheets/{timesheet}/reject', [ApprovalController::class, 'reject'])->name('timesheets.reject');
        Route::post('timesheets/{timesheet}/reopen', [ApprovalController::class, 'reopen'])->name('timesheets.reopen');

        // Files (T-406 to T-409): /acme/files?folder=12&file=34.
        Route::get('files', [FileController::class, 'index'])->name('files.index');
        Route::post('files/folders', [FileController::class, 'storeFolder'])->name('files.folders.store');
        Route::post('files/upload', [FileController::class, 'upload'])->middleware('throttle:uploads')->name('files.upload');
        Route::patch('files/folders/{folder}', [FileController::class, 'updateFolder'])->name('files.folders.update');
        Route::delete('files/folders/{folder}', [FileController::class, 'destroyFolder'])->name('files.folders.destroy');
        Route::patch('files/items/{file}', [FileController::class, 'updateFile'])->name('files.items.update');
        Route::delete('files/items/{file}', [FileController::class, 'destroyFile'])->name('files.items.destroy');
        Route::get('files/items/{file}/download', [FileController::class, 'download'])->name('files.items.download');
        Route::post('files/items/{file}/versions/{version}/restore', [FileController::class, 'restoreVersion'])->name('files.versions.restore');
        Route::post('files/trash/{type}/{id}/restore', [FileController::class, 'restore'])
            ->whereIn('type', ['folder', 'file'])->whereNumber('id')->withoutScopedBindings()->name('files.trash.restore');
        Route::delete('files/trash/{type}/{id}', [FileController::class, 'purge'])
            ->whereIn('type', ['folder', 'file'])->whereNumber('id')->withoutScopedBindings()->name('files.trash.purge');

        Route::post('files/{type}/{id}/shares', [FileAccessController::class, 'share'])
            ->whereIn('type', ['folder', 'file'])->whereNumber('id')->withoutScopedBindings()->middleware('throttle:invitations')->name('files.shares.store');
        Route::delete('files/shares/{grant}', [FileAccessController::class, 'revoke'])->name('files.shares.destroy');
        Route::post('files/{type}/{id}/restrict', [FileAccessController::class, 'restrict'])
            ->whereIn('type', ['folder', 'file'])->whereNumber('id')->withoutScopedBindings()->name('files.restrict');
        Route::post('files/{type}/{id}/reclaim', [FileAccessController::class, 'reclaim'])
            ->whereIn('type', ['folder', 'file'])->whereNumber('id')->withoutScopedBindings()->name('files.reclaim');
        Route::post('files/{type}/{id}/requests', [FileAccessController::class, 'requestAccess'])
            ->whereIn('type', ['folder', 'file'])->whereNumber('id')->withoutScopedBindings()->middleware('throttle:10,1')->name('files.requests.store');
        Route::post('files/requests/{accessRequest}/approve', [FileAccessController::class, 'approve'])->name('files.requests.approve');
        Route::post('files/requests/{accessRequest}/reject', [FileAccessController::class, 'reject'])->name('files.requests.reject');

        Route::get('files/admin', [FileAdminController::class, 'index'])->name('files.admin.index');
        Route::get('files/admin/export', [FileAdminController::class, 'export'])->name('files.admin.export');
        Route::post('files/admin/settings', [FileAdminController::class, 'settings'])->name('files.admin.settings');

        Route::post('tasks/{task}/attachments', [TaskAttachmentController::class, 'store'])
            ->middleware('throttle:uploads')->name('tasks.attachments.store');

        // Meetings (T-310 to T-314): /acme/meetings/12.
        Route::get('meetings', [MeetingController::class, 'index'])->name('meetings.index');
        Route::post('meetings', [MeetingController::class, 'store'])->middleware('throttle:invitations')->name('meetings.store');
        Route::post('meetings/settings', [MeetingController::class, 'settings'])->name('meetings.settings');
        Route::get('meetings/{meeting}', [MeetingController::class, 'show'])->name('meetings.show');
        Route::patch('meetings/{meeting}', [MeetingController::class, 'update'])->name('meetings.update');
        Route::post('meetings/{meeting}/cancel', [MeetingController::class, 'cancel'])->name('meetings.cancel');
        Route::post('meetings/{meeting}/files', [MeetingController::class, 'upload'])->middleware('throttle:uploads')->name('meetings.files.store');
        Route::get('meetings/{meeting}/invite.ics', [MeetingController::class, 'ics'])->name('meetings.ics');
        Route::post('meetings/{meeting}/respond', [MeetingWorkController::class, 'respond'])->name('meetings.respond');
        Route::put('meetings/{meeting}/agenda', [MeetingWorkController::class, 'agenda'])->name('meetings.agenda.update');
        Route::put('meetings/{meeting}/minutes', [MeetingWorkController::class, 'minutes'])->name('meetings.minutes.update');
        Route::post('meetings/{meeting}/minutes/close', [MeetingWorkController::class, 'closeMinutes'])->name('meetings.minutes.close');
        Route::post('meetings/summaries', [MeetingSummaryController::class, 'turn'])->name('meetings.summaries');
        Route::post('meetings/{meeting}/summary', [MeetingSummaryController::class, 'store'])->middleware('throttle:10,1')->name('meetings.summary.store');
        Route::put('meetings/{meeting}/summary', [MeetingSummaryController::class, 'update'])->name('meetings.summary.update');
        Route::delete('meetings/{meeting}/summary', [MeetingSummaryController::class, 'destroy'])->name('meetings.summary.destroy');
        Route::put('meetings/{meeting}/attendance', [MeetingWorkController::class, 'attendance'])->name('meetings.attendance.update');
        Route::post('meetings/{meeting}/attendance/confirm', [MeetingWorkController::class, 'confirmAttendance'])->name('meetings.attendance.confirm');
        Route::post('meetings/{meeting}/action-items', [MeetingWorkController::class, 'storeActionItem'])->name('meetings.action-items.store');
        Route::patch('meetings/{meeting}/action-items/{actionItem}', [MeetingWorkController::class, 'updateActionItem'])->name('meetings.action-items.update');
        Route::delete('meetings/{meeting}/action-items/{actionItem}', [MeetingWorkController::class, 'destroyActionItem'])->name('meetings.action-items.destroy');
        Route::post('meetings/{meeting}/action-items/{actionItem}/task', [MeetingWorkController::class, 'convertActionItem'])->name('meetings.action-items.convert');
        Route::post('meetings/{meeting}/online/retry', [OnlineMeetingController::class, 'retry'])->middleware('throttle:10,1')->name('meetings.online.retry');
        Route::post('meetings/{meeting}/online/link', [OnlineMeetingController::class, 'link'])->middleware('throttle:10,1')->name('meetings.online.link');
        Route::post('meetings/{meeting}/attendance/sync', [OnlineMeetingController::class, 'sync'])->name('meetings.attendance.sync');
        Route::post('meetings/{meeting}/time', [MeetingWorkController::class, 'logTime'])->name('meetings.time.store');
        Route::delete('meetings/{meeting}/time', [MeetingWorkController::class, 'dismissTime'])->name('meetings.time.destroy');

        // Chat (T-410 to T-414): /acme/chat?c=12.
        Route::get('chat', [ChatController::class, 'index'])->name('chat.index');
        Route::post('chat/direct', [ChatController::class, 'direct'])->name('chat.direct.store');
        Route::post('chat/groups', [ChatController::class, 'group'])->name('chat.groups.store');
        Route::post('chat/rooms', [ChatController::class, 'room'])->name('chat.rooms.store');
        Route::post('chat/settings', [ChatController::class, 'settings'])->name('chat.settings');
        Route::get('chat/{conversation}/messages', [ChatController::class, 'older'])->whereNumber('conversation')->name('chat.messages.index');
        Route::post('chat/{conversation}/messages', [MessageController::class, 'store'])->whereNumber('conversation')->middleware('throttle:chat')->name('chat.messages.store');
        Route::patch('chat/{conversation}', [ChatController::class, 'update'])->whereNumber('conversation')->name('chat.update');
        Route::post('chat/{conversation}/members', [ChatController::class, 'addMembers'])->whereNumber('conversation')->name('chat.members.store');
        Route::delete('chat/{conversation}/members/{user}', [ChatController::class, 'removeMember'])->whereNumber('conversation')->whereNumber('user')->name('chat.members.destroy');
        Route::put('chat/{conversation}/members/{user}/role', [ChatController::class, 'role'])->whereNumber('conversation')->whereNumber('user')->name('chat.members.role');
        Route::post('chat/{conversation}/join', [ChatController::class, 'join'])->whereNumber('conversation')->name('chat.join');
        Route::post('chat/{conversation}/archive', [ChatController::class, 'archive'])->whereNumber('conversation')->name('chat.archive');
        Route::post('chat/{conversation}/read', [ChatController::class, 'read'])->whereNumber('conversation')->name('chat.read');
        Route::post('chat/{conversation}/mute', [ChatController::class, 'mute'])->whereNumber('conversation')->name('chat.mute');
        Route::patch('chat/messages/{message}', [MessageController::class, 'update'])->name('chat.messages.update');
        Route::delete('chat/messages/{message}', [MessageController::class, 'destroy'])->name('chat.messages.destroy');
        Route::post('chat/messages/{message}/reactions', [MessageController::class, 'react'])->name('chat.messages.react');
        Route::post('chat/messages/{message}/pin', [MessageController::class, 'pin'])->name('chat.messages.pin');
        Route::post('chat/messages/{message}/task', [MessageController::class, 'task'])->name('chat.messages.task');

        // The Calendar (T-303): a month or a week of meetings, task dates and milestones.
        Route::get('calendar', [CalendarController::class, 'index'])->name('calendar.index');
    });
