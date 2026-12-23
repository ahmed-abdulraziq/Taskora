<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Sprints\Enums\SprintStatus;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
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
