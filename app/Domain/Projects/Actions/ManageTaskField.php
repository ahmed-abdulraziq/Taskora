<?php

namespace App\Domain\Projects\Actions;

use App\Domain\Projects\Enums\TaskFieldKind;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskField;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes, sorts and removes a project's own task fields.
 */
class ManageTaskField
{
    /**
     * @param  array<string, mixed>  $data  validated by ProjectRules::taskField()
     */
    public function create(Project $project, array $data): TaskField
    {
        if ($project->taskFields()->count() >= TaskField::MAX) {
            throw ValidationException::withMessages(['name' => __('projects.fields.errors.too_many', ['max' => TaskField::MAX])]);
        }

        $kind = TaskFieldKind::from((string) $data['kind']);

        return $project->taskFields()->create([
            'company_id' => $project->company_id,
            'name' => $data['name'],
            'kind' => $kind,
            'options' => $this->options($kind, $data['options'] ?? []),
            'on_list' => (bool) ($data['on_list'] ?? false),
            'position' => (int) $project->taskFields()->max('position') + 1,
        ]);
    }

    /**
     * The kind stays as it was made. A choice that's taken away stays on
     * the tasks that have it until they're changed.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(TaskField $field, array $data): TaskField
    {
        $field->fill([
            'name' => $data['name'],
            'options' => $this->options($field->kind, $data['options'] ?? []),
            'on_list' => (bool) ($data['on_list'] ?? false),
        ])->save();

        return $field;
    }

    /**
     * @param  list<int>  $ids
     */
    public function reorder(Project $project, array $ids): void
    {
        DB::transaction(function () use ($project, $ids) {
            foreach ($ids as $position => $id) {
                $project->taskFields()->whereKey($id)->update(['position' => $position + 1]);
            }
        });
    }

    /**
     * What tasks had in it goes too.
     */
    public function delete(TaskField $field): void
    {
        DB::transaction(function () use ($field) {
            Task::query()->where('project_id', $field->project_id)->whereNotNull('field_values')
                ->select(['id', 'field_values'])->chunkById(200, function ($tasks) use ($field) {
                    foreach ($tasks as $task) {
                        $values = $task->field_values ?? [];

                        if (array_key_exists($field->id, $values)) {
                            unset($values[$field->id]);
                            // Not a change to the task itself: no log, no alerts.
                            Task::withoutTimestamps(fn () => $task->forceFill(['field_values' => $values === [] ? null : $values])->saveQuietly());
                        }
                    }
                });
            $field->delete();
        });
    }

    /**
     * @param  array<int, mixed>  $options
     * @return list<string>
     */
    private function options(TaskFieldKind $kind, array $options): array
    {
        if ($kind !== TaskFieldKind::Choice) {
            return [];
        }

        $clean = array_values(array_unique(array_filter(array_map(fn ($option) => trim((string) $option), $options), fn (string $option) => $option !== '')));

        if (count($clean) < 2) {
            throw ValidationException::withMessages(['options' => __('projects.fields.errors.options')]);
        }

        return $clean;
    }
}
