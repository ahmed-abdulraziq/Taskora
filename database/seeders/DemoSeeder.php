<?php

namespace Database\Seeders;

use App\Domain\Companies\Enums\CompanyRole;
use App\Models\User;
use Database\Seeders\Demo\DemoCompany;
use Database\Seeders\Demo\Passwords;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Two companies full of data to click around in (T-415), the same people
 * in both: "شركة النيل الرقمية" in Arabic (large) and "Delta Labs" in
 * English (medium).
 *
 * - owner@taskora.test owns both, and is a platform admin (/admin, once
 *   two-factor sign-in is on).
 * - admin@, manager@, member@ and guest@taskora.test have that role in
 *   both, with work, time and messages of their own.
 *
 * Everyone's password is "password", or SEED_PASSWORD when it is set. A
 * production server (an online demo) needs SEED_PASSWORD. SEED_COMPANIES
 * adds more companies of random sizes, each with its own people
 * (user1@company3.test...).
 */
class DemoSeeder extends Seeder
{
    /** The sign-in accounts below the Owner, by role. */
    public const ACCOUNTS = [
        'admin' => ['admin@taskora.test', 'Amr Admin'],
        'manager' => ['manager@taskora.test', 'Mariam Manager'],
        'member' => ['member@taskora.test', 'Mona Member'],
        'guest' => ['guest@taskora.test', 'Gamal Guest'],
    ];

    public function run(DemoCompany $builder): void
    {
        if (app()->isProduction() && ! Passwords::isPrivate()) {
            $this->command->error('The demo data signs everyone in with "password": in production, set SEED_PASSWORD first.');

            return;
        }

        if (User::query()->where('email', 'owner@taskora.test')->exists()) {
            $this->command->info('The demo data is already there.');

            return;
        }

        // All or nothing, so a seeding that was cut short can run again.
        DB::transaction(fn () => $this->build($builder));

        $this->command->info('Demo ready. Sign in as owner@, admin@, manager@, member@ or guest@taskora.test with '.(Passwords::isPrivate() ? 'SEED_PASSWORD.' : '"password".'));
    }

    private function build(DemoCompany $builder): void
    {
        $owner = $this->user('owner@taskora.test', 'Ahmed Owner', 'ar');
        $people = [];

        foreach (self::ACCOUNTS as $role => [$email, $name]) {
            $people[CompanyRole::from($role)->value] = $this->user($email, $name, $role === 'guest' ? 'en' : 'ar');
        }

        $first = $builder->build(1, 'large', 'ar', ['owner' => $owner, 'people' => $people, 'name' => 'شركة النيل الرقمية', 'slug' => 'nile-digital']);
        $builder->build(2, 'medium', 'en', ['owner' => $owner, 'people' => $people, 'name' => 'Delta Labs', 'slug' => 'delta-labs']);

        foreach ([$owner, ...array_values($people)] as $user) {
            $user->forceFill(['current_company_id' => $first->id])->save();
        }

        $owner->forceFill(['super_admin_at' => now()])->save();

        $extra = max(0, (int) (config('taskora.seed_companies') ?? 3) - 2);

        for ($i = 0; $i < $extra; $i++) {
            $builder->build(3 + $i, ['small', 'medium', 'large'][$i % 3], $i % 3 === 1 ? 'en' : 'ar');
        }
    }

    private function user(string $email, string $name, string $locale): User
    {
        return User::query()->forceCreate([
            'name' => $name,
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Passwords::hash(),
            'locale' => $locale,
        ]);
    }
}
