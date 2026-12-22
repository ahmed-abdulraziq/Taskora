<?php

namespace App\Domain\Sprints\Actions;

use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Collaboration\Support\LiveUpdates;
use App\Domain\Projects\Models\Project;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Domain\Sprints\Models\Sprint;
use App\Domain\Tasks\Models\Task;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A project's sprints (T-501): plan them, start one at a time, and
 * complete it, moving what wasn't finished to the next sprint or back to
 * the backlog. Also moves tasks between the backlog and sprints.
 */
class ManageSprints
{
    public function __construct(
        private ActivityLog $log,
        private LiveUpdates $live,
        private SprintSnapshots $snapshots,
        private CompanyCalendar $calendar,
    ) {}

    /**
     * @param  array{name: string, goal?: string|null, starts_on: string, ends_on: string}  $data
     */
    public function create(Project $project, User $by, array $data): Sprint
    {
        $sprint = Sprint::query()->create([
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'name' => $data['name'],
            'goal' => $data['goal'] ?? null,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'status' => SprintStatus::Planned,
            'created_by' => $by->id,
        ]);

        $this->changed($sprint, 'created');

        return $sprint;
    }

    /**
     * Name, goal and dates. A completed sprint is history and stays as it
     * was; a running one keeps the day it started.
     *
     * @param  array{name?: string, goal?: string|null, starts_on?: string, ends_on?: string}  $data
     */
    public function update(Sprint $sprint, array $data): Sprint
    {
        if ($sprint->isCompleted()) {
            throw ValidationException::withMessages(['name' => __('sprints.errors.completed')]);
        }

        $fields = $sprint->isActive() ? ['name', 'goal', 'ends_on'] : ['name', 'goal', 'starts_on', 'ends_on'];
        $sprint->fill(array_intersect_key($data, array_flip($fields)));

        if ($sprint->ends_on->lessThan($sprint->starts_on)) {
            throw ValidationException::withMessages(['ends_on' => __('sprints.errors.ends_before_start')]);
        }

        if ($sprint->isDirty()) {
            $sprint->save();
            $this->changed($sprint, 'updated');
        }

        return $sprint;
    }

    /**
     * Only a planned sprint can go; its tasks return to the backlog.
     */
    public function delete(Sprint $sprint): void
    {
        if (! $sprint->isPlanned()) {
            throw ValidationException::withMessages(['sprint' => __('sprints.errors.delete_started')]);
        }

        $project = $sprint->project;
        $name = $sprint->name;

        DB::transaction(function () use ($sprint) {
            Task::query()->where('sprint_id', $sprint->id)->update(['sprint_id' => null]);
            $sprint->delete();
        });

        $this->log->project($project, ActivityLog::SPRINT, ['action' => 'deleted', 'name' => $name]);
        $this->live->project($project->company_id, $project->id, 'sprint');
    }

    /**
     * Starts a planned sprint today, if no other sprint of the project is
     * running, optionally with a new end date. What it holds now is what
     * it committed to.
     */
    public function start(Sprint $sprint, ?string $endsOn = null): Sprint
    {
        if (! $sprint->isPlanned()) {
            throw ValidationException::withMessages(['sprint' => __('sprints.errors.not_planned')]);
        }

        $today = $this->calendar->today();

        if ($endsOn !== null) {
            $sprint->ends_on = CarbonImmutable::parse($endsOn);
        }

        if ($sprint->ends_on->toDateString() < $today->toDateString()) {
            throw ValidationException::withMessages(['ends_on' => __('sprints.errors.ends_in_past')]);
        }

        DB::transaction(function () use ($sprint, $today) {
            // One at a time: lock the project so two starts can't both win.
            $sprint->project->newQuery()->withoutGlobalScopes()->lockForUpdate()->findOrFail($sprint->project_id);

            $running = Sprint::query()
                ->where('project_id', $sprint->project_id)
                ->where('status', SprintStatus::Active->value)
                ->exists();

            if ($running) {
                throw ValidationException::withMessages(['sprint' => __('sprints.errors.one_active')]);
            }

            $measure = $this->snapshots->measure($sprint);

            $sprint->forceFill([
                'status' => SprintStatus::Active,
                'starts_on' => $today->toDateString(),
                'ends_on' => $sprint->ends_on->toDateString(),
                'started_at' => now(),
                'committed_points' => $measure['total_points'],
                'committed_tasks' => $measure['total_tasks'],
            ])->save();
        });

        $this->snapshots->take($sprint);
        $this->changed($sprint, 'started');

        return $sprint;
    }

    /**
     * Completes the running sprint. Its unfinished tasks go to $next (a
     * planned sprint of the same project) or, without one, to the backlog.
     *
     * @return int tasks moved on
     */
    public function complete(Sprint $sprint, ?Sprint $next = null): int
    {
        if (! $sprint->isActive()) {
            throw ValidationException::withMessages(['sprint' => __('sprints.errors.not_active')]);
        }

        if ($next && ($next->project_id !== $sprint->project_id || ! $next->isPlanned())) {
            throw ValidationException::withMessages(['move_to' => __('sprints.errors.move_to')]);
        }

        // The day it ends is on the burndown.
        $this->snapshots->take($sprint);

        $moved = DB::transaction(function () use ($sprint, $next) {
            $measure = $this->snapshots->measure($sprint);
            $open = Task::query()
                ->where('sprint_id', $sprint->id)
                ->whereNull('parent_id')
                ->whereNull('completed_at')
                ->pluck('id')
                ->all();

            // Unfinished tasks move on with their subtasks.
            Task::query()
                ->where(fn ($q) => $q->whereIn('id', $open)->orWhereIn('parent_id', $open))
                ->update(['sprint_id' => $next?->id]);

            $sprint->forceFill([
                'status' => SprintStatus::Completed,
                'completed_at' => now(),
                'completed_points' => $measure['total_points'] - $measure['remaining_points'],
                'completed_tasks' => $measure['total_tasks'] - $measure['remaining_tasks'],
            ])->save();

            return count($open);
        });

        $this->changed($sprint, 'completed', ['moved' => $moved, 'to' => $next?->name]);

        return $moved;
    }

    /**
     * Puts top-level tasks of the project, with their subtasks, in a
     * sprint, or back in the backlog with none. Done tasks stay put.
     *
     * @param  list<int>  $taskIds
     * @return int tasks moved
     */
    public function moveTasks(Project $project, array $taskIds, ?Sprint $sprint): int
    {
        if ($sprint && ($sprint->project_id !== $project->id || $sprint->isCompleted())) {
            throw ValidationException::withMessages(['sprint_id' => __('tasks.errors.unknown_sprint')]);
        }

        $ids = Task::query()
            ->where('project_id', $project->id)
            ->whereNull('parent_id')
            ->whereNull('completed_at')
            ->whereIn('id', $taskIds)
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return 0;
        }

        $tasks = Task::query()->whereIn('id', $ids)->get();

        DB::transaction(function () use ($tasks, $sprint) {
            foreach ($tasks as $task) {
                // One by one, so each move is in the task's activity.
                $task->sprint_id = $sprint?->id;
                $task->save();
            }

            Task::query()->whereIn('parent_id', $tasks->modelKeys())->update(['sprint_id' => $sprint?->id]);
        });

        return count($ids);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function changed(Sprint $sprint, string $action, array $extra = []): void
    {
        $this->log->project($sprint->project, ActivityLog::SPRINT, [
            'action' => $action,
            'name' => $sprint->name,
            ...$extra,
        ]);
        $this->live->project($sprint->company_id, $sprint->project_id, 'sprint');
    }
}
