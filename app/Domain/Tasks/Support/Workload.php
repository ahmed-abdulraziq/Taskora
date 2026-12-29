<?php

namespace App\Domain\Tasks\Support;

use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Open and overdue tasks per person, across the company's active projects.
 * "Overdue" is judged by the company's own calendar day.
 */
class Workload
{
    private ?string $todayString = null;

    public function __construct(private CurrentCompany $current) {}

    /**
     * @param  array<int|string>  $userIds
     * @return array<int, array{open: int, overdue: int}>
     */
    public function forUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $today = $this->today()->toDateString();

        $rows = DB::table('task_user')
            ->join('tasks', 'tasks.id', '=', 'task_user.task_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->where('tasks.company_id', $this->current->id())
            ->whereNull('projects.archived_at')
            ->whereNull('tasks.completed_at')
            ->whereIn('task_user.user_id', $userIds)
            ->groupBy('task_user.user_id')
            ->select('task_user.user_id')
            ->selectRaw('COUNT(*) as open')
            ->selectRaw('SUM(CASE WHEN tasks.due_on < ? THEN 1 ELSE 0 END) as overdue', [$today])
            ->get();

        $out = [];

        foreach ($userIds as $id) {
            $out[(int) $id] = ['open' => 0, 'overdue' => 0];
        }

        foreach ($rows as $row) {
            $out[(int) $row->user_id] = ['open' => (int) $row->open, 'overdue' => (int) $row->overdue];
        }

        return $out;
    }

    /**
     * Today in the company's time zone.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->current->get()->timezone ?? config('app.timezone'))->startOfDay();
    }

    /**
     * Whether a task is late on the company's calendar.
     */
    public function isOverdue(Task $task): bool
    {
        // Worked out once: a long list asks for every task.
        $this->todayString ??= $this->today()->toDateString();

        return $task->completed_at === null
            && $task->due_on !== null
            && $task->due_on->toDateString() < $this->todayString;
    }
}
