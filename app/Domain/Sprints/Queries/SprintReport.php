<?php

namespace App\Domain\Sprints\Queries;

use App\Domain\Projects\Models\Project;
use App\Domain\Sprints\Actions\SprintSnapshots;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\Sprints\Models\SprintSnapshot;
use App\Domain\TimeTracking\Support\CompanyCalendar;

/**
 * Velocity and burndown (T-502). The burndown is drawn from the daily
 * snapshots; only today, while the sprint runs, is read live.
 */
class SprintReport
{
    /** Longest sprint the burndown draws day by day. */
    private const MAX_DAYS = 90;

    public function __construct(private CompanyCalendar $calendar, private SprintSnapshots $snapshots) {}

    /**
     * The running sprint's burndown, or the last completed one's, and the
     * project's velocity.
     *
     * @return array{burndown: array<string, mixed>|null, velocity: array<string, mixed>}
     */
    public function for(Project $project): array
    {
        $sprint = $project->sprints()->where('status', SprintStatus::Active->value)->first()
            ?? $project->sprints()->where('status', SprintStatus::Completed->value)->reorder('completed_at', 'desc')->first();

        return [
            'burndown' => $sprint ? $this->burndown($sprint) : null,
            'velocity' => $this->velocity($project),
        ];
    }

    /**
     * Work left at the end of each day, against a straight line from what
     * the sprint started with down to nothing on its last day. In story
     * points, or in tasks when the sprint's tasks have no points.
     *
     * @return array<string, mixed>
     */
    public function burndown(Sprint $sprint): array
    {
        $snapshots = $sprint->snapshots()->get()->keyBy(fn (SprintSnapshot $s) => $s->day->toDateString());
        $today = $this->calendar->today()->toDateString();
        $first = $snapshots->first();
        $points = ($sprint->committed_points ?? $first?->total_points ?? 0) > 0
            || (int) $snapshots->max('total_points') > 0;
        $unit = $points ? 'points' : 'tasks';
        $start = $points
            ? ($sprint->committed_points ?? $first?->total_points ?? 0)
            : ($sprint->committed_tasks ?? $first?->total_tasks ?? 0);

        $days = [];
        $day = $sprint->starts_on;
        $last = $sprint->ends_on->greaterThan($sprint->starts_on->addDays(self::MAX_DAYS - 1))
            ? $sprint->starts_on->addDays(self::MAX_DAYS - 1)
            : $sprint->ends_on;
        $span = max(1, (int) $sprint->starts_on->diffInDays($last));
        $carry = null;

        for ($i = 0; $day->lessThanOrEqualTo($last); $i++, $day = $day->addDay()) {
            $key = $day->toDateString();
            $remaining = null;

            if ($sprint->isActive() && $key === $today) {
                $live = $this->snapshots->measure($sprint);
                $remaining = $points ? $live['remaining_points'] : $live['remaining_tasks'];
            } elseif ($snapshots->has($key)) {
                $snapshot = $snapshots[$key];
                $remaining = $points ? $snapshot->remaining_points : $snapshot->remaining_tasks;
            } elseif ($key < $today && $carry !== null && (! $sprint->completed_at || $key <= $sprint->completed_at->toDateString())) {
                // A day the reading was missed keeps the day before's.
                $remaining = $carry;
            }

            $carry = $remaining ?? $carry;
            $days[] = [
                'day' => $key,
                'remaining' => $remaining,
                'ideal' => round($start * (1 - $i / $span), 1),
            ];
        }

        $latest = $snapshots->last();

        return [
            'sprint' => ['id' => $sprint->id, 'name' => $sprint->name, 'status' => $sprint->status->value],
            'unit' => $unit,
            'start' => $start,
            // Work added after the start (or taken out).
            'scope_change' => $latest ? ($points ? $latest->total_points : $latest->total_tasks) - $start : 0,
            'days' => $days,
        ];
    }

    /**
     * What the last completed sprints committed to and finished.
     *
     * @return array{sprints: list<array<string, mixed>>, average: float|null, unit: string}
     */
    public function velocity(Project $project, int $limit = 6): array
    {
        $sprints = $project->sprints()
            ->where('status', SprintStatus::Completed->value)
            ->reorder('completed_at', 'desc')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        $points = $sprints->sum('committed_points') > 0 || $sprints->sum('completed_points') > 0;

        return [
            'unit' => $points ? 'points' : 'tasks',
            'sprints' => array_values($sprints->map(fn (Sprint $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'ends_on' => $s->ends_on->toDateString(),
                'committed' => (int) ($points ? $s->committed_points : $s->committed_tasks),
                'completed' => (int) ($points ? $s->completed_points : $s->completed_tasks),
            ])->all()),
            'average' => $sprints->isEmpty()
                ? null
                : round((float) $sprints->avg(fn (Sprint $s) => (int) ($points ? $s->completed_points : $s->completed_tasks)), 1),
        ];
    }
}
