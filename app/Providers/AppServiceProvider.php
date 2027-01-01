<?php

namespace App\Providers;

use App\Domain\Chat\Support\ChatAccess;
use App\Domain\Collaboration\Events\NotificationsChanged;
use App\Domain\Collaboration\Events\PushReady;
use App\Domain\Collaboration\Listeners\SendPush;
use App\Domain\Collaboration\Models\Comment;
use App\Domain\Collaboration\Notifications\WorkNotification;
use App\Domain\Collaboration\Observers\ProjectObserver;
use App\Domain\Collaboration\Observers\TaskObserver;
use App\Domain\Collaboration\Policies\CommentPolicy;
use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Collaboration\Support\LiveUpdates;
use App\Domain\Companies\Actions\JoinByDomain;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Policies\CompanyPolicy;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Files\Models\AccessGrant;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\Folder;
use App\Domain\Files\Policies\FileItemPolicy;
use App\Domain\Files\Support\FileAccess;
use App\Domain\Identity\Listeners\RecordSecurityEvents;
use App\Domain\Identity\Socialite\MicrosoftProvider;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Meetings\Notifications\MeetingInvitation;
use App\Domain\Meetings\Policies\MeetingPolicy;
use App\Domain\Meetings\Providers\FakeMeetingProvider;
use App\Domain\Meetings\Providers\Google\GoogleMeetProvider;
use App\Domain\Meetings\Providers\Teams\TeamsProvider;
use App\Domain\Meetings\Summaries\ClaudeSummarizer;
use App\Domain\Meetings\Summaries\MeetingSummarizer;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\ProjectTemplate;
use App\Domain\Projects\Policies\ProjectPolicy;
use App\Domain\Projects\Policies\ProjectTemplatePolicy;
use App\Domain\Reports\Support\DashboardCache;
use App\Domain\Tasks\Events\TaskChanged;
use App\Domain\Tasks\Listeners\UpdateProjectProgress;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Policies\TaskPolicy;
use App\Domain\Tasks\Support\BulkTasks;
use App\Domain\Tasks\Support\Workload;
use App\Domain\TimeTracking\Events\TimeEntryChanged;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Policies\TimeEntryPolicy;
use App\Domain\TimeTracking\Policies\TimesheetPolicy;
use App\Http\Middleware\SetCurrentCompany;
use App\Models\User;
use App\Support\Health\Health;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\SocialiteManager;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request or queued job (scoped), never shared between them.
        $this->app->scoped(CurrentCompany::class);
        // File and chat access are worked out once per request; changes
        // call flush().
        $this->app->scoped(FileAccess::class);
        // Today's date in the company's time zone, for every task in a list.
        $this->app->scoped(Workload::class);
        $this->app->scoped(ChatAccess::class);
        // Live updates are gathered per request or job and sent once.
        $this->app->scoped(LiveUpdates::class);
        $this->app->scoped(ActivityLog::class);
        $this->app->scoped(BulkTasks::class);
        // Online meeting services, each on the company's own account. The
        // fake keeps what it was asked for while the process runs.
        $this->app->bind(MeetingSummarizer::class, ClaudeSummarizer::class);
        $this->app->bind('meetings.providers.teams', TeamsProvider::class);
        $this->app->bind('meetings.providers.google_meet', GoogleMeetProvider::class);
        $this->app->singleton(FakeMeetingProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureCompanies();
        $this->configureRateLimiting();
        $this->configureSocialite();
        $this->configureApiDocs();
    }

    /**
     * The API reference at /docs/api (T-106). `php artisan optimize` builds
     * it ahead, so visits don't analyse the code each time.
     */
    protected function configureApiDocs(): void
    {
        Gate::define('viewApiDocs', fn (?User $user = null) => (bool) config('taskora.security.api_docs'));

        $this->optimizes(optimize: 'scramble:cache', clear: 'scramble:clear', key: 'api-docs');

        // Endpoints inside a company name it in the X-Company header.
        Scramble::configure()->withOperationTransformers(function (Operation $operation, RouteInfo $route): void {
            if (in_array(SetCurrentCompany::class, $route->route->gatherMiddleware(), true)) {
                $operation->addParameters([
                    Parameter::make('X-Company', 'header')
                        ->required(true)
                        ->setSchema(Schema::fromType(new StringType))
                        ->description('The company’s slug, as `GET /v1/companies` lists it.'),
                ]);
            }
        });
    }

    protected function configureCompanies(): void
    {
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(ProjectTemplate::class, ProjectTemplatePolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(TimeEntry::class, TimeEntryPolicy::class);
        Gate::policy(Timesheet::class, TimesheetPolicy::class);
        Gate::policy(Folder::class, FileItemPolicy::class);
        Gate::policy(File::class, FileItemPolicy::class);
        Gate::policy(Meeting::class, MeetingPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);

        // Shares, requests and the file log point at a folder or a file.
        Relation::morphMap([Folder::MORPH => Folder::class, File::MORPH => File::class]);

        // Each request starts afresh, and anything that changes who reaches
        // what forgets the worked-out access.
        Event::listen(RouteMatched::class, function () {
            app(FileAccess::class)->flush();
            app(ChatAccess::class)->flush();
        });
        foreach ([AccessGrant::class, Folder::class, File::class] as $model) {
            $model::saved(fn () => app(FileAccess::class)->flush());
            $model::deleted(fn () => app(FileAccess::class)->flush());
        }

        Event::listen(TaskChanged::class, UpdateProjectProgress::class);

        // The activity log and live Boards follow every change to a task or
        // a project, wherever it's made (T-402, T-404).
        Task::observe(TaskObserver::class);
        Project::observe(ProjectObserver::class);

        // The bell refreshes when a notification lands (T-403).
        Event::listen(NotificationSent::class, function (NotificationSent $event) {
            if ($event->channel !== 'database' || ! $event->notifiable instanceof User) {
                return;
            }

            $companyId = match (true) {
                $event->notification instanceof WorkNotification => $event->notification->data()['company_id'] ?? null,
                $event->notification instanceof MeetingInvitation => $event->notification->meeting->company_id,
                default => null,
            };

            if (is_int($companyId)) {
                NotificationsChanged::dispatch($companyId, $event->notifiable->id);
            }
        });
        Event::listen(PushReady::class, SendPush::class);
        Event::subscribe(RecordSecurityEvents::class);

        // A verified email can join companies that let its domain in (T-119).
        Event::listen(Verified::class, function (Verified $event) {
            if ($event->user instanceof User) {
                app(JoinByDomain::class)->handle($event->user);
            }
        });

        // /up answers 500 when the database, cache, files disk or a
        // heartbeat fails, for an uptime monitor to notice (H15).
        Event::listen(DiagnosingHealth::class, fn () => app(Health::class)->ensureHealthy());

        // Any change to a task, a project or a time entry makes the
        // company's cached dashboard numbers stale.
        Event::listen(TaskChanged::class, fn (TaskChanged $e) => app(DashboardCache::class)->flush($e->task->company_id));
        Event::listen(TimeEntryChanged::class, fn (TimeEntryChanged $e) => app(DashboardCache::class)->flush($e->entry->company_id));
        Project::saved(fn (Project $p) => app(DashboardCache::class)->flush($p->company_id));
        Project::deleted(fn (Project $p) => app(DashboardCache::class)->flush($p->company_id));
    }

    /**
     * Abuse protection. The numbers are in config/taskora.php.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('taskora.rate_limits.api_per_minute'))
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('invitations', fn (Request $request) => Limit::perHour((int) config('taskora.rate_limits.invitations_per_hour'))
            ->by('invitations:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('companies', fn (Request $request) => Limit::perHour((int) config('taskora.rate_limits.companies_per_hour'))
            ->by('companies:'.($request->user()?->id ?: $request->ip())));

        // Projects posted and offers sent on the marketplace.
        RateLimiter::for('market-posts', fn (Request $request) => Limit::perHour((int) config('taskora.rate_limits.market_posts_per_hour'))
            ->by('market-posts:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(60)->by('uploads:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('api-docs', fn (Request $request) => Limit::perMinute((int) config('taskora.rate_limits.api_docs_per_minute'))->by('api-docs:'.$request->ip()));

        RateLimiter::for('shared-links', fn (Request $request) => Limit::perMinute(60)->by('shared:'.$request->ip()));

        // What people outside a company send from its public pages: per
        // address, and for each page, so none floods a company.
        RateLimiter::for('public-forms', fn (Request $request) => [
            Limit::perMinute(5)->by('public-form:'.$request->ip()),
            Limit::perHour(30)->by('public-form-hour:'.$request->ip()),
            Limit::perHour(200)->by('public-form-page:'.$request->path()),
        ]);

        // Mobile sign-in: per email and address, so one address can't try
        // many accounts quickly and one account can't be tried from many.
        RateLimiter::for('api-token', fn (Request $request) => [
            Limit::perMinute(5)->by('api-token:'.Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by('api-token-ip:'.$request->ip()),
            Limit::perHour(30)->by('api-token-email:'.Str::lower((string) $request->input('email'))),
        ]);

        // Chat messages: 30 a minute per person (T-413).
        RateLimiter::for('chat', fn (Request $request) => Limit::perMinute(30)->by('chat:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('social', fn (Request $request) => Limit::perMinute(20)->by('social:'.$request->ip()));
    }

    /**
     * Socialite ships Google; Microsoft is our own small provider.
     */
    protected function configureSocialite(): void
    {
        $this->app->afterResolving(SocialiteFactory::class, function (SocialiteManager $socialite) {
            $socialite->extend('microsoft', fn () => $socialite->buildProvider(
                MicrosoftProvider::class,
                config('services.microsoft'),
            ));
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // A relation loaded one row at a time inside a list (N+1) fails the
        // tests (H14). In local and staging it is logged instead, so a path
        // the tests miss doesn't break the page; production is left alone.
        Model::preventLazyLoading(! app()->isProduction());

        if (! app()->runningUnitTests()) {
            Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
                Log::warning('Lazy loading ['.$relation.'] on ['.$model::class.'].');
            });
        }

        // Behind Cloudflare or a load balancer, trust it for HTTPS and the
        // visitor's IP, and always build https links in production (H4).
        $proxies = config('taskora.security.trusted_proxies');

        if (is_string($proxies) && $proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        if (app()->isProduction()) {
            URL::forceScheme('https');
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
