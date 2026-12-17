<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| New tests are written with Pest. Feature tests run on the Laravel test
| case with a fresh database. The older class-based tests from the starter
| kit keep working side by side.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature/Api', 'Feature/Localization', 'Feature/Domain', 'Feature/Companies', 'Feature/Identity');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * A user who belongs to a (new) company with the given role.
 *
 * @return array{0: User, 1: Company}
 */
function memberOf(?Company $company = null, CompanyRole $role = CompanyRole::Owner): array
{
    $user = User::factory()->create();
    $company ??= Company::factory()->create();

    $company->memberships()->create([
        'user_id' => $user->id,
        'role' => $role,
        'status' => 'active',
        'joined_at' => now(),
    ]);

    return [$user, $company];
}
