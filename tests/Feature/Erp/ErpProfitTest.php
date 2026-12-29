<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Erp\Models\BillRate;
use App\Domain\Erp\Models\Expense;
use Inertia\Testing\AssertableInertia;

require_once __DIR__.'/ErpHelpers.php';

/*
| Profit per project and client, and who sees how much of it.
*/

it('takes hours at their cost and expenses off what was billed', function () {
    $this->travelTo('2026-10-20 12:00');
    [$owner, $company] = erpCompany(['tax_registered' => true, 'tax_rate' => '15']);
    [$member] = memberOf($company);
    $client = erpClient($company);
    $project = makeProject($company, $owner, ['client_id' => $client->id]);
    $this->actingAs($owner);

    foreach ([['2026-01-01', '50'], ['2026-10-10', '80']] as [$from, $cost]) {
        $this->post(route('erp.cost-rates.store', $company), ['user_id' => $owner->id, 'hourly_cost' => $cost, 'effective_from' => $from])->assertSessionHasNoErrors();
    }

    inCompany($company, fn () => BillRate::query()->create(['hourly_rate' => '200']));
    erpHours($project, $owner, '2026-10-05', 10); // 500
    erpHours($project, $owner, '2026-10-12', 1);  // 80, after the raise
    erpHours($project, $member, '2026-10-12', 2, ['billable' => false]); // no cost set
    inCompany($company, fn () => Expense::query()->create([
        'user_id' => $owner->id, 'project_id' => $project->id, 'category' => 'software', 'currency' => 'SAR', 'amount' => '115', 'tax_amount' => '15', 'spent_on' => '2026-10-06', 'status' => 'approved',
    ]));
    erpIssued($company, $owner, $client, data: ['project_id' => $project->id, 'discount_percent' => 10, 'lines' => [['description' => 'x', 'quantity' => 1, 'unit_price' => '2000']]]);
    erpIssued($company, $owner, $client, 'quote'); // a quote isn't income
    erpDraft($company, $owner, $client);

    $this->get(route('erp.profit.index', [$company, 'from' => '2026-10-01', 'to' => '2026-10-31']))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('detailed', true)
        ->has('report.rows', 1)
        ->where('report.rows.0.revenue', '1800.00')
        ->where('report.rows.0.labor', '580.00')
        ->where('report.rows.0.expenses', '100.00')
        ->where('report.rows.0.profit', '1120.00')
        ->where('report.rows.0.margin', 62.2)
        ->where('report.rows.0.unbilled', '2200.00')
        ->where('report.rows.0.uncosted_seconds', 7200)
        ->where('report.clients.0.client.name', 'Acme')
        ->where('report.totals.profit', '1120.00'));
    $this->get(route('erp.index', $company))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('overview.month.profit', '1120.00')->where('overview.outstanding', '2070.00')->where('overview.quotes_open_count', 1)
        ->where('overview.months.5.billed', '2070.00'));
    $this->get(route('erp.profit.index', [$company, 'from' => '2026-09-01', 'to' => '2026-09-30']))->assertInertia(fn (AssertableInertia $page) => $page->has('report.rows', 0));

    $csv = $this->get(route('erp.profit.export', [$company, 'from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk()->streamedContent();
    expect($csv)->toContain('1120.00')->toContain('580.00');
});

it('shows a project’s lead one total, when the company allows it', function () {
    $this->travelTo('2026-10-20 12:00');
    [$owner, $company] = erpCompany();
    [$lead] = memberOf($company, CompanyRole::Member);
    $project = makeProject($company, $owner);
    $secret = makeProject($company, $owner, ['key' => 'SEC', 'name' => 'Secret']);
    addToProject($project, $lead, ProjectRole::Lead);
    addToProject($secret, $lead, ProjectRole::Member);
    erpHours($project, $owner, '2026-10-05', 10);
    erpHours($secret, $owner, '2026-10-05', 10);
    $this->actingAs($owner)->post(route('erp.cost-rates.store', $company), ['user_id' => $owner->id, 'hourly_cost' => '50', 'effective_from' => '2026-01-01']);

    $this->actingAs($lead)->get(route('erp.profit.index', $company))->assertForbidden();
    $this->actingAs($owner)->put(route('erp.settings.update', $company), ['leads_see_profit' => true]);
    $this->actingAs($lead)->get(route('erp.profit.index', $company))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('detailed', false)
        ->where('currentCompany.erp.profit', true)
        ->has('report.rows', 1)
        ->where('report.rows.0.project.key', 'VTX')
        ->where('report.rows.0.cost', '500.00')
        ->where('report.rows.0.labor', null)
        ->where('report.rows.0.expenses', null)
        ->where('report.totals.labor', null));
    expect($this->get(route('erp.profit.export', $company))->streamedContent())->not->toContain('Secret');
});

it('keeps what people cost from everyone without the finance permission', function () {
    [$owner, $company] = erpCompany();
    [$admin] = memberOf($company, CompanyRole::Admin);
    $this->actingAs($owner)->post(route('erp.cost-rates.store', $company), ['user_id' => $owner->id, 'hourly_cost' => '77.77', 'effective_from' => '2026-01-01']);

    $this->actingAs($admin)->get(route('erp.rates.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('costRates', null));
    $this->post(route('erp.cost-rates.store', $company), ['user_id' => $owner->id, 'hourly_cost' => '1', 'effective_from' => '2026-01-01'])->assertForbidden();
    $this->get(route('erp.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('overview.month', null));
    $this->get(route('audit.index', $company))->assertOk()->assertDontSee('77.77');
    $this->getJson('/api/v1/erp/rates', companyHeaders($company))->assertDontSee('77.77');
});
