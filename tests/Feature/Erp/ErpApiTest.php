<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Erp\Models\BillRate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ErpHelpers.php';

/*
| The same ERP over the API, through the same actions.
*/

it('isn’t there while the ERP is off', function () {
    [$owner, $company] = memberOf();
    Sanctum::actingAs($owner);

    $this->getJson('/api/v1/erp/settings', companyHeaders($company))->assertNotFound();
});

it('runs a statement from hours to paid', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    $project = makeProject($company, $owner, ['client_id' => $client->id]);
    inCompany($company, fn () => BillRate::query()->create(['hourly_rate' => '100']));
    erpHours($project, $owner, '2026-10-05', 3);
    approveWeek($company, $owner, '2026-10-04');
    Sanctum::actingAs($owner);
    $h = companyHeaders($company);

    $this->getJson("/api/v1/erp/unbilled?client_id={$client->id}&to=2026-10-31", $h)->assertOk()->assertJsonPath('data.amount', '300.00');
    $id = $this->postJson('/api/v1/erp/statements/from-hours', ['client_id' => $client->id, 'to' => '2026-10-31'], $h)->assertCreated()->json('data.id');
    $this->postJson("/api/v1/erp/documents/{$id}/issue", [], $h)->assertOk()->assertJsonPath('data.number', 'ST-00001')->assertJsonPath('data.state', 'issued');
    $this->putJson("/api/v1/erp/documents/{$id}", ['title' => 'x'], $h)->assertUnprocessable();
    $this->postJson("/api/v1/erp/documents/{$id}/payments", ['amount' => 300, 'paid_on' => now()->toDateString(), 'method' => 'transfer'], $h)
        ->assertCreated()->assertJsonPath('data.state', 'paid')->assertJsonPath('data.balance', '0.00');
    $payment = $this->getJson("/api/v1/erp/documents/{$id}", $h)->json('data.payments.0.id');
    $this->deleteJson("/api/v1/erp/documents/{$id}/payments/{$payment}", [], $h)->assertNoContent();
    $this->getJson('/api/v1/erp/documents?type=statement', $h)->assertOk()->assertJsonPath('data.0.balance', '300.00');
    $this->get("/api/v1/erp/documents/{$id}/pdf", $h)->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->postJson("/api/v1/erp/documents/{$id}/send", ['email' => 'a@example.com'], $h)->assertNoContent();
    $this->postJson("/api/v1/erp/documents/{$id}/void", ['reason' => 'x'], $h)->assertOk()->assertJsonPath('data.state', 'void');
    $copy = $this->postJson("/api/v1/erp/documents/{$id}/copy", [], $h)->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/erp/documents/{$copy}", [], $h)->assertNoContent();
    $quote = $this->postJson('/api/v1/erp/documents', ['type' => 'quote', 'client_id' => $client->id, 'lines' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 5]]], $h)->assertCreated()->json('data.id');
    $this->putJson("/api/v1/erp/documents/{$quote}", ['discount_percent' => 50], $h)->assertOk()->assertJsonPath('data.total', '2.50');
});

it('keeps the settings, catalogue, rates and clients', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    Sanctum::actingAs($owner);
    $h = companyHeaders($company);

    $this->putJson('/api/v1/erp/settings', ['payment_days' => 45], $h)->assertOk()->assertJsonPath('data.payment_days', 45);
    $this->getJson('/api/v1/erp/settings', $h)->assertOk()->assertJsonPath('data.payment_days', 45);
    $this->getJson('/api/v1/erp/overview', $h)->assertOk()->assertJsonPath('data.outstanding', '0.00');
    $item = $this->postJson('/api/v1/erp/items', ['kind' => 'service', 'name' => 'Design', 'price' => 100], $h)->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/erp/items/{$item}", ['kind' => 'service', 'name' => 'Design', 'price' => 120], $h)->assertOk()->assertJsonPath('data.price', '120.00');
    $this->postJson("/api/v1/erp/items/{$item}/archive", [], $h)->assertOk()->assertJsonPath('data.archived', true);
    $this->getJson('/api/v1/erp/items', $h)->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("/api/v1/erp/items/{$item}", [], $h)->assertNoContent();

    $bill = $this->postJson('/api/v1/erp/bill-rates', ['target' => 'client', 'target_id' => $client->id, 'hourly_rate' => 90], $h)->assertSuccessful()->json('data.id');
    $cost = $this->postJson('/api/v1/erp/cost-rates', ['user_id' => $owner->id, 'hourly_cost' => 40, 'effective_from' => '2026-01-01'], $h)->assertOk()->json('data.id');
    $this->getJson('/api/v1/erp/rates', $h)->assertOk()->assertJsonPath('data.bill_rates.0.name', 'Acme')->assertJsonPath('data.cost_rates.0.hourly_cost', '40.00');
    $this->deleteJson("/api/v1/erp/bill-rates/{$bill}", [], $h)->assertNoContent();
    $this->deleteJson("/api/v1/erp/cost-rates/{$cost}", [], $h)->assertNoContent();

    $this->putJson("/api/v1/erp/clients/{$client->id}", ['payment_days' => 5], $h)->assertOk()->assertJsonPath('data.payment_days', 5);
    $this->getJson('/api/v1/erp/clients', $h)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/erp/profit', $h)->assertOk()->assertJsonPath('data.totals.profit', '0.00');
});

it('takes a receipt photo from the phone and decides on it', function () {
    Storage::fake(config('taskora.files.disk'));
    [$owner, $company] = erpCompany();
    [$member] = memberOf($company, CompanyRole::Member);
    $h = companyHeaders($company);
    $form = ['category' => 'meals', 'amount' => '30', 'spent_on' => now()->toDateString()];
    Sanctum::actingAs($member);

    $id = $this->post('/api/v1/erp/expenses', [...$form, 'receipt' => UploadedFile::fake()->image('photo.jpg')], $h)->assertCreated()->assertJsonPath('data.can.edit', true)->json('data.id');
    $this->putJson("/api/v1/erp/expenses/{$id}", [...$form, 'amount' => '35'], $h)->assertOk()->assertJsonPath('data.amount', '35.00');
    $this->getJson("/api/v1/erp/expenses/{$id}", $h)->assertOk()->assertJsonPath('data.receipt.name', 'photo.jpg')->assertJsonMissingPath('data.receipt.path');
    $this->get("/api/v1/erp/expenses/{$id}/receipt", $h)->assertOk();
    $this->postJson("/api/v1/erp/expenses/{$id}/approve", [], $h)->assertForbidden();
    $this->getJson('/api/v1/erp/documents?type=quote', $h)->assertForbidden();

    Sanctum::actingAs($owner);
    $this->getJson('/api/v1/erp/expenses?view=review', $h)->assertOk()->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/erp/expenses/{$id}/approve", [], $h)->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("/api/v1/erp/expenses/{$id}/reimburse", [], $h)->assertOk()->assertJsonPath('data.status', 'reimbursed');
    $this->postJson("/api/v1/erp/expenses/{$id}/reopen", [], $h)->assertOk()->assertJsonPath('data.status', 'submitted');
    $this->postJson("/api/v1/erp/expenses/{$id}/reject", ['note' => 'Blurry'], $h)->assertOk()->assertJsonPath('data.review_note', 'Blurry');
    Sanctum::actingAs($member);
    $this->deleteJson("/api/v1/erp/expenses/{$id}", [], $h)->assertNoContent();
});
