<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Projects\Models\Project;
use App\Domain\Tasks\Models\Task;

/**
 * A project's progress, 0-100, from its top-level tasks (subtasks are part
 * of their parent):
 *
 * - with story points: points of done tasks / all points;
 * - without any points: done tasks / all tasks.
 */
class CalculateProjectProgress
{
    public function handle(int $projectId): int
    {
        $row = Task::withoutGlobalScopes()
            ->where('project_id', $projectId)
            ->whereNull('parent_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as done')
            ->selectRaw('COALESCE(SUM(story_points), 0) as points')
            ->selectRaw('COALESCE(SUM(CASE WHEN completed_at IS NOT NULL THEN story_points ELSE 0 END), 0) as done_points')
            ->toBase()
            ->first();

        $total = (int) ($row->total ?? 0);
        $points = (int) ($row->points ?? 0);

        $progress = match (true) {
            $points > 0 => (int) round(100 * (int) $row->done_points / $points),
            $total > 0 => (int) round(100 * (int) $row->done / $total),
            default => 0,
        };

        Project::withoutGlobalScopes()->whereKey($projectId)->update(['progress' => $progress]);

        return $progress;
    }
}
