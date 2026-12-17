<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a project with its tasks, statuses and labels. Owners and Admins
 * only; everyone else archives.
 */
class DeleteProject
{
    public function handle(Project $project): void
    {
        DB::transaction(function () use ($project) {
            // Subtasks first, so no foreign key points at a deleted parent.
            Task::withoutGlobalScopes()->where('project_id', $project->id)->whereNotNull('parent_id')->delete();
            Task::withoutGlobalScopes()->where('project_id', $project->id)->delete();
            $project->delete();
        });
    }
}
