<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Collaboration\Support\LiveUpdates;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Moves a task on the board: into a status, at a place in that column.
 * Positions of the column's other tasks shift to make room. When the board
 * shows one sprint (T-501), the place counts only that sprint's tasks.
 */
class MoveTask
{
    public function __construct(private TaskRelations $relations, private LiveUpdates $live) {}

    public function handle(Task $task, int $statusId, ?int $index = null, ?int $sprintId = null): Task
    {
        $statusId = $this->relations->statusId($task->project, $statusId);

        DB::transaction(function () use ($task, $statusId, $index, $sprintId) {
            $column = Task::query()
                ->where('project_id', $task->project_id)
                ->where('status_id', $statusId)
                ->whereKeyNot($task->id)
                ->whereNull('parent_id')
                ->orderBy('position')
                ->orderBy('id')
                ->get(['id', 'sprint_id']);
            /** @var list<int> $ids */
            $ids = array_values($column->modelKeys());

            if ($sprintId !== null) {
                // The place among the sprint's tasks, as a place in the
                // whole column: just before the one it lands on, or just
                // after the sprint's last.
                $shown = array_values($column->where('sprint_id', $sprintId)->modelKeys());
                $index = match (true) {
                    $shown === [] => null,
                    $index !== null && $index < count($shown) => (int) array_search($shown[max(0, $index)], $ids, true),
                    default => (int) array_search($shown[count($shown) - 1], $ids, true) + 1,
                };
            }

            $index = $index === null ? count($ids) : max(0, min($index, count($ids)));
            array_splice($ids, $index, 0, [$task->id]);

            $task->status_id = $statusId;
            $task->save();

            foreach ($ids as $i => $id) {
                Task::query()->whereKey($id)->update(['position' => $i + 1]);
            }
        });

        // A move inside its column saves only positions: no task event.
        $this->live->project($task->company_id, $task->project_id, 'task', $task->id);

        return $task->refresh();
    }

    /**
     * Saves the order of a project's tasks in the list view.
     *
     * @param  array<int>  $ids
     */
    public function reorder(int $projectId, array $ids): void
    {
        DB::transaction(function () use ($projectId, $ids) {
            foreach (array_values($ids) as $i => $id) {
                Task::query()->where('project_id', $projectId)->whereKey($id)->update(['position' => $i + 1]);
            }
        });

        $companyId = app(CurrentCompany::class)->id();

        if ($companyId !== null) {
            $this->live->project($companyId, $projectId, 'task');
        }
    }
}
