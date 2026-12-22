<?php

namespace App\Domain\Projects\Queries;

use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\Project;
use App\Domain\TimeTracking\Support\CompanyCalendar;

/**
 * A project's milestones with their progress (T-304), soonest first.
 */
class MilestoneList
{
    public function __construct(private CompanyCalendar $calendar) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function for(Project $project): array
    {
        return $project->milestones()->withProgress()->get()
            ->map(fn (Milestone $m) => $this->present($m))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Milestone $milestone): array
    {
        $total = (int) ($milestone->tasks_count ?? 0);
        $done = (int) ($milestone->tasks_done_count ?? 0);

        return [
            'id' => $milestone->id,
            'project_id' => $milestone->project_id,
            'name' => $milestone->name,
            'description' => $milestone->description,
            'due_on' => $milestone->due_on->toDateString(),
            'tasks_count' => $total,
            'tasks_done_count' => $done,
            'progress' => $milestone->progress(),
            'is_done' => $total > 0 && $done === $total,
            'is_overdue' => ($total === 0 || $done < $total)
                && $milestone->due_on->toDateString() < $this->calendar->today()->toDateString(),
        ];
    }
}
