<?php

namespace Database\Factories;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => trim(Str::limit(Str::slug($name), 30, ''), '-').'-'.Str::lower(Str::random(6)),
            'timezone' => 'Africa/Cairo',
            'locale' => 'en',
            'work_week' => [7, 1, 2, 3, 4],
        ];
    }

    /**
     * Adds a user to the company with a role.
     */
    public function withMember(User $user, CompanyRole $role = CompanyRole::Owner, MemberStatus $status = MemberStatus::Active): static
    {
        return $this->afterCreating(fn (Company $company) => $company->memberships()->create([
            'user_id' => $user->id,
            'role' => $role,
            'status' => $status,
            'joined_at' => now(),
        ]));
    }
}
