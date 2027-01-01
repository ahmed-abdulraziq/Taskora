<?php

namespace App\Http\Middleware;

use App\Domain\Chat\Actions\MarkDelivered;
use App\Domain\Chat\Queries\ChatPresenter;
use App\Domain\Collaboration\Queries\NotificationCenter;
use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Support\Erp;
use App\Domain\Files\Queries\AccessReviewers;
use App\Domain\Handbook\Support\Readers;
use App\Domain\Identity\Enums\SocialProvider;
use App\Domain\Market\Support\Market;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Requests\Support\RequestAccess;
use App\Domain\Shared\Enums\Locale;
use App\Domain\TimeTracking\Queries\ApprovalQueue;
use App\Domain\TimeTracking\Support\Approvers;
use App\Http\Presenters\TimerState;
use App\Rules\Turnstile;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => $locale = (Locale::tryFrom(app()->getLocale()) ?? Locale::default())->value,
            'direction' => Locale::from($locale)->direction(),
            'locales' => Locale::codes(),
            'auth' => [
                'user' => $request->user(),
            ],
            'currentCompany' => fn () => $this->currentCompany($request),
            'companies' => fn () => $request->user()
                ?->companies()
                ->orderBy('name')
                ->get(['companies.id', 'companies.name', 'companies.slug', 'companies.logo_path'])
                ->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug, 'logo_url' => $c->logo_url, 'role' => $c->membership->role->value])
                ->all() ?? [],
            // The sidebar's project list: active projects the user can see.
            'projects' => fn () => $this->sidebarProjects($request),
            // The running timer, shown at the top of every company page.
            'timer' => fn () => app(TimerState::class)->for($request->user()),
            // Timesheets waiting for this user's approval; null when they
            // review nobody (no Approvals menu item).
            'approvals' => fn () => $this->approvals($request),
            // What people asked the company for and waits for this user.
            'requestsWaiting' => fn () => $request->user() && app(CurrentCompany::class)->check() ? app(RequestAccess::class)->waitingFor($request->user())->count() : 0,
            // Announcements and pages this user hasn't read yet.
            'handbookUnread' => fn () => $request->user() && app(CurrentCompany::class)->check() ? app(Readers::class)->unread($request->user()) : 0,
            // Unread chat messages, for the Chat menu item (T-413).
            'chatUnread' => fn () => $this->chatUnread($request),
            // The bell (T-403): the unread count on every page, the latest
            // ones only when it opens.
            'notificationsUnread' => fn () => $this->notificationsUnread($request),
            'notificationFeed' => Inertia::optional(fn () => $this->notificationFeed($request)),
            'socialProviders' => fn () => array_map(
                fn (SocialProvider $p) => ['key' => $p->value, 'label' => $p->label()],
                SocialProvider::enabled(),
            ),
            // Whether the freelancer marketplace is there for this visitor.
            'market' => fn () => Market::openTo($request->user()),
            'turnstileSiteKey' => fn () => Turnstile::enabled() ? config('services.turnstile.site_key') : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * A page that shows what is unread has received it: that is what the
     * delivered marks in chat mean.
     */
    private function chatUnread(Request $request): int
    {
        $user = $request->user();

        if (! $user || ! app(CurrentCompany::class)->check()) {
            return 0;
        }

        app(MarkDelivered::class)->handle($user);

        return app(ChatPresenter::class)->totalUnread($user);
    }

    private function notificationsUnread(Request $request): int
    {
        $company = app(CurrentCompany::class)->get();

        return $request->user() && $company ? app(NotificationCenter::class)->unread($request->user(), $company) : 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function notificationFeed(Request $request): array
    {
        $company = app(CurrentCompany::class)->get();

        return $request->user() && $company
            ? app(NotificationCenter::class)->page($request->user(), $company, null, 10)['items']
            : [];
    }

    /**
     * @return array<int, array{key: string, name: string, color: string, icon: string}>
     */
    private function sidebarProjects(Request $request): array
    {
        $user = $request->user();

        if (! $user || ! app(CurrentCompany::class)->check()) {
            return [];
        }

        return app(ProjectAccess::class)->visibleProjects($user)
            ->whereNull('archived_at')
            ->orderBy('position')
            ->orderBy('id')
            ->limit(50)
            ->get(['key', 'name', 'color', 'icon'])
            ->map(fn (Project $p) => ['key' => $p->key, 'name' => $p->name, 'color' => $p->color, 'icon' => $p->icon])
            ->values()
            ->all();
    }

    /**
     * Timesheets and file access requests waiting for this user. Null when
     * they review nobody's time and no request waits (no Approvals item).
     *
     * @return array{pending: int}|null
     */
    private function approvals(Request $request): ?array
    {
        $user = $request->user();

        if (! $user || ! app(CurrentCompany::class)->check()) {
            return null;
        }

        $requests = app(AccessReviewers::class)->pendingFor($user)->count();
        $reviewsTime = app(Approvers::class)->reviewsAnyone($user);

        if (! $reviewsTime && $requests === 0) {
            return null;
        }

        return ['pending' => ($reviewsTime ? app(ApprovalQueue::class)->pendingCount($user) : 0) + $requests];
    }

    /**
     * The company of this page (or the user's default one), with the user's role and permissions, so
     * the UI can hide what the user can't do. The server checks again on
     * every action.
     *
     * @return array<string, mixed>|null
     */
    private function currentCompany(Request $request): ?array
    {
        $current = app(CurrentCompany::class);
        $company = $current->get();
        $membership = $current->membership();

        // Pages outside a company (settings, onboarding) show the company
        // the user last worked in, so the menu still leads somewhere.
        if (! $company && ($user = $request->user())) {
            $company = $user->defaultCompany();
            $membership = $company?->getRelationValue('membership');
        }

        if (! $company || ! $membership) {
            return null;
        }

        return [
            'id' => $company->id,
            'name' => $company->name,
            'slug' => $company->slug,
            'logo_url' => $company->logo_url,
            'role' => $membership->role->value,
            'permissions' => array_map(fn ($p) => $p->value, $membership->permissions()),
            // The ERP section in the menu: null when it's off, or for Guests.
            'erp' => $this->erp($request, $company, $membership),
        ];
    }

    /**
     * @return array{profit: bool, stock: bool}|null
     */
    private function erp(Request $request, Company $company, Membership $membership): ?array
    {
        $erp = app(Erp::class);

        if (! $erp->visibleTo($membership) || ! $erp->enabled($company)) {
            return null;
        }

        return [
            // A project's lead may see profit without erp.finance.
            'profit' => $membership->can(CompanyPermission::ErpFinance)
                || (app(CurrentCompany::class)->check() && $request->user() && $erp->profitProjectIds($request->user()) !== []),
            'stock' => $membership->can(CompanyPermission::ErpStock) && $erp->settings($company)->uses_stock,
        ];
    }
}
