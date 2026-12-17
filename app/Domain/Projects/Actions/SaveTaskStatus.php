<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Enums\StatusCategory;
use Illuminate\Validation\ValidationException;

/**
 * Adds or edits a status. A project always keeps at least one status in
 * the "done" category, so tasks can be finished.
 */
class SaveTaskStatus
{
    /**
     * @param  array{name: string, color: string, category: string}  $data
     */
    public function handle(Project $project, array $data, ?TaskStatus $status = null): TaskStatus
    {
        $category = StatusCategory::from($data['category']);

        if ($status && $status->category === StatusCategory::Done && $category !== StatusCategory::Done
            && $project->statuses()->where('category', StatusCategory::Done)->count() <= 1) {
            throw ValidationException::withMessages(['category' => __('projects.errors.last_done_status')]);
        }

        $status ??= new TaskStatus([
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'position' => (int) $project->statuses()->max('position') + 1,
        ]);

        $status->fill([
            'name' => $data['name'],
            'color' => $data['color'],
            'category' => $category,
        ])->save();

        // Tasks in this status may have just become done or not done.
        if ($status->wasChanged('category')) {
            app(RefreshCompletion::class)->handle($status);
        }

        return $status;
    }

    /**
     * @param  array<int>  $ids  The project's status ids in their new order
     */
    public function reorder(Project $project, array $ids): void
    {
        $statuses = $project->statuses()->get()->keyBy('id');

        foreach (array_values($ids) as $i => $id) {
            $statuses->get($id)?->forceFill(['position' => $i + 1])->save();
        }
    }
}
