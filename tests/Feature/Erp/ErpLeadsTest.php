<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\CopyDocument;
use App\Domain\Erp\Actions\IssueDocument;
use App\Domain\Erp\Actions\ManageLead;
use App\Domain\Erp\Actions\RespondToQuote;
use App\Domain\Erp\Enums\DocumentType;
use App\Domain\Erp\Enums\LeadStage;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\Lead;
use App\Domain\Erp\Notifications\LeadsDue;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ErpHelpers.php';

beforeEach(function () {
    $this->travelTo('2027-03-10 09:00');
    [$this->owner, $this->company] = erpCompany();
});

/**
 * @param  array<string, mixed>  $data
 */
function lead(Company $company, User $actor, string $name = 'Orbit', array $data = []): Lead
{
    return inCompany($company, fn () => app(ManageLead::class)->create($company, $actor, ['name' => $name, ...$data]));
}

it('adds one, changes it, and keeps what was said', function () {
    $this->actingAs($this->owner)->post(route('erp.leads.store', $this->company), [
        'name' => 'Orbit', 'phone' => '0100', 'source' => 'referral', 'value' => '5000', 'next_step' => 'Call', 'next_on' => '2027-03-10',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $lead = Lead::withoutGlobalScopes()->sole();
    // Whoever adds it follows it up.
    expect($lead->owner_id)->toBe($this->owner->id)->and($lead->stage)->toBe(LeadStage::New);

    $this->patch(route('erp.leads.update', [$this->company, $lead]), ['value' => '6000.50'])->assertSessionHasNoErrors();
    $this->post(route('erp.leads.notes.store', [$this->company, $lead]), ['body' => 'Wants a website'])->assertSessionHasNoErrors();
    $this->post(route('erp.leads.move', [$this->company, $lead]), ['stage' => 'contacted'])->assertSessionHasNoErrors();

    $this->get(route('erp.leads.show', [$this->company, $lead]))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('erp/leads/show')
        ->where('lead.value', '6000.50')->where('lead.phone', '0100')->where('lead.due', true)
        ->where('lead.notes.0.stage', 'contacted')->where('lead.notes.1.body', 'Wants a website')->where('lead.notes.1.by.id', $this->owner->id));

    $this->delete(route('erp.leads.destroy', [$this->company, $lead]))->assertRedirect(route('erp.leads.index', $this->company));
    expect(Lead::withoutGlobalScopes()->count())->toBe(0);
});

it('is only for people who sell, and followed up by one of them', function () {
    $member = joinCompany(User::factory()->create(), $this->company, CompanyRole::Member);
    $lead = lead($this->company, $this->owner);

    $this->actingAs($member)->get(route('erp.leads.index', $this->company))->assertForbidden();
    $this->get(route('erp.leads.show', [$this->company, $lead]))->assertForbidden();
    $this->post(route('erp.leads.quote', [$this->company, $lead]))->assertForbidden();
    $this->getJson(route('search', ['company' => $this->company, 'q' => 'orbit']))->assertJsonPath('results', []);

    $this->actingAs($this->owner)->patch(route('erp.leads.update', [$this->company, $lead]), ['owner_id' => $member->id])->assertSessionHasErrors('owner_id');
    $this->getJson(route('search', ['company' => $this->company, 'q' => 'orbit']))->assertJsonPath('results.0.kind', 'lead');
});

it('makes a client when won, once, and asks why when lost', function () {
    $lead = lead($this->company, $this->owner, 'Orbit', ['email' => 'Sales@Orbit.test', 'phone' => '0100', 'note' => 'A shop']);
    $move = fn (array $data) => $this->actingAs($this->owner)->post(route('erp.leads.move', [$this->company, $lead]), $data);

    $move(['stage' => 'lost'])->assertSessionHasErrors('reason');
    $move(['stage' => 'lost', 'reason' => 'Too expensive'])->assertSessionHasNoErrors();
    expect($lead->refresh()->lost_reason)->toBe('Too expensive')->and($lead->closed_at)->not->toBeNull();

    $move(['stage' => 'won'])->assertSessionHasNoErrors();
    $client = Client::withoutGlobalScopes()->sole();
    expect($client->name)->toBe('Orbit')->and($client->contact_email)->toBe('sales@orbit.test')->and($client->notes)->toBe("0100\nA shop")
        ->and($lead->refresh()->client_id)->toBe($client->id)->and($lead->lost_reason)->toBeNull();

    $move(['stage' => 'interested']);
    expect($lead->refresh()->closed_at)->toBeNull();

    // Another job for the same client, archived since: it comes back.
    $client->forceFill(['archived_at' => now()])->save();
    $again = lead($this->company, $this->owner, ' orbit ');
    $this->post(route('erp.leads.move', [$this->company, $again]), ['stage' => 'won'])->assertSessionHasNoErrors();
    expect(Client::withoutGlobalScopes()->count())->toBe(1)->and($again->refresh()->client_id)->toBe($client->id)
        ->and($client->refresh()->archived_at)->toBeNull();
});

it('goes from a quote to a client when the quote is accepted', function () {
    Notification::fake();
    $lead = lead($this->company, $this->owner);

    $response = $this->actingAs($this->owner)->post(route('erp.leads.quote', [$this->company, $lead]));
    $quote = ErpDocument::withoutGlobalScopes()->sole();
    $response->assertRedirect(route('erp.documents.edit', [$this->company, $quote]));
    expect($quote->lead_id)->toBe($lead->id)->and($quote->client_id)->toBe($lead->refresh()->client_id)->and($lead->stage)->toBe(LeadStage::Quoted);

    // A changed copy is still theirs, and accepting that one counts.
    $copy = inCompany($this->company, function () use ($quote) {
        $copy = app(CopyDocument::class)->handle($quote, $this->owner);
        $copy->lines()->create(['company_id' => $this->company->id, 'kind' => 'item', 'position' => 0, 'description' => 'Site', 'quantity' => '1', 'unit_price' => '10', 'tax_rate' => '0', 'net' => '10']);

        return app(IssueDocument::class)->handle($this->company, $copy, $this->owner);
    });
    app(RespondToQuote::class)->handle($this->company, $copy, true, 'Mona', null, null);

    expect($lead->refresh()->stage)->toBe(LeadStage::Won);
    $this->get(route('erp.leads.show', [$this->company, $lead]))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('lead.quotes', 2)->where('lead.notes.0.stage', 'won')->where('lead.notes.0.by', null));

    $this->post(route('erp.leads.quote', [$this->company, $lead]))->assertSessionHasErrors('lead');
    // The statement for it isn't another quote.
    $statement = inCompany($this->company, fn () => app(CopyDocument::class)->handle($copy->refresh(), $this->owner, DocumentType::Statement));
    expect($statement->lead_id)->toBeNull();
});

it('leaves a lead alone when the quote is declined', function () {
    Notification::fake();
    $lead = lead($this->company, $this->owner);
    $client = erpClient($this->company);
    $quote = erpIssued($this->company, $this->owner, $client, 'quote', ['lead_id' => $lead->id]);
    app(RespondToQuote::class)->handle($this->company, $quote, false, 'Mona', null, null);

    expect($lead->refresh()->stage)->toBe(LeadStage::New);
});

it('shows open ones and the recently closed on the board, and finds the rest', function () {
    $late = lead($this->company, $this->owner, 'Late', ['next_on' => '2027-03-01', 'value' => '100']);
    lead($this->company, $this->owner, 'Later', ['next_on' => '2027-04-01', 'value' => '50.25']);
    $old = lead($this->company, $this->owner, 'Old', ['value' => '7']);
    $won = lead($this->company, $this->owner, 'Won', ['value' => '30']);
    inCompany($this->company, function () use ($old, $won) {
        app(ManageLead::class)->move($old, LeadStage::Lost, $this->owner, 'No answer');
        app(ManageLead::class)->move($won, LeadStage::Won, $this->owner);
    });
    $old->refresh()->forceFill(['closed_at' => now()->subDays(40)])->save();
    $names = fn (array $query) => array_column($this->actingAs($this->owner)->get(route('erp.leads.index', ['company' => $this->company, ...$query]))->assertOk()
        ->viewData('page')['props']['leads'], 'name');

    expect($names([]))->toBe(['Late', 'Later', 'Won'])
        ->and($names(['q' => 'old']))->toBe(['Old'])
        ->and($names(['q' => '%']))->toBe([])
        ->and($names(['owner_id' => $this->owner->id + 1]))->toBe([]);
    $this->get(route('erp.leads.index', $this->company))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('summary', ['open_count' => 2, 'open_value' => '150.25', 'due_count' => 1, 'won_count' => 1, 'won_value' => '30.00'])
        ->where('leads.0.id', $late->id)->where('leads.0.due', true)->where('leads.1.due', false)->where('hidden', 0));
});

it('emails each person once for a day they set', function () {
    Notification::fake();
    $admin = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);
    $first = lead($this->company, $this->owner, 'One', ['next_on' => '2027-03-10', 'next_step' => 'Call']);
    lead($this->company, $this->owner, 'Two', ['next_on' => '2027-03-02']);
    lead($this->company, $this->owner, 'Tomorrow', ['next_on' => '2027-03-11']);
    lead($this->company, $this->owner, 'Theirs', ['next_on' => '2027-03-10', 'owner_id' => $admin->id]);
    $nobody = lead($this->company, $this->owner, 'Nobody', ['next_on' => '2027-03-10']);
    $nobody->forceFill(['owner_id' => null])->save();

    $this->artisan('erp:remind-leads')->assertSuccessful();
    $this->artisan('erp:remind-leads')->assertSuccessful();

    Notification::assertSentToTimes($this->owner, LeadsDue::class, 1);
    Notification::assertSentTo($admin, LeadsDue::class, fn (LeadsDue $n) => array_column($n->items, 'name') === ['Theirs']
        && str_ends_with($n->toMail($admin)->actionUrl, '/erp/leads/'.$n->items[0]['id']));
    Notification::assertSentTo($this->owner, LeadsDue::class, fn (LeadsDue $n) => array_column($n->items, 'name') === ['Two', 'One']
        && in_array('One: Call', $n->toMail($this->owner)->introLines, true));

    // Another day is another reminder.
    inCompany($this->company, fn () => app(ManageLead::class)->update($first->refresh(), ['next_on' => '2027-03-12']));
    $this->travelTo('2027-03-12 09:00');
    $this->artisan('erp:remind-leads')->assertSuccessful();
    Notification::assertSentToTimes($this->owner, LeadsDue::class, 2);
});

it('does the same over the API', function () {
    Sanctum::actingAs($this->owner);
    $headers = companyHeaders($this->company);
    $id = $this->postJson('/api/v1/erp/leads', ['name' => 'Orbit', 'value' => '10'], $headers)->assertCreated()->json('data.id');

    $this->getJson('/api/v1/erp/leads?stage=new', $headers)->assertOk()->assertJsonPath('data.0.id', $id);
    $this->getJson('/api/v1/erp/leads?stage=won', $headers)->assertOk()->assertJsonPath('data', []);
    $this->getJson('/api/v1/erp/leads/summary', $headers)->assertOk()->assertJsonPath('data.open_value', '10.00');
    $this->patchJson("/api/v1/erp/leads/{$id}", ['next_on' => '2027-03-20'], $headers)->assertOk()->assertJsonPath('data.next_on', '2027-03-20');
    $this->postJson("/api/v1/erp/leads/{$id}/notes", ['body' => 'Called'], $headers)->assertCreated()->assertJsonPath('data.by.id', $this->owner->id);
    $this->postJson("/api/v1/erp/leads/{$id}/stage", ['stage' => 'lost'], $headers)->assertUnprocessable()->assertJsonValidationErrorFor('reason');
    $this->postJson("/api/v1/erp/leads/{$id}/stage", ['stage' => 'interested'], $headers)->assertOk()->assertJsonPath('data.stage', 'interested');
    $this->postJson("/api/v1/erp/leads/{$id}/quote", [], $headers)->assertCreated()->assertJsonPath('data.type', 'quote');
    $this->getJson("/api/v1/erp/leads/{$id}", $headers)->assertOk()->assertJsonPath('data.stage', 'quoted')->assertJsonCount(1, 'data.quotes');
    $this->deleteJson("/api/v1/erp/leads/{$id}", [], $headers)->assertNoContent();

    Sanctum::actingAs(joinCompany(User::factory()->create(), $this->company, CompanyRole::Member));
    $this->getJson('/api/v1/erp/leads', $headers)->assertForbidden();
});
