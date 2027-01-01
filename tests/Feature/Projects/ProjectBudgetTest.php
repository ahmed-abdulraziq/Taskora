<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Enums\ProjectRole;
use App\Domain\Projects\Models\ProjectBudget;
use App\Domain\Projects\Notifications\BudgetNearlySpent;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/../Erp/ErpHelpers.php';

beforeEach(function () {
    Notification::fake();
    [$this->owner, $this->company] = erpCompany();
    [$this->lead] = memberOf($this->company, CompanyRole::Member);
    $this->project = makeProject($this->company, $this->owner);
    addToProject($this->project, $this->lead, ProjectRole::Lead);
    $this->url = "/{$this->company->slug}/projects/{$this->project->key}";
});

it('shows the hours spent to its leads only', function () {
    $this->actingAs($this->lead)->put("{$this->url}/budget", ['kind' => 'hours', 'total' => 10])->assertRedirect()->assertSessionHasNoErrors();
    erpHours($this->project, $this->lead, '2026-10-05', 7.99);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page) => $page->where('budget.percent', 79)->where('budget.spent', 7.99)->where('budget.currency', null));

    [$member] = memberOf($this->company, CompanyRole::Member);
    addToProject($this->project, $member);
    $this->actingAs($member)->get($this->url)->assertInertia(fn (AssertableInertia $page) => $page->where('budget', null));
    $this->put("{$this->url}/budget", ['kind' => 'hours', 'total' => 10])->assertForbidden();
});

it('tells the leads at 80% and at 100%, once each', function () {
    [$member] = memberOf($this->company, CompanyRole::Member);
    addToProject($this->project, $member);
    $this->actingAs($this->lead)->put("{$this->url}/budget", ['kind' => 'hours', 'total' => 10]);
    erpHours($this->project, $this->lead, '2026-10-05', 7);
    $this->artisan('projects:check-budgets');
    Notification::assertNothingSent();

    erpHours($this->project, $this->lead, '2026-10-06', 1);
    $this->artisan('projects:check-budgets');
    $this->artisan('projects:check-budgets');
    Notification::assertSentToTimes($this->lead, BudgetNearlySpent::class, 1);
    Notification::assertNotSentTo($member, BudgetNearlySpent::class);

    erpHours($this->project, $this->lead, '2026-10-07', 3);
    $this->artisan('projects:check-budgets');
    $this->artisan('projects:check-budgets');
    Notification::assertSentToTimes($this->lead, BudgetNearlySpent::class, 2);
    Notification::assertSentTo($this->lead, BudgetNearlySpent::class, fn ($n) => $n->percent === 110 && str_contains($n->toMail($this->lead)->subject, $this->project->name));
});

it('starts over when the budget changes, and stays quiet once archived', function () {
    $this->actingAs($this->lead)->put("{$this->url}/budget", ['kind' => 'hours', 'total' => 10]);
    erpHours($this->project, $this->lead, '2026-10-05', 9);
    $this->artisan('projects:check-budgets');
    $this->put("{$this->url}/budget", ['kind' => 'hours', 'total' => 11]);
    $this->artisan('projects:check-budgets');
    Notification::assertSentToTimes($this->lead, BudgetNearlySpent::class, 2);

    $this->put("{$this->url}/budget", ['kind' => 'hours', 'total' => 9]);
    $this->project->forceFill(['archived_at' => now()])->save();
    $this->artisan('projects:check-budgets');
    Notification::assertSentToTimes($this->lead, BudgetNearlySpent::class, 2);
});

it('keeps a budget in money to those who see what projects cost', function () {
    $this->actingAs($this->owner)->post(route('erp.cost-rates.store', $this->company), ['user_id' => $this->lead->id, 'hourly_cost' => '50', 'effective_from' => '2026-01-01'])->assertSessionHasNoErrors();
    erpHours($this->project, $this->lead, '2026-10-05', 9);

    $this->actingAs($this->lead)->put("{$this->url}/budget", ['kind' => 'amount', 'total' => 500])->assertForbidden();
    $this->actingAs($this->owner)->put("{$this->url}/budget", ['kind' => 'amount', 'total' => 500])->assertRedirect();
    $this->get($this->url)->assertInertia(fn (AssertableInertia $page) => $page->where('budget.spent', 450)->where('budget.percent', 90)->where('budget.currency', 'SAR'));

    $this->actingAs($this->lead)->get("{$this->url}/settings")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('budget', null)->where('budgetHidden', true)->where('budgetKinds', ['hours'])->where('currency', null));
    $this->put("{$this->url}/budget", ['kind' => 'hours', 'total' => 10])->assertForbidden();
    $this->delete("{$this->url}/budget")->assertForbidden();

    $this->artisan('projects:check-budgets');
    Notification::assertSentTo($this->owner, BudgetNearlySpent::class);
    Notification::assertNotSentTo($this->lead, BudgetNearlySpent::class);
});

it('is read, set and removed over the API', function () {
    Sanctum::actingAs($this->owner);
    $h = companyHeaders($this->company);
    $api = "/api/v1/projects/{$this->project->key}/budget";

    $this->getJson($api, $h)->assertOk()->assertJsonPath('data', null);
    $this->putJson($api, ['kind' => 'days', 'total' => 0], $h)->assertUnprocessable()->assertJsonValidationErrors(['kind', 'total']);
    $this->putJson($api, ['kind' => 'hours', 'total' => 40], $h)->assertOk()->assertJsonPath('data.total', 40)->assertJsonPath('data.percent', 0);
    $this->deleteJson($api, [], $h)->assertNoContent();
    expect(ProjectBudget::withoutGlobalScopes()->count())->toBe(0);
});
