<?php

namespace App\Domain\Tasks\Actions;

use App\Domain\Collaboration\Support\LiveUpdates;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Moves a task on the board: into a status, at a place in that column.
 * Positions of the column's other tasks shift to make room.
 */
class MoveTask
{
    public function __construct(private TaskRelations $relations, private LiveUpdates $live) {}

    public function handle(Task $task, int $statusId, ?int $index = null): Task
    {
        $statusId = $this->relations->statusId($task->project, $statusId);

        DB::transaction(function () use ($task, $statusId, $index) {
            /** @var list<int> $ids */
            $ids = Task::query()
                ->where('project_id', $task->project_id)
                ->where('status_id', $statusId)
                ->whereKeyNot($task->id)
                ->whereNull('parent_id')
                ->orderBy('position')
                ->orderBy('id')
                ->pluck('id')
                ->all();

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
