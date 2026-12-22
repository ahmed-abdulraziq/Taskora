<?php

namespace Database\Seeders;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Projects\Actions\SetProjectMember;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Database\Seeders\Demo\DemoCompany;
use Database\Seeders\Demo\Passwords;
use Illuminate\Database\Seeder;

/**
 * A few companies full of data to click around in (T-415):
 *
 * - owner@taskora.test owns "شركة النيل الرقمية" (Arabic, large) and
 *   "Delta Labs" (English, medium).
 * - member@taskora.test is a Member of the first one, on two projects.
 *
 * Everyone's password is "password". SEED_COMPANIES adds more companies
 * of random sizes, each with its own people (user1@company3.test...).
 */
class DemoSeeder extends Seeder
{
    public function run(DemoCompany $builder, SetProjectMember $setMember, CurrentCompany $current): void
    {
        $owner = $this->user('owner@taskora.test', 'Ahmed Owner', 'ar');
        $member = $this->user('member@taskora.test', 'Mona Member', 'ar');

        $first = $builder->build(1, 'large', 'ar', ['owner' => $owner, 'name' => 'شركة النيل الرقمية', 'slug' => 'nile-digital']);
        $builder->build(2, 'medium', 'en', ['owner' => $owner, 'name' => 'Delta Labs', 'slug' => 'delta-labs']);

        $first->memberships()->create([
            'user_id' => $member->id,
            'role' => CompanyRole::Member,
            'status' => MemberStatus::Active,
            'job_title' => 'مطور واجهات',
            'joined_at' => now()->subMonths(3),
        ]);
        $member->forceFill(['current_company_id' => $first->id])->save();

        $current->runAs($first, function () use ($first, $member, $setMember) {
            foreach (Project::query()->where('company_id', $first->id)->whereNull('archived_at')->orderBy('position')->limit(2)->get() as $project) {
                $setMember->handle($project, $member->id, ProjectRole::Member);
            }
        });

        $extra = max(0, (int) (config('taskora.seed_companies') ?? 3) - 2);

        for ($i = 0; $i < $extra; $i++) {
            $builder->build(3 + $i, ['small', 'medium', 'large'][$i % 3], $i % 3 === 1 ? 'en' : 'ar');
        }

        $this->command->info('Demo ready. Sign in as owner@taskora.test or member@taskora.test with "password".');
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
