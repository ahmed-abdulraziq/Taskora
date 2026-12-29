<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Erp\Queries\Journal;
use App\Domain\Erp\Support\Money;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
| T-415: `php artisan db:seed` gives a sign-in account for each role in
| an Arabic and an English company, with every part of the app filled in.
*/

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    config(['taskora.seed_companies' => 2]);
});

it('gives each role a sign-in account in both companies', function () {
    $this->seed(DemoSeeder::class);

    $companies = Company::query()->whereIn('slug', ['nile-digital', 'delta-labs'])->orderBy('id')->get();

    expect($companies->pluck('locale')->map(fn ($l) => $l instanceof BackedEnum ? $l->value : $l)->all())->toBe(['ar', 'en']);

    foreach (['owner', ...array_keys(DemoSeeder::ACCOUNTS)] as $role) {
        $user = User::query()->where('email', "{$role}@taskora.test")->firstOrFail();

        foreach ($companies as $company) {
            expect(DB::table('company_user')->where('company_id', $company->id)->where('user_id', $user->id)->value('role'))->toBe(CompanyRole::from($role)->value);
        }

        expect($user->current_company_id)->toBe($companies[0]->id);
    }

    $member = User::query()->where('email', 'member@taskora.test')->firstOrFail();

    expect(DB::table('project_user')->where('user_id', $member->id)->count())->toBeGreaterThanOrEqual(4)
        ->and(DB::table('task_user')->where('user_id', $member->id)->count())->toBeGreaterThan(0)
        ->and(DB::table('time_entries')->where('user_id', $member->id)->count())->toBeGreaterThan(0)
        ->and(User::query()->where('email', 'owner@taskora.test')->value('super_admin_at'))->not->toBeNull();
});

it('fills in every part of the app', function () {
    $this->seed(DemoSeeder::class);

    $company = Company::query()->where('slug', 'nile-digital')->firstOrFail();
    $count = fn (string $table) => DB::table($table)->where('company_id', $company->id)->count();

    foreach (['clients', 'sprints', 'sprint_snapshots', 'milestones', 'comments', 'company_roles', 'audit_logs', 'invitations', 'meeting_agenda_items', 'meeting_action_items', 'access_grants', 'timesheets', 'erp_leave_requests', 'erp_leave_days', 'erp_attendance', 'erp_advances', 'erp_advance_repayments', 'erp_contracts', 'erp_employee_files', 'erp_payrolls', 'erp_payslips', 'erp_payslip_lines', 'erp_settlements', 'erp_suppliers', 'erp_purchases', 'erp_purchase_lines', 'erp_purchase_payments', 'erp_stock_movements'] as $table) {
        expect($count($table))->toBeGreaterThan(0, $table);
    }

    // One running sprint at most in each project, with its burndown.
    $running = DB::table('sprints')->where('company_id', $company->id)->where('status', SprintStatus::Active->value)->get();

    expect($running)->not->toBeEmpty()
        ->and($running->pluck('project_id')->duplicates())->toBeEmpty()
        ->and(DB::table('sprint_snapshots')->whereIn('sprint_id', $running->pluck('id'))->count())->toBeGreaterThan(0)
        ->and(DB::table('sprints')->where('company_id', $company->id)->where('status', SprintStatus::Completed->value)->where('completed_points', '>', 0)->count())->toBeGreaterThan(0);

    // Billable time on the client projects, and none on the others.
    expect(DB::table('time_entries')->join('projects', 'projects.id', '=', 'time_entries.project_id')->where('time_entries.company_id', $company->id)->where('projects.billable', false)->where('time_entries.billable', true)->count())->toBe(0)
        ->and(DB::table('time_entries')->where('company_id', $company->id)->where('billable', true)->count())->toBeGreaterThan(0);

    // Mentions reach the bell; no seeded notification waits for the email digest.
    expect(DB::table('comment_mentions')->count())->toBeGreaterThan(0)
        ->and(DB::table('notifications')->where('type', 'comment.mentioned')->count())->toBe(DB::table('comment_mentions')->count())
        ->and(DB::table('notifications')->whereNull('emailed_at')->count())->toBe(0)
        ->and(DB::table('message_reactions')->count())->toBeGreaterThan(0)
        ->and(DB::table('folders')->where('company_id', $company->id)->where('restricted', true)->count())->toBe(1);
});

it('sends chat messages in time order', function () {
    $this->seed(DemoSeeder::class);

    foreach (DB::table('messages')->orderBy('id')->get(['company_id', 'created_at'])->groupBy('company_id') as $messages) {
        $times = $messages->pluck('created_at')->all();

        expect($times)->toBe(collect($times)->sort()->values()->all());
    }
});

it('refuses to seed demo accounts in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--class' => DemoSeeder::class, '--force' => true])->assertSuccessful();

    expect(User::query()->where('email', 'owner@taskora.test')->exists())->toBeFalse();
});

it('seeds an online demo with a password of its own', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['taskora.seed_password' => 'Only-Here-42']);

    foreach ([1, 2] as $time) {
        $this->artisan('db:seed', ['--class' => DemoSeeder::class, '--force' => true])->assertSuccessful();
    }

    $users = User::query()->pluck('password')->unique();

    expect(User::query()->where('email', 'owner@taskora.test')->count())->toBe(1)
        ->and($users)->toHaveCount(1)
        ->and(Hash::check('Only-Here-42', $users->first()))->toBeTrue()
        ->and(Hash::check('password', $users->first()))->toBeFalse();
});

it('makes no demo account a platform admin online, and takes it back from one seeded before', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['taskora.seed_password' => 'Only-Here-42']);

    $this->artisan('db:seed', ['--class' => DemoSeeder::class, '--force' => true])->assertSuccessful();

    expect(User::query()->whereNotNull('super_admin_at')->exists())->toBeFalse();

    // A server seeded before this rule: the next start takes it back.
    User::query()->where('email', 'owner@taskora.test')->update(['super_admin_at' => now()]);
    $real = User::factory()->create(['super_admin_at' => now()]);

    $this->artisan('db:seed', ['--class' => DemoSeeder::class, '--force' => true])->assertSuccessful();

    expect(User::query()->where('email', 'owner@taskora.test')->value('super_admin_at'))->toBeNull()
        ->and($real->fresh()->super_admin_at)->not->toBeNull();
});

it('has ERP books that agree with its records', function () {
    $this->seed(DemoSeeder::class);

    foreach (Company::query()->whereIn('slug', ['nile-digital', 'delta-labs'])->get() as $company) {
        app(CurrentCompany::class)->runAs($company, function () use ($company) {
            $journal = app(Journal::class);
            $entries = $journal->entries('2000-01-01', '2099-12-31', true);

            foreach ($entries as $entry) {
                expect(Money::sum(array_column($entry['lines'], 'amount')))->toBe('0.00', $entry['kind'].' '.$entry['reference']);
            }

            $found = array_column($journal->totals($entries), 'balance', 'account');
            $sum = fn (string $table, string $column) => Money::sum(DB::table($table)->where('company_id', $company->id)->pluck($column));
            $owed = DB::table('erp_documents')->where('company_id', $company->id)->where('type', 'statement')->where('status', 'issued')->get()
                ->map(fn ($d) => Money::minus($d->total, $d->paid_total));
            $lent = DB::table('erp_advances')->where('company_id', $company->id)->whereNotNull('paid_on')->get()
                ->map(fn ($a) => Money::minus($a->amount, $a->repaid_total));

            expect($found['receivables'])->toBe(Money::sum($owed))
                ->and($found['inventory'])->toBe($sum('erp_items', 'stock_value'))
                ->and($found['advances'])->toBe(Money::sum($lent));
        });
    }
});
