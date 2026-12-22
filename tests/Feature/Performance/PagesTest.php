<?php

use App\Domain\Companies\Models\Company;
use App\Domain\Projects\Models\Project;
use App\Domain\TimeTracking\Models\TimeEntry;
use App\Support\PageTimings;
use Database\Seeders\Demo\DemoCompany;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
| T-415: the demo data seeds cleanly, and the main pages stay within a
| query budget with a company full of it. A page that suddenly runs the
| same query once per row (N+1) fails here before it is slow in production.
*/

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
});

it('seeds a company full of data', function () {
    $company = app(DemoCompany::class)->build(7, 'medium', 'ar');

    expect($company->memberships()->count())->toBe(DemoCompany::SIZES['medium']['people'])
        ->and(Project::withoutGlobalScopes()->where('company_id', $company->id)->count())->toBe(DemoCompany::SIZES['medium']['projects'])
        ->and(TimeEntry::withoutGlobalScopes()->where('company_id', $company->id)->count())->toBeGreaterThan(100);
});

it('keeps the main pages within their query budget', function () {
    app(DemoCompany::class)->build(8, 'medium', 'en');
    app(DemoCompany::class)->build(9, 'small', 'ar');

    $timings = app(PageTimings::class);
    $failures = [];

    foreach ($timings->samples(2) as $sample) {
        $pages = $timings->pagesFor($sample['company']);
        expect($pages)->toHaveCount(15);

        foreach ($sample['people'] as $role => $user) {
            foreach ($timings->measure($user, $pages, 1) as $row) {
                $where = "{$row['page']} as {$role} in {$sample['company']->slug}";

                // The Owner opens everything; some pages are closed to a
                // Member (approvals, say).
                if (! in_array($row['status'], $role === 'owner' ? [200] : [200, 403], true)) {
                    $failures[] = "{$where}: status {$row['status']}";
                } elseif ($row['queries'] > 60) {
                    $failures[] = "{$where}: {$row['queries']} queries, most run: ".json_encode($row['top'], JSON_UNESCAPED_SLASHES);
                } elseif ($row['repeated'] >= 10) {
                    $failures[] = "{$where}: same query {$row['repeated']} times: {$row['repeated_sql']}";
                }
            }
        }
    }

    expect($failures)->toBe([]);
});

it('measures the pages from the command line', function () {
    app(DemoCompany::class)->build(10, 'small', 'en');

    $this->artisan('taskora:perf', ['--companies' => 1, '--runs' => 1])->assertSuccessful();
    expect(Company::query()->count())->toBe(1);
});
