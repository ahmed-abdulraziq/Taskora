<?php

use App\Domain\Clients\Models\ClientPage;
use App\Domain\Companies\Enums\CompanyRole;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/../Erp/ErpHelpers.php';

beforeEach(function () {
    [$this->owner, $this->company] = erpCompany();
    $this->client = erpClient($this->company);
    $this->project = makeProject($this->company, $this->owner);
    inCompany($this->company, fn () => $this->project->forceFill(['client_id' => $this->client->id, 'progress' => 40])->save());
});

function pageUrl(): string
{
    return route('client-pages.show', ['token' => ClientPage::withoutGlobalScopes()->sole()->token]);
}

it('shows a client their projects and documents from one link', function () {
    inCompany($this->company, fn () => $this->project->milestones()->create(['company_id' => $this->company->id, 'name' => 'Launch', 'due_on' => '2027-03-01']));
    $hidden = makeProject($this->company, $this->owner, ['name' => 'Hidden', 'key' => 'HID']);
    inCompany($this->company, fn () => $hidden->forceFill(['client_id' => $this->client->id])->save());
    $statement = erpIssued($this->company, $this->owner, $this->client);

    $this->actingAs($this->owner)->put(route('clients.page.update', ['company' => $this->company, 'client' => $this->client]), ['show_documents' => true, 'hidden_projects' => [$hidden->id, 999]])
        ->assertSessionHasNoErrors();
    $this->get(pageUrl())->assertOk();
    expect(ClientPage::withoutGlobalScopes()->sole())->viewed_at->toBeNull()->hidden_projects->toBe([$hidden->id]);

    auth()->logout();
    $this->get(pageUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('clients/shared')
        ->has('page.projects', 1)->where('page.projects.0.progress', 40)->where('page.projects.0.milestones.0.name', 'Launch')
        ->has('page.money.statements', 1)->where('page.money.statements.0.number', $statement->number)
        ->where('page.money.owed', $statement->total));
    expect(ClientPage::withoutGlobalScopes()->sole()->viewed_at)->not->toBeNull();
});

it('closes old links, and the page of an archived client', function () {
    $ids = ['company' => $this->company, 'client' => $this->client];
    $this->actingAs($this->owner)->put(route('clients.page.update', $ids), ['show_documents' => false]);
    $old = pageUrl();
    $this->get($old)->assertInertia(fn (AssertableInertia $page) => $page->where('page.money', null));
    $this->post(route('clients.page.renew', $ids))->assertSessionHasNoErrors();
    $this->get($old)->assertNotFound();
    $this->get(pageUrl())->assertOk();

    $this->post(route('clients.archive', $ids));
    $this->get(pageUrl())->assertStatus(410);
    $this->delete(route('clients.page.destroy', $ids));
    expect(ClientPage::withoutGlobalScopes()->count())->toBe(0);
});

it('needs the sales permission to show documents', function () {
    [$manager] = memberOf($this->company, CompanyRole::Manager);
    [$member] = memberOf($this->company, CompanyRole::Member);
    $url = "/api/v1/clients/{$this->client->id}/page";
    $h = companyHeaders($this->company);

    Sanctum::actingAs($manager);
    $this->putJson($url, ['show_documents' => true], $h)->assertJsonValidationErrors('show_documents');
    $this->getJson($url, $h)->assertOk()->assertJsonPath('data', null);
    $this->putJson($url, ['show_documents' => false], $h)->assertOk()->assertJsonPath('data.show_documents', false);
    $this->postJson("{$url}/renew", [], $h)->assertOk();
    $this->deleteJson($url, [], $h)->assertNoContent();

    Sanctum::actingAs($member);
    $this->putJson($url, ['show_documents' => false], $h)->assertForbidden();
});
