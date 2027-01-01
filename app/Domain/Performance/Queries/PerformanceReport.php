<?php

namespace App\Domain\Performance\Queries;

use App\Domain\Collaboration\Models\Activity;
use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Models\LeaveDay;
use App\Domain\Erp\Models\LeaveRequest;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Projects\Support\ProjectAccess;
use App\Domain\Reports\Support\Capacity;
use App\Domain\Tasks\Enums\StatusCategory;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What someone finished each week or month, next to their own earlier
 * ones: never a single score, and never next to other people. Days of
 * leave are taken out of the days they had.
 *
 * A task counts for everyone assigned to it, when it was finished. A
 * task opened again counts only once it's finished again.
 *
 * @phpstan-type Numbers array{work_days: float, leave_days: float, done: int, points: int, with_due: int, on_time: int, estimated_seconds: int, actual_seconds: int, compared: int, reopened: int}
 * @phpstan-type Period array{start: string, end: string, work_days: float, leave_days: float, done: int, points: int, with_due: int, on_time: int, estimated_seconds: int, actual_seconds: int, compared: int, reopened: int}
 */
class PerformanceReport
{
    /** How many weeks or months the page shows. */
    public const PERIODS = 12;

    public function __construct(private CompanyCalendar $calendar, private Capacity $capacity, private ProjectAccess $projects) {}

    /**
     * @param  'week'|'month'  $by
     * @param  string|null  $at  a day in the period to look into; the running one by default
     * @return array{by: string, at: string, periods: list<Period>, usual: array{done: float|null, points: float|null, on_time: int|null, time: int|null, reopened: float|null}|null, tasks: list<array<string, mixed>>, hidden_tasks: int}
     */
    public function for(Company $company, Membership $member, User $viewer, string $by, ?string $at): array
    {
        $today = $this->calendar->date($this->calendar->today());
        $joined = $this->joined($member);
        $starts = $this->starts($by, $today, $joined);
        $chosen = $this->start($by, $at !== null ? $this->calendar->date($at) : $today);

        if (! in_array($chosen->toDateString(), array_map(fn (CarbonImmutable $d) => $d->toDateString(), $starts), true)) {
            $chosen = $starts[count($starts) - 1];
        }

        [$periods, $tasks, $logged] = $this->count($company, $member, $by, $starts, $today, $joined);
        $current = (int) array_search($chosen->toDateString(), array_column($periods, 'start'), true);
        $shown = $tasks->filter(fn (Task $task) => $this->day($task->completed_at) >= $periods[$current]['start'] && $this->day($task->completed_at) <= $periods[$current]['end']);
        $seen = $this->projects->visibleProjects($viewer)->whereKey($shown->pluck('project_id')->unique())->pluck('id')->all();
        $visible = $shown->whereIn('project_id', $seen);

        return [
            'by' => $by,
            'at' => $chosen->toDateString(),
            'periods' => $periods,
            'usual' => $this->usual(array_slice($periods, 0, $current), $periods[$current]),
            'tasks' => array_values($visible->sortByDesc('completed_at')->map(fn (Task $task) => [
                'ref' => $task->project->key.'-'.$task->number,
                'project' => $task->project->key,
                'title' => $task->title,
                'points' => $task->story_points,
                'priority' => $task->priority->value,
                'completed_on' => $this->day($task->completed_at),
                'due_on' => $task->due_on?->toDateString(),
                'estimated_seconds' => $task->estimate_minutes ? $task->estimate_minutes * 60 : null,
                'actual_seconds' => $logged[$task->id] ?? 0,
            ])->all()),
            // In projects the viewer isn't in.
            'hidden_tasks' => $shown->count() - $visible->count(),
        ];
    }

    /**
     * Each month from one to another, and what they come to together.
     *
     * @return array{periods: list<Period>, total: Numbers}
     */
    public function between(Company $company, Membership $member, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $today = $this->calendar->date($this->calendar->today());
        $joined = $this->joined($member);
        $starts = [];

        for ($start = $this->calendar->date($from)->startOfMonth(); $start->toDateString() <= $to->toDateString(); $start = $this->next('month', $start)) {
            if ($start->lessThanOrEqualTo($today) && (! $joined || $this->next('month', $start)->greaterThan($joined))) {
                $starts[] = $start;
            }
        }

        $periods = $starts === [] ? [] : $this->count($company, $member, 'month', $starts, $today, $joined)[0];
        $sum = fn (string $field): int => (int) array_sum(array_column($periods, $field));

        return ['periods' => $periods, 'total' => [
            'work_days' => (float) array_sum(array_column($periods, 'work_days')),
            'leave_days' => (float) array_sum(array_column($periods, 'leave_days')),
            'done' => $sum('done'),
            'points' => $sum('points'),
            'with_due' => $sum('with_due'),
            'on_time' => $sum('on_time'),
            'estimated_seconds' => $sum('estimated_seconds'),
            'actual_seconds' => $sum('actual_seconds'),
            'compared' => $sum('compared'),
            'reopened' => $sum('reopened'),
        ]];
    }

    /**
     * @param  'week'|'month'  $by
     * @param  non-empty-list<CarbonImmutable>  $starts
     * @return array{0: list<Period>, 1: Collection<int, Task>, 2: array<int, int>} the periods, the tasks in them, and their time
     */
    private function count(Company $company, Membership $member, string $by, array $starts, CarbonImmutable $today, ?CarbonImmutable $joined): array
    {
        $tasks = $this->tasks($member->user_id, $starts[0]);
        $logged = $this->logged($tasks);
        $reopened = $this->reopened($member->user_id, $starts[0]);
        $leave = $this->leave($member->user_id, $starts[0], $today);
        $periods = [];

        foreach ($starts as $start) {
            $end = $this->next($by, $start)->subDay();
            $last = $end->greaterThan($today) ? $today : $end;
            $first = $joined && $joined->greaterThan($start) ? $joined : $start;
            $in = fn (string $day) => $day >= $start->toDateString() && $day <= $end->toDateString();
            $done = $tasks->filter(fn (Task $task) => $in($this->day($task->completed_at)));
            $due = $done->whereNotNull('due_on');
            $timed = $done->filter(fn (Task $task) => $task->estimate_minutes > 0 && ($logged[$task->id] ?? 0) > 0);
            $halves = (int) $leave->filter(fn (LeaveDay $day) => $in($day->day->toDateString()))->sum('halves');
            $periods[] = [
                'start' => $start->toDateString(),
                'end' => $last->toDateString(),
                'work_days' => max(0, $this->capacity->workDays($company, $first, $last) - $halves / 2),
                'leave_days' => $halves / 2,
                'done' => $done->count(),
                'points' => (int) $done->sum('story_points'),
                'with_due' => $due->count(),
                'on_time' => $due->filter(fn (Task $task) => $this->day($task->completed_at) <= substr((string) $task->getRawOriginal('due_on'), 0, 10))->count(),
                'estimated_seconds' => (int) $timed->sum('estimate_minutes') * 60,
                'actual_seconds' => (int) $timed->sum(fn (Task $task) => $logged[$task->id]),
                'compared' => $timed->count(),
                'reopened' => $reopened->filter($in)->count(),
            ];
        }

        return [$periods, $tasks, $logged];
    }

    private function joined(Membership $member): ?CarbonImmutable
    {
        return $member->joined_at ? $this->calendar->date(CarbonImmutable::instance($member->joined_at)->setTimezone($this->calendar->timezone())) : null;
    }

    /**
     * What their own earlier periods come to in as many working days as
     * the chosen one had; null before there are any.
     *
     * @param  list<Period>  $before
     * @param  Period  $now
     * @return array{done: float|null, points: float|null, on_time: int|null, time: int|null, reopened: float|null}|null
     */
    private function usual(array $before, array $now): ?array
    {
        $days = array_sum(array_column($before, 'work_days'));

        if ($days <= 0) {
            return null;
        }

        $rate = fn (string $field) => round(array_sum(array_column($before, $field)) / $days * $now['work_days'], 1);
        $share = function (string $part, string $whole) use ($before): ?int {
            $of = array_sum(array_column($before, $whole));

            return $of > 0 ? (int) round(array_sum(array_column($before, $part)) / $of * 100) : null;
        };

        return [
            'done' => $rate('done'),
            'points' => $rate('points'),
            'on_time' => $share('on_time', 'with_due'),
            'time' => $share('actual_seconds', 'estimated_seconds'),
            'reopened' => $rate('reopened'),
        ];
    }

    /**
     * @return non-empty-list<CarbonImmutable> oldest first, none before they joined
     */
    private function starts(string $by, CarbonImmutable $today, ?CarbonImmutable $joined): array
    {
        $start = $this->start($by, $today);
        $starts = [$start];

        while (count($starts) < self::PERIODS) {
            $start = $by === 'week' ? $start->subWeek() : $start->subMonthNoOverflow();

            if ($joined && $this->next($by, $start)->lessThanOrEqualTo($joined)) {
                break;
            }

            array_unshift($starts, $start);
        }

        return $starts;
    }

    private function start(string $by, CarbonImmutable $day): CarbonImmutable
    {
        return $by === 'week' ? $this->calendar->weekStart($day) : $day->startOfMonth();
    }

    private function next(string $by, CarbonImmutable $start): CarbonImmutable
    {
        return $by === 'week' ? $start->addWeek() : $start->addMonthNoOverflow();
    }

    /**
     * The company's own day of a moment.
     */
    private function day(mixed $moment): string
    {
        return CarbonImmutable::parse($moment)->setTimezone($this->calendar->timezone())->toDateString();
    }

    /**
     * The moment a company's day begins.
     */
    private function since(CarbonImmutable $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day->toDateString(), $this->calendar->timezone())->utc();
    }

    /**
     * @return Collection<int, Task>
     */
    private function tasks(int $userId, CarbonImmutable $from): Collection
    {
        return Task::query()
            ->whereHas('assignees', fn ($q) => $q->where('users.id', $userId))
            ->where('completed_at', '>=', $this->since($from))
            ->with('project')
            ->get()->toBase();
    }

    /**
     * Everyone's finished time on each task, which is what its estimate
     * was for.
     *
     * @param  Collection<int, Task>  $tasks
     * @return array<int, int>
     */
    private function logged(Collection $tasks): array
    {
        $seconds = [];

        foreach ($tasks->pluck('id')->chunk(500) as $ids) {
            $rows = TimeEntry::query()->finished()->whereIn('task_id', $ids)
                ->selectRaw('task_id, SUM(duration_seconds) as seconds')->groupBy('task_id')->toBase()->pluck('seconds', 'task_id');

            foreach ($rows as $id => $sum) {
                $seconds[(int) $id] = (int) $sum;
            }
        }

        return $seconds;
    }

    /**
     * The days their tasks were opened again after being done. The log
     * says so since this page was made; for older changes it's read from
     * the names of the statuses.
     *
     * @return Collection<int, string>
     */
    private function reopened(int $userId, CarbonImmutable $from): Collection
    {
        $changes = Activity::query()
            ->where('event', ActivityLog::TASK_STATUS)
            ->where('created_at', '>=', $this->since($from))
            ->whereHas('task.assignees', fn ($q) => $q->where('users.id', $userId))
            ->get(['id', 'company_id', 'project_id', 'properties', 'created_at']);
        $done = TaskStatus::query()->whereIn('project_id', $changes->pluck('project_id')->unique())
            ->where('category', StatusCategory::Done->value)->get(['project_id', 'name'])
            ->groupBy('project_id')->map(fn ($statuses) => $statuses->pluck('name')->all());

        return $changes->filter(function (Activity $change) use ($done) {
            $names = $done[$change->project_id] ?? [];
            $was = $change->properties ?? [];

            return $was['reopened'] ?? (in_array($was['from'] ?? null, $names, true) && ! in_array($was['to'] ?? null, $names, true));
        })->map(fn (Activity $change) => $this->day($change->created_at))->values()->toBase();
    }

    /**
     * @return Collection<int, LeaveDay>
     */
    private function leave(int $userId, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return LeaveDay::query()
            ->where('user_id', $userId)
            ->whereDate('day', '>=', $from->toDateString())->whereDate('day', '<=', $to->toDateString())
            ->whereIn('request_id', LeaveRequest::query()->where('user_id', $userId)->where('status', LeaveStatus::Approved)->select('id'))
            ->get()->toBase();
    }
}
