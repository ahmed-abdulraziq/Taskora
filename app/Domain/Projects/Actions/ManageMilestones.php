<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Collaboration\Support\ActivityLog;
use App\Domain\Collaboration\Support\LiveUpdates;
use App\Domain\Projects\Models\Milestone;
use App\Domain\Projects\Models\Project;
use App\Models\User;

/**
 * Adds, changes and removes a project's milestones (T-304). Removing one
 * keeps its tasks; they just no longer belong to a milestone.
 */
class ManageMilestones
{
    public function __construct(private ActivityLog $log, private LiveUpdates $live) {}

    /**
     * @param  array{name: string, description?: string|null, due_on: string}  $data
     */
    public function create(Project $project, User $by, array $data): Milestone
    {
        $milestone = Milestone::query()->create([
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'due_on' => $data['due_on'],
            'created_by' => $by->id,
        ]);

        $this->log->project($project, ActivityLog::MILESTONE, [
            'action' => 'created',
            'name' => $milestone->name,
            'due_on' => $milestone->due_on->toDateString(),
        ]);
        $this->live->project($project->company_id, $project->id, 'milestone');

        return $milestone;
    }

    /**
     * @param  array{name?: string, description?: string|null, due_on?: string}  $data
     */
    public function update(Milestone $milestone, array $data): Milestone
    {
        $milestone->fill(array_intersect_key($data, array_flip(['name', 'description', 'due_on'])));

        if (! $milestone->isDirty()) {
            return $milestone;
        }

        $moved = $milestone->isDirty('due_on');
        $from = $milestone->getOriginal('due_on');
        $milestone->save();

        $this->log->project($milestone->project, ActivityLog::MILESTONE, [
            'action' => $moved ? 'moved' : 'updated',
            'name' => $milestone->name,
            'from' => $moved && $from ? substr((string) $from, 0, 10) : null,
            'due_on' => $milestone->due_on->toDateString(),
        ]);
        $this->live->project($milestone->company_id, $milestone->project_id, 'milestone');

        return $milestone;
    }

    public function delete(Milestone $milestone): void
    {
        $project = $milestone->project;
        $name = $milestone->name;
        $milestone->delete();

        $this->log->project($project, ActivityLog::MILESTONE, ['action' => 'deleted', 'name' => $name]);
        $this->live->project($project->company_id, $project->id, 'milestone');
    }
}
