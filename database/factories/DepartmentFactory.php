<?php

namespace Database\Factories;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->unique()->randomElement(['Engineering', 'QA', 'Design', 'Product', 'Sales', 'Support', 'HR', 'Finance', 'Marketing', 'Operations']).' '.fake()->unique()->numberBetween(1, 9999),
        ];
    }
}
