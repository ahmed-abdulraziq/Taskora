<?php

namespace Database\Factories;

use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use App\Domain\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    protected $model = Task::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => fake()->sentence(4),
            'type' => 'feature',
            'priority' => 'medium',
        ];
    }

    /**
     * Fills the company, the first status and the next number from the
     * project.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (Task $task) {
            $project = Project::withoutGlobalScopes()->findOrFail($task->project_id);
            $task->company_id ??= $project->company_id;
            $task->status_id ??= (int) TaskStatus::withoutGlobalScopes()->where('project_id', $project->id)->orderBy('position')->value('id');

            if (! $task->number) {
                $project->increment('task_counter');
                $task->number = $project->task_counter;
            }
        });
    }

    /**
     * In the project's status of this category.
     */
    public function inCategory(string $category): static
    {
        return $this->state(fn (array $attributes) => [])->afterMaking(function (Task $task) use ($category) {
            $task->status_id = (int) TaskStatus::withoutGlobalScopes()
                ->where('project_id', $task->project_id)
                ->where('category', $category)
                ->value('id');
        });
    }
}
