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
 * - owner@taskora.test owns both. On a computer of your own (not in
 *   production) it is also a platform admin (/admin, once two-factor
 *   sign-in is on). Never online: everyone who has the demo password
 *   could then see and suspend every company on the server. Give a real
 *   account that access with `php artisan taskora:super-admin`.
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

        if (app()->isProduction()) {
            $this->dropDemoPlatformAdmin();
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

        if (! app()->isProduction()) {
            $owner->forceFill(['super_admin_at' => now()])->save();
        }

        $extra = max(0, (int) (config('taskora.seed_companies') ?? 3) - 2);

        for ($i = 0; $i < $extra; $i++) {
            $builder->build(3 + $i, ['small', 'medium', 'large'][$i % 3], $i % 3 === 1 ? 'en' : 'ar');
        }
    }

    /**
     * Online demos seeded before this rule kept the Owner as a platform
     * admin; seeding runs at every start there, so this takes it back.
     */
    private function dropDemoPlatformAdmin(): void
    {
        $emails = ['owner@taskora.test', ...array_column(self::ACCOUNTS, 0)];
        $dropped = User::query()->whereIn('email', $emails)->whereNotNull('super_admin_at')->update(['super_admin_at' => null]);

        if ($dropped > 0) {
            $this->command->warn("Took platform admin access away from {$dropped} demo account(s).");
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
