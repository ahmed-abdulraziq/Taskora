<?php

namespace Database\Factories;

use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Models\Project;
use App\Domain\Projects\Models\TaskStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->words(2, true),
            'key' => strtoupper(fake()->unique()->lexify('???')),
            'color' => 'blue',
            'icon' => 'folder',
            'status' => 'active',
        ];
    }

    /**
     * Every project starts with the four default statuses.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Project $project) {
            foreach (TaskStatus::DEFAULTS as $i => $status) {
                TaskStatus::withoutGlobalScopes()->create([
                    'company_id' => $project->company_id,
                    'project_id' => $project->id,
                    'name' => ucfirst(str_replace('_', ' ', $status['key'])),
                    'color' => $status['color'],
                    'category' => $status['category'],
                    'position' => $i + 1,
                ]);
            }
        });
    }
}
