<?php

namespace App\Domain\Sprints\Queries;

use App\Domain\Projects\Models\Project;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Http\Resources\V1\TaskResource;
use Illuminate\Support\Collection;

/**
 * The Backlog tab (T-501): the running sprint, the planned ones and the
 * backlog, each with its top-level tasks in the project's order.
 */
class SprintPlan
{
    public function __construct(private CompanyCalendar $calendar) {}

    /**
     * @return array{sprints: list<array<string, mixed>>, backlog: list<array<string, mixed>>, completed_count: int, today: string}
     */
    public function for(Project $project): array
    {
        $sprints = $project->sprints()
            ->where('status', '!=', SprintStatus::Completed->value)
            ->get()
            // The running sprint first, then the planned ones by date.
            ->sortBy(fn (Sprint $s) => [$s->isActive() ? 0 : 1, $s->starts_on->toDateString(), $s->id])
            ->values();

        $tasks = Task::query()
            ->where('project_id', $project->id)
            ->topLevel()
            ->where(fn ($q) => $q
                ->whereIn('sprint_id', $sprints->modelKeys())
                ->orWhere(fn ($q) => $q->whereNull('sprint_id')->whereNull('completed_at')))
            ->withListData()
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Task $t) => (int) $t->sprint_id);

        return [
            'sprints' => array_values($sprints->map(fn (Sprint $s) => [
                ...$this->present($s),
                'tasks' => $this->rows($tasks->get($s->id, collect())),
            ])->all()),
            'backlog' => $this->rows($tasks->get(0, collect())),
            'completed_count' => $project->sprints()->where('status', SprintStatus::Completed->value)->count(),
            'today' => $this->calendar->today()->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Sprint $sprint): array
    {
        $today = $this->calendar->today()->toDateString();

        return [
            'id' => $sprint->id,
            'name' => $sprint->name,
            'goal' => $sprint->goal,
            'status' => $sprint->status->value,
            'starts_on' => $sprint->starts_on->toDateString(),
            'ends_on' => $sprint->ends_on->toDateString(),
            // Days left counting today; negative once it has run over.
            'days_left' => $sprint->isActive()
                ? (int) $this->calendar->today()->diffInDays($sprint->ends_on->startOfDay(), false) + 1
                : null,
            'is_overdue' => $sprint->isActive() && $sprint->ends_on->toDateString() < $today,
        ];
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $tasks): array
    {
        return array_values(TaskResource::collection($tasks)->resolve());
    }
}
