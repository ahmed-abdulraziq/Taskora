<?php

namespace App\Support;

use App\Domain\Chat\Models\Conversation;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Meetings\Models\Meeting;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Times the main pages from inside the app and counts their database
 * queries (T-415), so slow pages and repeated queries (N+1) show up in
 * numbers. Used by `php artisan taskora:perf` and the performance test.
 */
class PageTimings
{
    private int $queries = 0;

    private float $queryMs = 0.0;

    /** @var array<string, int> */
    private array $statements = [];

    private bool $listening = false;

    public function __construct(private Application $app) {}

    /**
     * Companies to measure: the biggest, then ones spread down to the
     * smallest, each with its Owner and its busiest Member.
     *
     * @return array<int, array{company: Company, people: array<string, User>}>
     */
    public function samples(int $count): array
    {
        $companies = Company::query()->withCount('memberships')->orderByDesc('memberships_count')->orderBy('id')->get();

        if ($companies->isEmpty()) {
            return [];
        }

        $step = max(1, intdiv($companies->count(), max(1, $count)));
        $picked = $companies->values()->filter(fn (Company $c, int $i) => $i % $step === 0)->take($count);

        return $picked->map(function (Company $company) {
            $owner = User::query()->whereIn('id', $company->memberships()->where('role', CompanyRole::Owner)->select('user_id'))->first();
            $member = User::query()
                ->whereIn('id', $company->memberships()->where('role', CompanyRole::Member)->select('user_id'))
                ->orderByDesc(DB::table('project_user')->selectRaw('count(*)')->whereColumn('project_user.user_id', 'users.id'))
                ->first();

            return [
                'company' => $company,
                'people' => array_filter(['owner' => $owner, 'member' => $member]),
            ];
        })->values()->all();
    }

    /**
     * The main pages of a company, by label.
     *
     * @return array<string, string>
     */
    public function pagesFor(Company $company): array
    {
        $pages = [];

        $this->app->make(CurrentCompany::class)->runAs($company, function () use ($company, &$pages) {
            $project = Project::query()->whereNull('archived_at')->withCount('tasks')->orderByDesc('tasks_count')->first();
            $meeting = Meeting::query()->orderByDesc('starts_at')->first();
            $room = Conversation::query()->whereNotNull('source_type')->orderByDesc('last_message_at')->first();

            $pages = array_filter([
                'dashboard' => route('company.dashboard', $company),
                'projects' => route('projects.index', $company),
                'project list' => $project ? route('projects.show', [$company, $project]) : null,
                'project board' => $project ? route('projects.board', [$company, $project]) : null,
                'project backlog' => $project ? route('projects.backlog', [$company, $project]) : null,
                'project timeline' => $project ? route('projects.timeline', [$company, $project]) : null,
                'my tasks' => route('my-tasks.index', $company),
                'calendar' => route('calendar.index', $company),
                'time' => route('time.index', $company),
                'approvals' => route('approvals.index', $company),
                'reports' => route('reports.index', $company),
                'files' => route('files.index', $company),
                'meetings' => route('meetings.index', $company),
                'meeting' => $meeting ? route('meetings.show', [$company, $meeting]) : null,
                'chat' => route('chat.index', $company),
                'chat room' => $room ? route('chat.index', $company).'?c='.$room->id : null,
                'notifications' => route('notifications.index', $company),
                'members' => route('members.index', $company),
                'departments' => route('departments.index', $company),
                'teams' => route('teams.index', $company),
                'clients' => route('clients.index', $company),
                'admin' => route('company.admin', $company),
                'audit' => route('audit.index', $company),
            ]);
        });

        return $pages;
    }

    /**
     * Requests each page as the user: once to warm up, then $runs times.
     *
     * @param  array<string, string>  $pages
     * @return array<int, array{page: string, status: int, ms: float, queries: int, query_ms: float, repeated: int, repeated_sql: string, top: array<string, int>}>
     */
    public function measure(User $user, array $pages, int $runs = 3): array
    {
        $this->listen();
        $results = [];

        foreach ($pages as $label => $url) {
            $this->hit($user, $url);
            $times = [];
            $status = 0;

            for ($i = 0; $i < max(1, $runs); $i++) {
                $this->reset();
                $started = hrtime(true);
                $status = $this->hit($user, $url);
                $times[] = (hrtime(true) - $started) / 1e6;
            }

            arsort($this->statements);
            $top = array_key_first($this->statements);
            sort($times);

            $results[] = [
                'page' => $label,
                'status' => $status,
                'ms' => round($times[intdiv(count($times), 2)], 1),
                'queries' => $this->queries,
                'query_ms' => round($this->queryMs, 1),
                'repeated' => $top !== null ? $this->statements[$top] : 0,
                'repeated_sql' => (string) $top,
                'top' => array_slice($this->statements, 0, 5, true),
            ];
        }

        return $results;
    }

    private function hit(User $user, string $url): int
    {
        $kernel = $this->app->make(Kernel::class);
        $request = Request::create($url, 'GET', server: ['HTTP_ACCEPT' => 'text/html']);

        // Each request starts clean, the way it does in production where
        // every request is a new PHP process: no request-scoped objects
        // (and no controllers kept from the last request: see listen()).
        $this->app->forgetScopedInstances();

        Auth::guard('web')->setUser($user);

        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response->getStatusCode();
    }

    private function listen(): void
    {
        if ($this->listening) {
            return;
        }

        $this->listening = true;

        DB::listen(function (QueryExecuted $query) {
            $this->queries++;
            $this->queryMs += $query->time;
            $sql = (string) preg_replace('/\s+/', ' ', $query->sql);
            $this->statements[$sql] = ($this->statements[$sql] ?? 0) + 1;
        });

        // A route keeps its controller from the last request, and that may
        // hold the last request's company. With the route cache, the route
        // list hands out copies rather than the routes that run, so drop
        // the controller of the route each request matches.
        Event::listen(RouteMatched::class, fn (RouteMatched $event) => $event->route->flushController());
    }

    private function reset(): void
    {
        $this->queries = 0;
        $this->queryMs = 0.0;
        $this->statements = [];
    }
}
