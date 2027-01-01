<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\StatementRepeat;
use App\Domain\Erp\Notifications\StatementsReady;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ErpHelpers.php';

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2027-01-31 09:00:00');
    [$this->owner, $this->company] = erpCompany();
    $this->client = erpClient($this->company);
});

function repeatOn(ErpDocument $document, array $data = []): string
{
    test()->actingAs(test()->owner)
        ->put("/{$document->company->slug}/erp/documents/{$document->id}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-02-28', ...$data])
        ->assertRedirect()->assertSessionHasNoErrors();

    return "/{$document->company->slug}/erp/documents/{$document->id}";
}

function statementsOf($company)
{
    return ErpDocument::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('id')->get();
}

it('writes the next draft on its day and tells whoever set it up', function () {
    $document = erpIssued($this->company, $this->owner, $this->client);
    repeatOn($document, ['covers' => 'previous']);

    $this->artisan('erp:repeat-statements');
    expect(statementsOf($this->company))->toHaveCount(1);

    $this->travelTo('2027-02-28 09:00:00');
    $this->artisan('erp:repeat-statements');
    $this->artisan('erp:repeat-statements');

    $all = statementsOf($this->company);
    expect($all)->toHaveCount(2)
        ->and($all[1]->status)->toBe(DocumentStatus::Draft)
        ->and($all[1]->total)->toBe($document->total)
        ->and($all[1]->client_id)->toBe($this->client->id)
        ->and($all[1]->period_from->toDateString())->toBe('2027-01-01')
        ->and($all[1]->period_to->toDateString())->toBe('2027-01-31')
        ->and($all[1]->created_by)->toBe($this->owner->id);
    Notification::assertSentToTimes($this->owner, StatementsReady::class, 1);
    Notification::assertSentTo($this->owner, StatementsReady::class, fn ($n) => str_contains($n->toMail($this->owner)->actionUrl, "documents/{$all[1]->id}"));
    expect(StatementRepeat::withoutGlobalScopes()->sole()->next_on->toDateString())->toBe('2027-03-28');
});

it('copies the latest one issued, so a new price carries on', function () {
    $first = erpIssued($this->company, $this->owner, $this->client);
    repeatOn($first);
    $second = erpIssued($this->company, $this->owner, $this->client, 'statement', ['lines' => [['description' => 'More', 'quantity' => 1, 'unit_price' => '1500']]]);
    $second->forceFill(['repeat_id' => $first->refresh()->repeat_id])->save();

    $this->travelTo('2027-02-28 09:00:00');
    $this->artisan('erp:repeat-statements');

    expect(statementsOf($this->company)->last()->subtotal)->toBe($second->subtotal);
});

it('makes one draft for days missed, and keeps the 31st after a short month', function () {
    $document = erpDraft($this->company, $this->owner, $this->client);
    repeatOn($document, ['starts_on' => '2027-03-31', 'covers' => 'current']);

    $this->travelTo('2027-05-10 09:00:00');
    $this->artisan('erp:repeat-statements');

    $all = statementsOf($this->company);
    expect($all)->toHaveCount(2)
        ->and($all[1]->period_from->toDateString())->toBe('2027-04-01')
        ->and(StatementRepeat::withoutGlobalScopes()->sole()->next_on->toDateString())->toBe('2027-05-31');
});

it('ends after its last day', function () {
    $document = erpDraft($this->company, $this->owner, $this->client);
    repeatOn($document, ['ends_on' => '2027-03-01']);

    $this->travelTo('2027-02-28 09:00:00');
    $this->artisan('erp:repeat-statements');

    expect(statementsOf($this->company))->toHaveCount(2)
        ->and(StatementRepeat::withoutGlobalScopes()->count())->toBe(0);
});

it('bills no archived client, and goes on when they come back', function () {
    repeatOn(erpDraft($this->company, $this->owner, $this->client));
    $this->client->forceFill(['archived_at' => now()])->save();

    $this->travelTo('2027-02-28 09:00:00');
    $this->artisan('erp:repeat-statements');

    expect(statementsOf($this->company))->toHaveCount(1)
        ->and(StatementRepeat::withoutGlobalScopes()->sole()->next_on->toDateString())->toBe('2027-03-28');
    Notification::assertNothingSent();
});

it('stops, keeping what was made', function () {
    $url = repeatOn(erpDraft($this->company, $this->owner, $this->client));
    $this->delete("{$url}/repeat")->assertRedirect();

    $this->travelTo('2027-02-28 09:00:00');
    $this->artisan('erp:repeat-statements');

    expect(statementsOf($this->company))->toHaveCount(1)->and(statementsOf($this->company)[0]->repeat_id)->toBeNull();
});

it('refuses quotes, billed hours and days gone by', function () {
    $quote = erpDraft($this->company, $this->owner, $this->client, 'quote');
    $hours = erpDraft($this->company, $this->owner, $this->client);
    $hours->lines()->withoutGlobalScopes()->update(['kind' => 'hours']);
    $slug = $this->company->slug;
    $data = ['frequency' => 'monthly', 'starts_on' => '2027-02-28'];

    $this->actingAs($this->owner);
    $this->put("/{$slug}/erp/documents/{$quote->id}/repeat", $data)->assertSessionHasErrors('document');
    $this->put("/{$slug}/erp/documents/{$hours->id}/repeat", $data)->assertSessionHasErrors('document');
    $draft = erpDraft($this->company, $this->owner, $this->client);
    $this->put("/{$slug}/erp/documents/{$draft->id}/repeat", ['frequency' => 'daily', 'starts_on' => '2027-01-31'])->assertSessionHasErrors(['frequency', 'starts_on']);
});

it('is only for those who sell', function () {
    $draft = erpDraft($this->company, $this->owner, $this->client);
    [$member] = memberOf($this->company, CompanyRole::Member);

    $this->actingAs($member)->put("/{$this->company->slug}/erp/documents/{$draft->id}/repeat", ['frequency' => 'monthly', 'starts_on' => '2027-02-28'])->assertForbidden();
});

it('is listed on the statements page and reachable by API', function () {
    $draft = erpDraft($this->company, $this->owner, $this->client);
    repeatOn($draft);

    $this->get("/{$this->company->slug}/erp/statements")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('repeats.0.document_id', $draft->id)->where('repeats.0.next_on', '2027-02-28'));

    Sanctum::actingAs($this->owner);
    $h = companyHeaders($this->company);
    $this->getJson('/api/v1/erp/statement-repeats', $h)->assertOk()->assertJsonPath('data.0.document_id', $draft->id);
    $this->putJson("/api/v1/erp/documents/{$draft->id}/repeat", ['frequency' => 'yearly', 'starts_on' => '2027-06-01'], $h)
        ->assertOk()->assertJsonPath('data.repeat.frequency', 'yearly')->assertJsonPath('data.repeat.next_on', '2027-06-01');
    $this->deleteJson("/api/v1/erp/documents/{$draft->id}/repeat", [], $h)->assertNoContent();
    $this->getJson('/api/v1/erp/statement-repeats', $h)->assertJsonCount(0, 'data');
});
