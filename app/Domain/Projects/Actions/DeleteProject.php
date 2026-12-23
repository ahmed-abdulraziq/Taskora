<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Companies\Models\AuditLog;
use App\Domain\Erp\Support\FinancialRecords;
use App\Domain\Files\Actions\FileLifecycle;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a project with its tasks, statuses and labels. Owners and Admins
 * only; everyone else archives. Its files go too.
 */
class DeleteProject
{
    public function __construct(private FileLifecycle $files, private FinancialRecords $records) {}

    public function handle(Project $project, ?User $actor = null): void
    {
        $this->records->assertProjectDeletable($project);
        $this->files->purgeRootOf($project);

        DB::transaction(function () use ($project) {
            // Subtasks first, so no foreign key points at a deleted parent.
            Task::withoutGlobalScopes()->where('project_id', $project->id)->whereNotNull('parent_id')->delete();
            Task::withoutGlobalScopes()->where('project_id', $project->id)->delete();
            $project->delete();
        });

        AuditLog::record($actor, 'project.deleted', $project, ['name' => $project->name, 'key' => $project->key]);
    }
}
