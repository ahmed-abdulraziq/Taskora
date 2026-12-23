<?php

namespace App\Domain\Collaboration\Support;

use App\Domain\Collaboration\Models\Activity;
use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the activity log (T-402): one row per change, with the values as
 * they were, so the sentences read the same after renames and deletes.
 * The interface builds the sentence in the reader's language.
 */
class ActivityLog
{
    public const TASK_CREATED = 'task.created';

    public const TASK_DELETED = 'task.deleted';

    public const TASK_STATUS = 'task.status';

    public const TASK_FIELD = 'task.field';

    public const TASK_ASSIGNED = 'task.assigned';

    public const TASK_UNASSIGNED = 'task.unassigned';

    public const TASK_LABELS = 'task.labels';

    public const TASK_BLOCKER = 'task.blocker';

    public const COMMENTED = 'comment.created';

    public const PROJECT_FIELD = 'project.field';

    public const MEMBER_ADDED = 'project.member_added';

    public const MEMBER_REMOVED = 'project.member_removed';

    public const MEMBER_ROLE = 'project.member_role';

    public const MILESTONE = 'project.milestone';

    public const SPRINT = 'project.sprint';

    public function __construct(private LiveUpdates $live) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function task(Task $task, string $event, array $properties = [], ?int $userId = null, bool $internal = false): Activity
    {
        $activity = Activity::query()->create([
            'company_id' => $task->company_id,
            'project_id' => $task->project_id,
            // A deleted task's row is gone; its number and title stay below.
            'task_id' => $event === self::TASK_DELETED ? null : $task->id,
            'user_id' => $userId ?? Auth::id(),
            'event' => $event,
            'properties' => ['number' => $task->number, 'title' => $task->title, ...$properties],
            'internal' => $internal,
        ]);

        $this->live->project($task->company_id, $task->project_id, 'activity', $event === self::TASK_DELETED ? null : $task->id);

        return $activity;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public function project(Project $project, string $event, array $properties = [], bool $internal = false): Activity
    {
        $activity = Activity::query()->create([
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'task_id' => null,
            'user_id' => Auth::id(),
            'event' => $event,
            'properties' => $properties,
            'internal' => $internal,
        ]);

        $this->live->project($project->company_id, $project->id, 'activity');

        return $activity;
    }
}
