<?php

namespace Database\Factories;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    protected $model = Team::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->unique()->randomElement(['Frontend', 'Backend', 'QA', 'Mobile', 'DevOps', 'Design']).' '.fake()->unique()->numberBetween(1, 9999),
            'color' => 'blue',
        ];
    }
}
