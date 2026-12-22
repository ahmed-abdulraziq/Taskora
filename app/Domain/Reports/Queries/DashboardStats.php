<?php

namespace App\Domain\Reports\Queries;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Reports\Support\DashboardCache;
use App\Domain\Sprints\Queries\SprintReport;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The three cards at the top of the dashboard, over the active projects
 * the user can see:
 *
 * - Overall tasks (T-205): top-level tasks by status group, the same
 *   tasks the project list shows.
 * - Project track (T-206): per month, tasks completed, tasks created and
 *   hours logged, for one project or all of them; or, for one project,
 *   its velocity over the last sprints (T-502).
 * - Project progress (T-207): the average project progress and the
 *   on-time rate (tasks due in the last 30 days that were done by their
 *   due date), each compared with a week ago.
 */
class DashboardStats
{
    public const PERIODS = [3, 6, 12];

    public const METRICS = ['tasks', 'velocity'];

    public function __construct(
        private ProjectAccess $access,
        private CurrentCompany $current,
        private CompanyCalendar $calendar,
        private DashboardCache $cache,
        private SprintReport $sprints,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, ?int $projectId = null, int $months = 6, string $metric = 'tasks'): array
    {
        $months = in_array($months, self::PERIODS, true) ? $months : 6;
        $projectIds = $this->projectIds($user);

        if ($projectId !== null && ! in_array($projectId, $projectIds, true)) {
            $projectId = null;
        }

        $scope = $this->current->can(CompanyPermission::ViewAllProjects) ? 'all' : 'u'.$user->id;
        $companyId = (int) $this->current->id();

        /** @var array{overall: array<string, mixed>, track: array<string, mixed>, progress: array<string, mixed>} $stats */
        $stats = $this->cache->remember($companyId, "{$scope}:{$projectId}:{$months}:{$this->calendar->today()->toDateString()}", fn () => [
            'overall' => $this->overall($projectIds),
            'track' => $this->track($projectId ? [$projectId] : $projectIds, $months, $projectId),
            'progress' => $this->progress($projectIds),
        ]);

        // Velocity is one project's, read fresh: completing a sprint
        // changes it without touching any task.
        $project = $projectId !== null && $metric === 'velocity' ? Project::query()->find($projectId) : null;
        $stats['track']['metric'] = $project ? 'velocity' : 'tasks';
        $stats['track']['velocity'] = $project ? $this->sprints->velocity($project) : null;

        return $stats;
    }

    /**
     * @return list<int>
     */
    public function projectIds(User $user): array
    {
        return array_values($this->access->visibleProjects($user)
            ->whereNull('archived_at')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    /**
     * @param  list<int>  $projectIds
     * @return array{total: int, projects: int, ongoing: int, review: int, done: int}
     */
    public function overall(array $projectIds): array
    {
        $rows = DB::table('tasks')
            ->where('tasks.company_id', $this->current->id())
            ->join('task_statuses', 'task_statuses.id', '=', 'tasks.status_id')
            ->whereIn('tasks.project_id', $projectIds ?: [0])
            ->whereNull('tasks.parent_id')
            ->groupBy('task_statuses.category')
            ->select('task_statuses.category')
            ->selectRaw('COUNT(*) as n')
            ->pluck('n', 'category');

        $ongoing = (int) ($rows['todo'] ?? 0) + (int) ($rows['in_progress'] ?? 0);
        $review = (int) ($rows['review'] ?? 0);
        $done = (int) ($rows['done'] ?? 0);

        return [
            'total' => $ongoing + $review + $done,
            'projects' => count($projectIds),
            'ongoing' => $ongoing,
            'review' => $review,
            'done' => $done,
        ];
    }

    /**
     * @param  list<int>  $projectIds
     * @return array<string, mixed>
     */
    public function track(array $projectIds, int $months, ?int $projectId = null): array
    {
        $tz = $this->calendar->timezone();
        $thisMonth = $this->calendar->today()->startOfMonth();
        $first = $thisMonth->subMonths($months - 1);
        // One month more, to compare the first month with the one before.
        $since = $first->subMonth();
        $sinceUtc = CarbonImmutable::parse($since->toDateString(), $tz)->utc();

        $buckets = [];

        for ($m = $since; $m->lessThanOrEqualTo($thisMonth); $m = $m->addMonth()) {
            $buckets[$m->format('Y-m')] = ['month' => $m->format('Y-m'), 'completed' => 0, 'created' => 0, 'hours' => 0.0];
        }

        $tasks = Task::query()
            ->whereIn('project_id', $projectIds ?: [0])
            ->whereNull('parent_id')
            ->where(fn ($q) => $q->where('created_at', '>=', $sinceUtc)->orWhere('completed_at', '>=', $sinceUtc))
            ->toBase()
            ->get(['created_at', 'completed_at']);

        foreach ($tasks as $task) {
            foreach (['created' => $task->created_at, 'completed' => $task->completed_at] as $field => $at) {
                if ($at === null) {
                    continue;
                }

                $key = CarbonImmutable::parse($at, 'UTC')->setTimezone($tz)->format('Y-m');

                if (isset($buckets[$key])) {
                    $buckets[$key][$field]++;
                }
            }
        }

        $hours = TimeEntry::query()
            ->whereIn('project_id', $projectIds ?: [0])
            ->where('spent_on', '>=', $since->toDateString())
            ->toBase()
            ->get(['spent_on', 'duration_seconds', 'running_user_id', 'started_at']);

        foreach ($hours as $row) {
            $key = substr((string) $row->spent_on, 0, 7);
            $seconds = $row->running_user_id
                ? max(0, now()->getTimestamp() - CarbonImmutable::parse($row->started_at, 'UTC')->getTimestamp())
                : (int) $row->duration_seconds;

            if (isset($buckets[$key])) {
                $buckets[$key]['hours'] += $seconds / 3600;
            }
        }

        $series = array_values(array_map(fn ($b) => [...$b, 'hours' => round($b['hours'], 1)], $buckets));
        $shown = array_slice($series, 1);
        $current = $series[count($series) - 1]['completed'];
        $previous = $series[count($series) - 2]['completed'] ?? 0;

        return [
            'project_id' => $projectId,
            'months' => $months,
            'series' => $shown,
            'completed' => array_sum(array_column($shown, 'completed')),
            'this_month' => $current,
            'last_month' => $previous,
            'difference' => $current - $previous,
            'change' => $this->change($current, $previous),
        ];
    }

    /**
     * @param  list<int>  $projectIds
     * @return array<string, mixed>
     */
    public function progress(array $projectIds): array
    {
        $now = now();
        $weekAgo = $now->subDays(7);

        $tasks = Task::query()
            ->whereIn('project_id', $projectIds ?: [0])
            ->whereNull('parent_id')
            ->toBase()
            ->get(['project_id', 'story_points', 'created_at', 'completed_at', 'due_on']);

        $performing = $this->averageProgress($tasks, $now);
        $performingBefore = $this->averageProgress($tasks, $weekAgo);

        $today = $this->calendar->today();
        $onTime = $this->onTimeRate($tasks, $today);
        $onTimeBefore = $this->onTimeRate($tasks, $today->subDays(7));

        return [
            'performing' => $performing,
            'performing_change' => $performing !== null && $performingBefore !== null ? round($performing - $performingBefore, 1) : null,
            'on_time' => $onTime,
            'on_time_change' => $onTime !== null && $onTimeBefore !== null ? round($onTime - $onTimeBefore, 1) : null,
        ];
    }

    /**
     * The average of every project's progress as it stood at $at, worked
     * out the way CalculateProjectProgress does it (story points when the
     * project uses them, task counts otherwise).
     *
     * @param  Collection<int, \stdClass>  $tasks
     */
    public function averageProgress(Collection $tasks, CarbonImmutable $at): ?float
    {
        $values = [];

        foreach ($tasks->groupBy('project_id') as $projectTasks) {
            $existing = $projectTasks->filter(fn ($t) => $t->created_at === null || CarbonImmutable::parse($t->created_at, 'UTC')->lessThanOrEqualTo($at));

            if ($existing->isEmpty()) {
                continue;
            }

            $isDone = fn ($t) => $t->completed_at !== null && CarbonImmutable::parse($t->completed_at, 'UTC')->lessThanOrEqualTo($at);
            $points = (int) $existing->sum('story_points');

            $values[] = $points > 0
                ? 100 * (int) $existing->filter($isDone)->sum('story_points') / $points
                : 100 * $existing->filter($isDone)->count() / $existing->count();
        }

        return $values === [] ? null : round(array_sum($values) / count($values), 1);
    }

    /**
     * Of the tasks due in the 30 days up to $day, the share done by their
     * due date (on the company's calendar).
     *
     * @param  Collection<int, \stdClass>  $tasks
     */
    public function onTimeRate(Collection $tasks, CarbonImmutable $day): ?float
    {
        $tz = $this->calendar->timezone();
        $from = $day->subDays(29)->toDateString();
        $to = $day->toDateString();

        $due = $tasks->filter(function ($t) use ($from, $to) {
            $date = $t->due_on ? substr((string) $t->due_on, 0, 10) : null;

            return $date !== null && $date >= $from && $date <= $to;
        });

        if ($due->isEmpty()) {
            return null;
        }

        $onTime = $due->filter(fn ($t) => $t->completed_at !== null
            && CarbonImmutable::parse($t->completed_at, 'UTC')->setTimezone($tz)->toDateString() <= substr((string) $t->due_on, 0, 10));

        return round(100 * $onTime->count() / $due->count(), 1);
    }

    private function change(int|float $current, int|float $previous): ?float
    {
        if ($previous == 0) {
            return $current == 0 ? 0.0 : null;
        }

        return round(100 * ($current - $previous) / $previous, 1);
    }
}
