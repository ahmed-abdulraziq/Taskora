<?php

namespace App\Domain\TimeTracking\Queries;

use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Support\Approvers;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Hours per project, per member and per task (estimate against actual)
 * for a period, plus the entries themselves. Admins see everyone,
 * managers the people they review, everyone else only themselves.
 */
class TimeReport
{
    public const ENTRY_LIMIT = 500;

    public function __construct(private Approvers $approvers, private CompanyCalendar $calendar) {}

    /**
     * @param  array{from?: string|null, to?: string|null, project_id?: int|string|null, user_id?: int|string|null}  $filters
     * @return array{from: string, to: string, project_id: int|null, user_id: int|null}
     */
    public function normalize(array $filters): array
    {
        $to = ! empty($filters['to']) ? $this->calendar->date((string) $filters['to']) : $this->calendar->today();
        $from = ! empty($filters['from']) ? $this->calendar->date((string) $filters['from']) : $to->subDays(29);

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
            'project_id' => ! empty($filters['project_id']) ? (int) $filters['project_id'] : null,
            'user_id' => ! empty($filters['user_id']) ? (int) $filters['user_id'] : null,
        ];
    }

    /**
     * @param  array{from: string, to: string, project_id: int|null, user_id: int|null}  $filters
     * @return Builder<TimeEntry>
     */
    public function query(User $viewer, array $filters): Builder
    {
        $visible = $this->approvers->visibleUserIds($viewer);
        $end = $this->calendar->date($filters['to'])->addDay()->toDateString();

        return TimeEntry::query()
            ->where('spent_on', '>=', $filters['from'])
            ->where('spent_on', '<', $end)
            ->when($visible !== null, fn ($q) => $q->whereIn('time_entries.user_id', $visible))
            ->when($filters['project_id'], fn ($q, $id) => $q->where('time_entries.project_id', $id))
            ->when($filters['user_id'], fn ($q, $id) => $q->where('time_entries.user_id', $id));
    }

    /**
     * @param  array{from?: string|null, to?: string|null, project_id?: int|string|null, user_id?: int|string|null}  $filters
     * @return array<string, mixed>
     */
    public function run(User $viewer, array $filters): array
    {
        $filters = $this->normalize($filters);
        $base = $this->query($viewer, $filters);
        $seconds = $this->secondsSql();
        $now = [now()->utc()->format('Y-m-d H:i:s')];

        $byProject = (clone $base)
            ->join('projects', 'projects.id', '=', 'time_entries.project_id')
            ->groupBy('projects.id', 'projects.key', 'projects.name', 'projects.color')
            ->select('projects.id', 'projects.key', 'projects.name', 'projects.color')
            ->selectRaw('SUM('.$seconds.') as seconds', $now)
            ->selectRaw('SUM(CASE WHEN time_entries.billable = 1 THEN '.$seconds.' ELSE 0 END) as billable_seconds', $now)
            ->orderByDesc('seconds')
            ->toBase()
            ->get()
            ->map(fn ($r) => [
                'project' => ['id' => (int) $r->id, 'key' => $r->key, 'name' => $r->name, 'color' => $r->color],
                'seconds' => (int) $r->seconds,
                'billable_seconds' => (int) $r->billable_seconds,
            ])->all();

        $byMember = (clone $base)
            ->join('users', 'users.id', '=', 'time_entries.user_id')
            ->groupBy('users.id', 'users.name', 'users.avatar_url')
            ->select('users.id', 'users.name', 'users.avatar_url')
            ->selectRaw('SUM('.$seconds.') as seconds', $now)
            ->selectRaw('SUM(CASE WHEN time_entries.billable = 1 THEN '.$seconds.' ELSE 0 END) as billable_seconds', $now)
            ->orderByDesc('seconds')
            ->toBase()
            ->get()
            ->map(fn ($r) => [
                'user' => ['id' => (int) $r->id, 'name' => $r->name, 'avatar_url' => $r->avatar_url],
                'seconds' => (int) $r->seconds,
                'billable_seconds' => (int) $r->billable_seconds,
            ])->all();

        $taskTotals = (clone $base)
            ->groupBy('time_entries.task_id')
            ->select('time_entries.task_id')
            ->selectRaw('SUM('.$seconds.') as seconds', $now)
            ->orderByDesc('seconds')
            ->limit(50)
            ->toBase()
            ->pluck('seconds', 'task_id');

        $tasks = Task::query()->with('project:id,key')->whereIn('id', $taskTotals->keys())->get()->keyBy('id');

        $byTask = $taskTotals->map(function ($secs, $taskId) use ($tasks) {
            $task = $tasks->get($taskId);

            return $task ? [
                'task' => ['id' => $task->id, 'ref' => $task->ref, 'title' => $task->title],
                'estimate_minutes' => $task->estimate_minutes,
                'seconds' => (int) $secs,
            ] : null;
        })->filter()->values()->all();

        $entries = (clone $base)
            ->with(['user:id,name,avatar_url', 'task:id,project_id,number,title', 'task.project:id,key'])
            ->orderByDesc('spent_on')
            ->orderByDesc('id')
            ->limit(self::ENTRY_LIMIT)
            ->get();

        return [
            'filters' => $filters,
            'total_seconds' => array_sum(array_column($byProject, 'seconds')),
            'billable_seconds' => array_sum(array_column($byProject, 'billable_seconds')),
            'by_project' => $byProject,
            'by_member' => $byMember,
            'by_task' => $byTask,
            'entries' => $entries,
        ];
    }

    /**
     * The CSV export: one line per entry.
     *
     * @param  array{from?: string|null, to?: string|null, project_id?: int|string|null, user_id?: int|string|null}  $filters
     * @return \Generator<int, list<string|int|float>>
     */
    public function csvRows(User $viewer, array $filters): \Generator
    {
        $filters = $this->normalize($filters);

        yield [
            __('time.csv.date'), __('time.csv.member'), __('time.csv.project'), __('time.csv.task'),
            __('time.csv.title'), __('time.csv.hours'), __('time.csv.billable'), __('time.csv.note'),
        ];

        $query = $this->query($viewer, $filters)
            ->with(['user:id,name', 'task:id,project_id,number,title', 'task.project:id,key,name'])
            ->orderBy('spent_on')
            ->orderBy('id');

        foreach ($query->lazyById(500) as $entry) {
            yield [
                $entry->spent_on->toDateString(),
                $entry->user->name,
                $entry->task->project->name,
                $entry->task->ref,
                $entry->task->title,
                round($entry->elapsedSeconds() / 3600, 2),
                $entry->billable ? __('time.csv.yes') : __('time.csv.no'),
                (string) $entry->note,
            ];
        }
    }

    /**
     * Seconds of an entry, counting a running timer up to now. Takes one
     * binding: the current UTC time.
     *
     * @return literal-string
     */
    private function secondsSql(): string
    {
        $running = match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(strftime('%s', ?) AS INTEGER) - CAST(strftime('%s', time_entries.started_at) AS INTEGER)",
            'pgsql' => 'CAST(EXTRACT(EPOCH FROM (CAST(? AS timestamp) - time_entries.started_at)) AS INTEGER)',
            default => 'TIMESTAMPDIFF(SECOND, time_entries.started_at, ?)',
        };

        return '(CASE WHEN time_entries.running_user_id IS NOT NULL THEN '.$running.' ELSE time_entries.duration_seconds END)';
    }
}
