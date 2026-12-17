<?php

namespace App\Domain\TimeTracking\Queries;

use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Enums\TimesheetStatus;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Domain\TimeTracking\Models\Timesheet;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * One person's week as a grid: a row per task, a column per day, in
 * minutes, with totals per day and for the week. A running timer counts
 * up to now. Tasks the person is assigned to but hasn't logged time on
 * this week can be added as empty rows (pinned).
 */
class WeeklyTimesheet
{
    public function __construct(private CompanyCalendar $calendar) {}

    /**
     * @param  list<int>  $pinnedTaskIds
     * @return array<string, mixed>
     */
    public function for(User $user, ?string $day = null, array $pinnedTaskIds = []): array
    {
        $start = $this->calendar->weekStart($day ?? $this->calendar->today());
        $days = $this->calendar->weekDays($start);
        $end = $start->addDays(7)->toDateString();

        $entries = TimeEntry::query()
            ->where('user_id', $user->id)
            ->where('spent_on', '>=', $start->toDateString())
            ->where('spent_on', '<', $end)
            ->get(['id', 'task_id', 'spent_on', 'started_at', 'ended_at', 'duration_seconds', 'running_user_id']);

        $taskIds = $entries->pluck('task_id')->merge($pinnedTaskIds)->unique()->values();
        $tasks = Task::query()->with('project:id,key,name,color')->whereIn('id', $taskIds)->get()->keyBy('id');

        $seconds = [];

        foreach ($entries as $entry) {
            $date = $entry->spent_on->toDateString();
            $seconds[$entry->task_id][$date] = ($seconds[$entry->task_id][$date] ?? 0) + $entry->elapsedSeconds();
        }

        $rows = [];
        $dayTotals = array_fill(0, 7, 0);

        foreach ($taskIds as $taskId) {
            $task = $tasks->get($taskId);

            if (! $task) {
                continue;
            }

            $minutes = [];

            foreach ($days as $i => $date) {
                $value = intdiv($seconds[$taskId][$date] ?? 0, 60);
                $minutes[] = $value;
                $dayTotals[$i] += $value;
            }

            $rows[] = [
                'task' => [
                    'id' => $task->id,
                    'ref' => $task->ref,
                    'title' => $task->title,
                    'project' => $task->project->only(['id', 'key', 'name', 'color']),
                ],
                'minutes' => $minutes,
                'total' => array_sum($minutes),
            ];
        }

        usort($rows, fn ($a, $b) => [$a['task']['project']['key'], $a['task']['ref']] <=> [$b['task']['project']['key'], $b['task']['ref']]);

        $timesheet = Timesheet::query()
            ->with('reviewer:id,name')
            ->where('user_id', $user->id)
            ->whereDate('week_start', $start->toDateString())
            ->first();

        $status = $timesheet->status ?? TimesheetStatus::Draft;

        return [
            'week_start' => $start->toDateString(),
            'previous_week' => $start->subDays(7)->toDateString(),
            'next_week' => $start->addDays(7)->toDateString(),
            'days' => $days,
            'today' => $this->calendar->today()->toDateString(),
            'rows' => $rows,
            'day_totals' => $dayTotals,
            'total' => array_sum($dayTotals),
            'status' => $status->value,
            'locked' => $status->isLocked(),
            'submitted_at' => $timesheet?->submitted_at?->toIso8601String(),
            'reviewed_at' => $timesheet?->reviewed_at?->toIso8601String(),
            'reviewer' => $timesheet?->reviewer?->only(['id', 'name']),
            'review_note' => $timesheet?->review_note,
        ];
    }

    /**
     * The days of a week, for callers that only need the range.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(?string $day = null): array
    {
        $start = $this->calendar->weekStart($day ?? $this->calendar->today());

        return [$start, $start->addDays(7)];
    }
}
