<?php

namespace App\Domain\Reports\Queries;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Support\LeaveDays;
use App\Domain\Projects\Models\Project;
use App\Domain\Reports\Support\Capacity;
use App\Domain\Reports\Support\ReportAudience;
use App\Domain\Reports\Support\ReportScope;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Support\Workload;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Domain\TimeTracking\Support\EntrySeconds;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Reports page (T-507, T-511): for a period, every project's progress,
 * open and overdue tasks and hours; every person's hours, utilization
 * (hours logged against their working time) and tasks; and the same added
 * up per department. Owners and Admins see the whole company, Managers
 * their departments (see ReportAudience).
 *
 * Open and overdue tasks are counted as they are today; hours and
 * finished tasks within the period. Archived projects are left out,
 * except from each client's hours (T-508), which count every project the
 * client had work logged on.
 */
class CompanyReport
{
    public const TABS = ['projects', 'members', 'departments', 'clients'];

    public function __construct(
        private ReportAudience $audience,
        private CompanyCalendar $calendar,
        private Capacity $capacity,
        private Workload $workload,
        private CurrentCompany $current,
        private LeaveDays $leave,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{from: string, to: string, department_id: int|null}
     */
    public function filters(array $input): array
    {
        $to = ! empty($input['to']) ? $this->calendar->date((string) $input['to']) : $this->calendar->today();
        $from = ! empty($input['from']) ? $this->calendar->date((string) $input['from']) : $to->subDays(29);

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        // At most a year at a time.
        if ($from->diffInDays($to) > 366) {
            $from = $to->subDays(366);
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'department_id' => ! empty($input['department_id']) ? (int) $input['department_id'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *     filters: array{from: string, to: string, department_id: int|null},
     *     scope: array{company: bool, departments: list<array{id: int, name: string}>},
     *     summary: array<string, int|null>,
     *     projects: list<array<string, mixed>>,
     *     members: list<array<string, mixed>>,
     *     departments: list<array<string, mixed>>,
     *     clients: list<array<string, mixed>>,
     * }
     */
    public function run(User $viewer, array $input): array
    {
        $filters = $this->filters($input);
        $scope = $this->audience->for($viewer, $filters['department_id']);
        $company = $this->current->get() ?? abort(404);

        $period = $this->period($filters);
        $members = $this->members($company, $scope, $filters, $period);
        $projects = $this->projects($scope, $filters, $period);
        $departments = $this->departments($scope, $members, $period);
        $options = $filters['department_id'] === null ? $scope->departmentIds : $this->audience->for($viewer)->departmentIds;

        return [
            'filters' => [...$filters, 'department_id' => $scope->departmentId],
            'scope' => [
                'company' => $scope->company,
                'departments' => array_values(Department::query()->whereIn('id', $options)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Department $d) => ['id' => $d->id, 'name' => $d->name])->all()),
            ],
            'summary' => $this->summary($scope, $filters, $projects, $members),
            'projects' => $projects,
            'members' => $members,
            'departments' => $departments,
            'clients' => $this->clients($scope, $filters),
        ];
    }

    /**
     * Rows in an export of the report: projects, people, departments and
     * clients.
     *
     * @param  array{projects: list<mixed>, members: list<mixed>, departments: list<mixed>, clients?: list<mixed>}  $report
     */
    public static function rowCount(array $report): int
    {
        return count($report['projects']) + count($report['members']) + count($report['departments']) + count($report['clients'] ?? []);
    }

    /**
     * The period's bounds in UTC, for timestamps such as completed_at.
     *
     * @param  array{from: string, to: string}  $filters
     * @return array{0: string, 1: string, 2: string}
     */
    private function period(array $filters): array
    {
        $zone = $this->calendar->timezone();
        $start = $this->calendar->date($filters['from'])->shiftTimezone($zone)->utc();
        $end = $this->calendar->date($filters['to'])->addDay()->shiftTimezone($zone)->utc();

        return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $this->calendar->today()->toDateString()];
    }

    /**
     * @param  array{from: string, to: string, department_id: int|null}  $filters
     * @param  array{0: string, 1: string, 2: string}  $period
     * @return list<array<string, mixed>>
     */
    private function members(Company $company, ReportScope $scope, array $filters, array $period): array
    {
        $memberships = Membership::query()
            ->where('company_id', $company->id)
            ->where('status', MemberStatus::Active)
            ->where('role', '!=', CompanyRole::Guest)
            ->when(! $scope->everyone(), fn ($q) => $q->whereIn('user_id', $scope->userIds ?? []))
            ->with(['user:id,name,avatar_url', 'department:id,name'])
            ->get()
            ->sortBy(fn (Membership $m) => mb_strtolower($m->user->name))
            ->values();

        $ids = array_values($memberships->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $hours = $this->hours('user_id', $filters, $ids, null);
        $load = $this->workload->forUsers($ids);
        // Approved leave isn't time they had for work.
        $away = $this->leave->awayHalves($filters['from'], $filters['to'], $ids);
        $halfDay = intdiv($this->capacity->daySeconds($company), 2);

        $done = $ids === [] ? collect() : DB::table('task_user')
            ->join('tasks', 'tasks.id', '=', 'task_user.task_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->where('tasks.company_id', $company->id)
            ->whereNull('projects.archived_at')
            ->whereIn('task_user.user_id', $ids)
            ->where('tasks.completed_at', '>=', $period[0])
            ->where('tasks.completed_at', '<', $period[1])
            ->groupBy('task_user.user_id')
            ->select('task_user.user_id')
            ->selectRaw('COUNT(*) as done')
            ->pluck('done', 'user_id');

        return array_values($memberships->map(function (Membership $m) use ($company, $filters, $hours, $load, $done, $away, $halfDay) {
            $seconds = (int) ($hours[$m->user_id]['seconds'] ?? 0);
            $capacity = max(0, $this->capacity->forPerson($company, $filters['from'], $filters['to'], $m->joined_at ?? $m->created_at) - ($away[$m->user_id] ?? 0) * $halfDay);

            return [
                'user' => ['id' => $m->user->id, 'name' => $m->user->name, 'avatar_url' => $m->user->avatar_url],
                'job_title' => $m->job_title,
                'department' => $m->department ? ['id' => $m->department->id, 'name' => $m->department->name] : null,
                'seconds' => $seconds,
                'billable_seconds' => (int) ($hours[$m->user_id]['billable_seconds'] ?? 0),
                'capacity_seconds' => $capacity,
                'utilization' => $this->percent($seconds, $capacity),
                'completed' => (int) ($done[$m->user_id] ?? 0),
                'open' => $load[$m->user_id]['open'] ?? 0,
                'overdue' => $load[$m->user_id]['overdue'] ?? 0,
            ];
        })->all());
    }

    /**
     * @param  array{from: string, to: string, department_id: int|null}  $filters
     * @param  array{0: string, 1: string, 2: string}  $period
     * @return list<array<string, mixed>>
     */
    private function projects(ReportScope $scope, array $filters, array $period): array
    {
        $projects = Project::query()
            ->whereNull('archived_at')
            ->when($scope->projectIds !== null, fn ($q) => $q->whereIn('id', $scope->projectIds ?? []))
            ->orderBy('name')
            ->get(['id', 'key', 'name', 'color', 'status', 'progress', 'due_on']);

        $ids = array_values($projects->pluck('id')->map(fn ($id) => (int) $id)->all());

        if ($ids === []) {
            return [];
        }

        [$start, $end, $today] = $period;

        $tasks = Task::query()
            ->whereIn('project_id', $ids)
            ->groupBy('project_id')
            ->select('project_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN completed_at IS NULL THEN 1 ELSE 0 END) as open')
            ->selectRaw('SUM(CASE WHEN completed_at IS NULL AND due_on < ? THEN 1 ELSE 0 END) as overdue', [$today])
            ->selectRaw('SUM(CASE WHEN completed_at >= ? AND completed_at < ? THEN 1 ELSE 0 END) as completed', [$start, $end])
            ->toBase()
            ->get()
            ->keyBy('project_id');

        $hours = $this->hours('project_id', $filters, $scope->userIds, $ids);

        return array_values($projects->map(function (Project $p) use ($tasks, $hours) {
            $t = $tasks->get($p->id);

            return [
                'project' => ['id' => $p->id, 'key' => $p->key, 'name' => $p->name, 'color' => $p->color],
                'status' => $p->status->value,
                'progress' => (int) $p->progress,
                'due_on' => $p->due_on?->toDateString(),
                'total' => (int) ($t->total ?? 0),
                'open' => (int) ($t->open ?? 0),
                'overdue' => (int) ($t->overdue ?? 0),
                'completed' => (int) ($t->completed ?? 0),
                'seconds' => (int) ($hours[$p->id]['seconds'] ?? 0),
                'billable_seconds' => (int) ($hours[$p->id]['billable_seconds'] ?? 0),
            ];
        })->all());
    }

    /**
     * Each department's people added up, with its tasks counted once even
     * when two of its people share one. People with no department make a
     * row of their own on the whole-company report.
     *
     * @param  list<array<string, mixed>>  $members
     * @param  array{0: string, 1: string, 2: string}  $period
     * @return list<array<string, mixed>>
     */
    private function departments(ReportScope $scope, array $members, array $period): array
    {
        $departments = Department::query()->whereIn('id', $scope->departmentIds)->orderBy('name')->get(['id', 'name']);
        $byDepartment = collect($members)->groupBy(fn (array $row): int => (int) ($row['department']['id'] ?? 0));
        $tasks = $this->departmentTasks($scope, $period);

        $rows = $departments->map(fn (Department $d) => $this->departmentRow(
            ['id' => $d->id, 'name' => $d->name],
            $byDepartment->get($d->id, collect()),
            $tasks->get($d->id),
        ));

        if ($scope->company && $scope->departmentId === null && $byDepartment->has(0)) {
            $rows->push($this->departmentRow(null, $byDepartment->get(0, collect()), $tasks->get(''), true));
        }

        return array_values($rows->all());
    }

    /**
     * @param  array{id: int, name: string}|null  $department
     * @param  Collection<int, array<string, mixed>>  $people
     * @return array<string, mixed>
     */
    private function departmentRow(?array $department, Collection $people, ?\stdClass $tasks, bool $unassigned = false): array
    {
        $seconds = (int) $people->sum('seconds');
        $capacity = (int) $people->sum('capacity_seconds');

        return [
            'department' => $department,
            'unassigned' => $unassigned,
            'members' => $people->count(),
            'seconds' => $seconds,
            'billable_seconds' => (int) $people->sum('billable_seconds'),
            'capacity_seconds' => $capacity,
            'utilization' => $this->percent($seconds, $capacity),
            'completed' => (int) ($tasks->completed ?? 0),
            'open' => (int) ($tasks->open ?? 0),
            'overdue' => (int) ($tasks->overdue ?? 0),
        ];
    }

    /**
     * Tasks assigned to each department's people, each task once.
     *
     * @param  array{0: string, 1: string, 2: string}  $period
     * @return Collection<array-key, \stdClass>
     */
    private function departmentTasks(ReportScope $scope, array $period): Collection
    {
        [$start, $end, $today] = $period;
        $companyId = $this->current->id();

        return DB::table('task_user')
            ->join('tasks', 'tasks.id', '=', 'task_user.task_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->join('company_user', fn ($join) => $join->on('company_user.user_id', '=', 'task_user.user_id')
                ->where('company_user.company_id', '=', $companyId))
            ->where('tasks.company_id', $companyId)
            ->whereNull('projects.archived_at')
            ->where('company_user.status', MemberStatus::Active->value)
            ->where('company_user.role', '!=', CompanyRole::Guest->value)
            ->when(! $scope->everyone(), fn ($q) => $q->whereIn('task_user.user_id', $scope->userIds ?? []))
            ->groupBy('company_user.department_id')
            ->select('company_user.department_id')
            ->selectRaw('COUNT(DISTINCT CASE WHEN tasks.completed_at IS NULL THEN tasks.id END) as open')
            ->selectRaw('COUNT(DISTINCT CASE WHEN tasks.completed_at IS NULL AND tasks.due_on < ? THEN tasks.id END) as overdue', [$today])
            ->selectRaw('COUNT(DISTINCT CASE WHEN tasks.completed_at >= ? AND tasks.completed_at < ? THEN tasks.id END) as completed', [$start, $end])
            ->get()
            ->keyBy(fn (\stdClass $row) => $row->department_id === null ? '' : (int) $row->department_id);
    }

    /**
     * Hours per client in the period (T-508), with each of its projects,
     * archived ones too. A client's row shows while it is current and has
     * projects in view, or once it has hours; work on projects with no
     * client makes a row of its own.
     *
     * @param  array{from: string, to: string, department_id: int|null}  $filters
     * @return list<array<string, mixed>>
     */
    private function clients(ReportScope $scope, array $filters): array
    {
        $hours = $this->hours('project_id', $filters, $scope->userIds, $scope->projectIds);

        $projects = Project::query()
            ->with('client:id,name,archived_at')
            ->where(fn ($q) => $q->whereNotNull('client_id')->orWhereIn('id', array_keys($hours)))
            ->when($scope->projectIds !== null, fn ($q) => $q->whereIn('id', $scope->projectIds ?? []))
            ->orderBy('name')
            ->get(['id', 'client_id', 'key', 'name', 'color', 'archived_at']);

        $rows = [];

        foreach ($projects as $p) {
            $logged = $hours[$p->id] ?? ['seconds' => 0, 'billable_seconds' => 0];
            $client = $p->client;
            $key = $p->client_id ?? 0;

            if ($logged['seconds'] === 0 && ($client === null || $client->isArchived() || $p->archived_at !== null)) {
                continue;
            }

            $rows[$key] ??= [
                'client' => $client ? ['id' => $client->id, 'name' => $client->name] : null,
                'seconds' => 0,
                'billable_seconds' => 0,
                'projects' => [],
            ];
            $rows[$key]['seconds'] += $logged['seconds'];
            $rows[$key]['billable_seconds'] += $logged['billable_seconds'];
            $rows[$key]['projects'][] = [
                'id' => $p->id,
                'key' => $p->key,
                'name' => $p->name,
                'color' => $p->color,
                'archived' => $p->archived_at !== null,
                'seconds' => $logged['seconds'],
                'billable_seconds' => $logged['billable_seconds'],
            ];
        }

        // Clients by name, then the work with no client.
        uasort($rows, fn (array $a, array $b) => [$a['client'] === null, mb_strtolower($a['client']['name'] ?? '')]
            <=> [$b['client'] === null, mb_strtolower($b['client']['name'] ?? '')]);

        return array_values(array_map(fn (array $row) => [
            ...$row,
            'non_billable_seconds' => $row['seconds'] - $row['billable_seconds'],
        ], $rows));
    }

    /**
     * @param  array{from: string, to: string, department_id: int|null}  $filters
     * @param  list<array<string, mixed>>  $projects
     * @param  list<array<string, mixed>>  $members
     * @return array<string, int|null>
     */
    private function summary(ReportScope $scope, array $filters, array $projects, array $members): array
    {
        $total = $this->hours(null, $filters, $scope->userIds, $scope->projectIds === null ? null : array_map(fn (array $p) => (int) $p['project']['id'], $projects));
        $logged = (int) collect($members)->sum('seconds');
        $capacity = (int) collect($members)->sum('capacity_seconds');

        return [
            'seconds' => (int) ($total['']['seconds'] ?? 0),
            'billable_seconds' => (int) ($total['']['billable_seconds'] ?? 0),
            'capacity_seconds' => $capacity,
            'utilization' => $this->percent($logged, $capacity),
            'projects' => count($projects),
            'members' => count($members),
            'completed' => (int) collect($projects)->sum('completed'),
            'open' => (int) collect($projects)->sum('open'),
            'overdue' => (int) collect($projects)->sum('overdue'),
        ];
    }

    /**
     * Hours logged in the period, grouped by a column (null: one total,
     * under the key ''). Null lists mean no filter.
     *
     * @param  'user_id'|'project_id'|null  $by
     * @param  array{from: string, to: string, department_id: int|null}  $filters
     * @param  list<int>|null  $userIds
     * @param  list<int>|null  $projectIds
     * @return array<int|string, array{seconds: int, billable_seconds: int}>
     */
    private function hours(?string $by, array $filters, ?array $userIds, ?array $projectIds): array
    {
        if ($userIds === [] || $projectIds === []) {
            return [];
        }

        $seconds = EntrySeconds::sql();
        $now = EntrySeconds::binding();
        $end = $this->calendar->date($filters['to'])->addDay()->toDateString();

        $rows = TimeEntry::query()
            ->where('spent_on', '>=', $filters['from'])
            ->where('spent_on', '<', $end)
            ->when($userIds !== null, fn ($q) => $q->whereIn('time_entries.user_id', $userIds ?? []))
            ->when($projectIds !== null, fn ($q) => $q->whereIn('time_entries.project_id', $projectIds ?? []))
            ->when($by !== null, fn ($q) => $q->groupBy('time_entries.'.$by)->select('time_entries.'.$by.' as grouped'))
            ->selectRaw('SUM('.$seconds.') as seconds', $now)
            ->selectRaw('SUM(CASE WHEN time_entries.billable = 1 THEN '.$seconds.' ELSE 0 END) as billable_seconds', $now)
            ->toBase()
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $key = $by === null ? '' : (int) $row->grouped;
            $out[$key] = ['seconds' => (int) $row->seconds, 'billable_seconds' => (int) $row->billable_seconds];
        }

        return $out;
    }

    private function percent(int $part, int $whole): ?int
    {
        return $whole > 0 ? (int) round($part / $whole * 100) : null;
    }
}
