<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Erp\Actions\IssueDocument;
use App\Domain\Erp\Actions\ManageCatalog;
use App\Domain\Erp\Actions\ManagePurchase;
use App\Domain\Erp\Actions\ManageStock;
use App\Domain\Erp\Actions\VoidDocument;
use App\Domain\Erp\Models\CatalogItem;
use App\Domain\Erp\Models\Purchase;
use App\Domain\Erp\Models\StockMovement;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Queries\ProfitReport;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ErpHelpers.php';

beforeEach(function () {
    $this->travelTo('2027-03-10 09:00');
});

/**
 * @param  array<string, mixed>  $data
 */
function product(Company $company, string $name = 'Chair', array $data = []): CatalogItem
{
    return inCompany($company, fn () => app(ManageCatalog::class)->create($company, ['kind' => 'product', 'name' => $name, 'price' => '300', 'tracks_stock' => true, ...$data]));
}

function countStock(Company $company, User $user, CatalogItem $item, string $quantity, ?string $cost = null): int
{
    return inCompany($company, fn () => app(ManageStock::class)->count($company, $user, ['day' => '2027-03-01', 'lines' => [['item_id' => $item->id, 'quantity' => $quantity, 'unit_cost' => $cost]]]));
}

/**
 * An ordered purchase of the lines given, as [item, quantity, price].
 *
 * @param  list<array{0: CatalogItem, 1: string, 2: string}>  $lines
 * @param  array<string, mixed>  $data
 */
function ordered(Company $company, User $user, array $lines, array $data = []): Purchase
{
    return inCompany($company, function () use ($company, $user, $lines, $data) {
        $supplier = Supplier::query()->firstOrCreate(['name' => 'Wood Co'], ['company_id' => $company->id]);
        $manage = app(ManagePurchase::class);
        $purchase = $manage->create($company, $user, [
            'supplier_id' => $supplier->id,
            'lines' => array_map(fn (array $line) => ['item_id' => $line[0]->id, 'quantity' => $line[1], 'unit_price' => $line[2], 'tax_rate' => '15'], $lines),
            ...$data,
        ]);

        return $manage->order($company, $purchase, $user);
    });
}

/**
 * What an item has: quantity, value and average cost.
 *
 * @return array{0: string, 1: string, 2: string|null}
 */
function onHand(CatalogItem $item): array
{
    $item = CatalogItem::withoutGlobalScopes()->findOrFail($item->id);

    return [$item->on_hand, $item->stock_value, $item->unit_cost];
}

it('is off until the company turns it on, and only for whoever runs stock', function () {
    [$owner, $company] = erpCompany();
    $this->actingAs($owner)->get(route('erp.stock.index', $company))->assertNotFound();
    $this->put(route('erp.settings.update', $company), ['uses_stock' => true])->assertSessionHasNoErrors();
    $this->get(route('erp.stock.index', $company))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('erp/stock/index')->where('currentCompany.erp.stock', true));

    $member = joinCompany(User::factory()->create(), $company);
    $this->actingAs($member)->get(route('erp.stock.index', $company))->assertForbidden();
    $this->post(route('erp.suppliers.store', $company), ['name' => 'X'])->assertForbidden();

    $role = inCompany($company, fn () => CustomRole::query()->create(['name' => 'Store', 'permissions' => ['erp.stock']]));
    $company->memberships()->where('user_id', $member->id)->firstOrFail()->forceFill(['custom_role_id' => $role->id])->save();
    $this->get(route('erp.stock.index', $company))->assertOk();
    // Not the prices clients are given.
    $this->get(route('erp.items.index', $company))->assertForbidden();

    $admin = joinCompany(User::factory()->create(), $company, CompanyRole::Admin);
    $this->actingAs($admin)->get(route('erp.suppliers.index', $company))->assertOk();
});

it('starts from a count, then keeps the average cost', function () {
    [$owner, $company] = erpCompany(['uses_stock' => true, 'tax_registered' => true]);
    $chair = product($company);

    expect(fn () => countStock($company, $owner, $chair, '10'))->toThrow(ValidationException::class)
        ->and(countStock($company, $owner, $chair, '10', '100'))->toBe(1)
        ->and(onHand($chair))->toBe(['10.0000', '1000.00', '100.0000']);

    // 10 more at 200, and 100 of shipping: the tax comes back.
    $purchase = ordered($company, $owner, [[$chair, '10', '200']], ['extra_costs' => '100']);
    expect([$purchase->number, $purchase->subtotal, $purchase->tax_total, $purchase->total])->toBe(['PO-00001', '2000.00', '300.00', '2400.00']);

    $line = $purchase->lines()->withoutGlobalScopes()->firstOrFail();
    inCompany($company, fn () => app(ManagePurchase::class)->receive($purchase, $owner, ['day' => '2027-03-05', 'lines' => [['id' => $line->id, 'quantity' => '4']]]));
    expect(onHand($chair))->toBe(['14.0000', '1840.00', '131.4286']);

    // A count of the same quantity changes nothing.
    expect(countStock($company, $owner, $chair, '14'))->toBe(0)
        ->and(countStock($company, $owner, $chair, '7'))->toBe(1)
        ->and(onHand($chair))->toBe(['7.0000', '920.00', '131.4286'])
        ->and(countStock($company, $owner, $chair, '0'))->toBe(1)
        ->and(onHand($chair))->toBe(['0.0000', '0.00', '131.4286'])
        ->and(StockMovement::withoutGlobalScopes()->orderBy('id')->pluck('reason')->map->value->all())->toBe(['opening', 'received', 'counted', 'counted']);
});

it('counts the tax in the cost when the company doesn’t get it back', function () {
    [$owner, $company] = erpCompany(['uses_stock' => true]);
    [$chair, $desk] = [product($company), product($company, 'Desk')];
    // Shipping of 90 falls on them by value: 30 and 60.
    $purchase = ordered($company, $owner, [[$chair, '3', '100'], [$desk, '2', '300']], ['extra_costs' => '90']);
    $lines = $purchase->lines()->withoutGlobalScopes()->get();

    expect($lines->pluck('unit_cost')->all())->toBe(['125.000000', '375.000000']);
    inCompany($company, fn () => app(ManagePurchase::class)->receive($purchase, $owner, ['day' => '2027-03-05', 'lines' => $lines->map(fn ($line) => ['id' => $line->id, 'quantity' => $line->quantity])->all()]));

    expect(onHand($chair))->toBe(['3.0000', '375.00', '125.0000'])->and(onHand($desk))->toBe(['2.0000', '750.00', '375.0000'])
        // All that was paid is in stock.
        ->and(Purchase::withoutGlobalScopes()->firstOrFail())->status->value->toBe('received')->total->toBe('1125.00');
});

it('sells from stock on a statement, and puts it back when it’s cancelled', function () {
    [$owner, $company] = erpCompany(['uses_stock' => true, 'tax_registered' => true]);
    $chair = product($company);
    $loose = product($company, 'Bolt', ['tracks_stock' => false]);
    countStock($company, $owner, $chair, '5', '100');
    $client = erpClient($company);
    $lines = fn (string $n) => ['lines' => [
        ['item_id' => $chair->id, 'description' => 'Chair', 'quantity' => $n, 'unit_price' => '300'],
        ['item_id' => $loose->id, 'description' => 'Bolt', 'quantity' => 100, 'unit_price' => '1'],
    ]];

    // Never more than there is, and a quote takes nothing.
    $draft = erpDraft($company, $owner, $client, 'statement', $lines('6'));
    expect(fn () => inCompany($company, fn () => app(IssueDocument::class)->handle($company, $draft, $owner)))->toThrow(ValidationException::class, '«Chair»');
    erpIssued($company, $owner, $client, 'quote', $lines('6'));
    expect(onHand($chair)[0])->toBe('5.0000')->and($draft->refresh()->number)->toBeNull();

    $sold = erpIssued($company, $owner, $client, 'statement', $lines('2'));
    expect(onHand($chair))->toBe(['3.0000', '300.00', '100.0000']);

    $profit = fn () => inCompany($company, fn () => app(ProfitReport::class)->run('2027-03-01', '2027-03-31')['totals']);
    expect($profit())->revenue->toBe('700.00')->goods->toBe('200.00')->profit->toBe('500.00');

    // It comes back at what it cost then, whatever it costs now.
    inCompany($company, function () use ($company, $owner, $chair, $sold) {
        app(ManageStock::class)->count($company, $owner, ['day' => '2027-03-02', 'lines' => [['item_id' => $chair->id, 'quantity' => '4', 'unit_cost' => '500']]]);
        app(VoidDocument::class)->handle($sold, $owner, 'Wrong client');
    });
    expect(onHand($chair))->toBe(['6.0000', '1000.00', '166.6667'])
        // The one the count found is worth 500.
        ->and($profit())->goods->toBe('-500.00');
});

it('takes out what was used on a project as its cost', function () {
    [$owner, $company] = erpCompany(['uses_stock' => true]);
    $project = makeProject($company, $owner);
    $chair = product($company, data: ['low_at' => '4']);
    countStock($company, $owner, $chair, '5', '100');

    $this->actingAs($owner)->post(route('erp.stock.take-out', [$company, $chair]), ['reason' => 'used', 'quantity' => '9', 'day' => '2027-03-04'])->assertSessionHasErrors('quantity');
    $this->post(route('erp.stock.take-out', [$company, $chair]), ['reason' => 'sold', 'quantity' => '1', 'day' => '2027-03-04'])->assertSessionHasErrors('reason');
    $this->post(route('erp.stock.take-out', [$company, $chair]), ['reason' => 'used', 'quantity' => '1', 'day' => '2027-03-11'])->assertSessionHasErrors('day');
    $this->post(route('erp.stock.take-out', [$company, $chair]), ['reason' => 'used', 'quantity' => '1.5', 'day' => '2027-03-04', 'project_id' => $project->id])->assertSessionHasNoErrors();

    $row = inCompany($company, fn () => app(ProfitReport::class)->run('2027-03-01', '2027-03-31', [$project->id])['rows'][0]);
    expect($row)->goods->toBe('150.00')->cost->toBe('150.00');
    $this->get(route('erp.stock.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('stock.low', 1)->where('stock.value', '350.00')->where('stock.items.0.low', true));
    $this->get(route('erp.stock.movements', [$company, 'item_id' => $chair->id]))->assertInertia(fn (AssertableInertia $page) => $page->has('movements.data', 2)->where('movements.data.0.project.name', $project->name));
    $this->get(route('erp.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('overview.stock.low', 1));
});

it('takes a purchase from a draft to paid', function () {
    [$owner, $company] = erpCompany(['uses_stock' => true, 'tax_registered' => true]);
    [$chair, $desk] = [product($company), product($company, 'Desk')];
    $this->actingAs($owner)->post(route('erp.suppliers.store', $company), ['name' => 'Wood Co', 'email' => 'sales@wood.test'])->assertSessionHasNoErrors();
    $supplier = Supplier::withoutGlobalScopes()->firstOrFail();
    $form = fn (string $n) => ['supplier_id' => $supplier->id, 'expected_on' => '2027-03-08', 'lines' => [
        ['item_id' => $chair->id, 'quantity' => $n, 'unit_price' => '100', 'tax_rate' => '15'],
        ['item_id' => $desk->id, 'quantity' => '2', 'unit_price' => '50', 'tax_rate' => '0'],
    ]];

    $this->post(route('erp.purchases.store', $company), $form('0'))->assertSessionHasErrors('lines.0.quantity');
    $this->post(route('erp.purchases.store', $company), $form('5'))->assertSessionHasNoErrors();
    $one = Purchase::withoutGlobalScopes()->firstOrFail();
    $this->get(route('erp.purchases.edit', [$company, $one]))->assertOk();
    $this->put(route('erp.purchases.update', [$company, $one]), $form('10'))->assertSessionHasNoErrors();
    $this->post(route('erp.purchases.payments.store', [$company, $one]), ['amount' => '10', 'paid_on' => '2027-03-05', 'method' => 'cash'])->assertSessionHasErrors('amount');
    $this->post(route('erp.purchases.order', [$company, $one]))->assertSessionHasNoErrors();
    $this->put(route('erp.purchases.update', [$company, $one]), $form('1'))->assertSessionHasErrors('purchase');
    // Back to a draft and ordered again, it keeps its number.
    $this->post(route('erp.purchases.reopen', [$company, $one]))->assertSessionHasNoErrors();
    $this->delete(route('erp.purchases.destroy', [$company, $one]))->assertSessionHasErrors('purchase');
    $this->post(route('erp.purchases.order', [$company, $one]))->assertSessionHasNoErrors();
    expect($one->refresh())->number->toBe('PO-00001')->total->toBe('1250.00');
    $this->get(route('erp.purchases.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('purchases.data.0.late', true)->where('purchases.data.0.balance', '1250.00'));

    [$chairs, $desks] = $one->lines()->withoutGlobalScopes()->get()->all();
    $goods = fn (string $a, string $b) => ['day' => '2027-03-09', 'lines' => [['id' => $chairs->id, 'quantity' => $a], ['id' => $desks->id, 'quantity' => $b]]];
    $this->post(route('erp.purchases.close', [$company, $one]))->assertSessionHasErrors('purchase');
    $this->post(route('erp.purchases.receive', [$company, $one]), $goods('0', '0'))->assertSessionHasErrors('lines');
    $this->post(route('erp.purchases.receive', [$company, $one]), $goods('11', '0'))->assertSessionHasErrors('lines.0.quantity');
    $this->post(route('erp.purchases.receive', [$company, $one]), $goods('8', '2'))->assertSessionHasNoErrors();
    $this->post(route('erp.purchases.cancel', [$company, $one]))->assertSessionHasErrors('purchase');

    // Two came broken and go back, and the last two never come.
    $this->post(route('erp.purchases.send-back', [$company, $one]), $goods('9', '0'))->assertSessionHasErrors('lines.0.quantity');
    $this->post(route('erp.purchases.send-back', [$company, $one]), $goods('2', '0'))->assertSessionHasNoErrors();
    expect($one->refresh())->status->value->toBe('ordered')->total->toBe('1020.00');
    $this->post(route('erp.purchases.close', [$company, $one]))->assertSessionHasNoErrors();
    expect($one->refresh())->status->value->toBe('received')->total->toBe('790.00')
        ->and(onHand($chair))->toBe(['6.0000', '600.00', '100.0000']);

    $this->post(route('erp.purchases.payments.store', [$company, $one]), ['amount' => '791', 'paid_on' => '2027-03-09', 'method' => 'cash'])->assertSessionHasErrors('amount');
    $this->post(route('erp.purchases.payments.store', [$company, $one]), ['amount' => '700', 'paid_on' => '2027-03-09', 'method' => 'transfer', 'reference' => 'T1'])->assertSessionHasNoErrors();
    $this->get(route('erp.suppliers.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('suppliers.0.total', '790.00')->where('suppliers.0.balance', '90.00'));
    $this->get(route('erp.purchases.show', [$company, $one]))->assertInertia(fn (AssertableInertia $page) => $page->has('purchase.movements', 3)->has('purchase.payments', 1));
    $this->get(route('erp.purchases.pdf', [$company, $one]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $payment = $one->payments()->withoutGlobalScopes()->firstOrFail();
    $this->delete(route('erp.purchases.payments.destroy', [$company, $one, $payment]))->assertSessionHasNoErrors();
    expect($one->refresh()->paid_total)->toBe('0.00');

    $this->delete(route('erp.suppliers.destroy', [$company, $supplier]))->assertSessionHasErrors('supplier');
    $this->post(route('erp.suppliers.archive', [$company, $supplier]))->assertSessionHasNoErrors();
    $this->post(route('erp.purchases.store', $company), $form('1'))->assertSessionHasErrors('supplier_id');
});

it('keeps products that have a history, and closed periods', function () {
    [$owner, $company] = erpCompany(['uses_stock' => true]);
    $chair = product($company);
    countStock($company, $owner, $chair, '5', '100');
    $this->actingAs($owner)->delete(route('erp.items.destroy', [$company, $chair]))->assertSessionHasErrors('item');
    $form = ['kind' => 'product', 'name' => 'Chair', 'price' => '300'];
    $this->patch(route('erp.items.update', [$company, $chair]), [...$form, 'tracks_stock' => false])->assertSessionHasErrors('tracks_stock');
    $this->patch(route('erp.items.update', [$company, $chair]), [...$form, 'kind' => 'service'])->assertSessionHasErrors('tracks_stock');

    $purchase = ordered($company, $owner, [[$chair, '1', '100']]);
    $this->put(route('erp.settings.update', $company), ['locked_until' => '2027-03-05'])->assertSessionHasNoErrors();
    $line = $purchase->lines()->withoutGlobalScopes()->firstOrFail();
    $this->post(route('erp.purchases.receive', [$company, $purchase]), ['day' => '2027-03-05', 'lines' => [['id' => $line->id, 'quantity' => '1']]])->assertSessionHasErrors('day');
    $this->post(route('erp.stock.count', $company), ['day' => '2027-03-05', 'lines' => [['item_id' => $chair->id, 'quantity' => '1']]])->assertSessionHasErrors('day');
    $this->post(route('erp.stock.count', $company), ['day' => '2027-03-06', 'lines' => [['item_id' => $chair->id, 'quantity' => '1']]])->assertSessionHasNoErrors();
});

it('answers the same through the API', function () {
    [$owner, $company] = erpCompany(['uses_stock' => true]);
    $chair = product($company);
    $headers = companyHeaders($company);
    Sanctum::actingAs($owner);

    $supplier = $this->postJson('/api/v1/erp/suppliers', ['name' => 'Wood Co'], $headers)->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/erp/suppliers/{$supplier}", ['name' => 'Wood Company'], $headers)->assertOk()->assertJsonPath('data.name', 'Wood Company');
    $form = ['supplier_id' => $supplier, 'lines' => [['item_id' => $chair->id, 'quantity' => '4', 'unit_price' => '25']]];
    $id = $this->postJson('/api/v1/erp/purchases', $form, $headers)->assertCreated()->json('data.id');
    $this->putJson("/api/v1/erp/purchases/{$id}", $form, $headers)->assertOk();
    $line = $this->postJson("/api/v1/erp/purchases/{$id}/order", [], $headers)->assertOk()->assertJsonPath('data.status', 'ordered')->json('data.lines.0.id');
    $goods = ['day' => '2027-03-09', 'lines' => [['id' => $line, 'quantity' => '4']]];
    $this->postJson("/api/v1/erp/purchases/{$id}/receive", $goods, $headers)->assertOk()->assertJsonPath('data.status', 'received');
    $this->postJson("/api/v1/erp/purchases/{$id}/payments", ['amount' => '40', 'paid_on' => '2027-03-09', 'method' => 'cash'], $headers)->assertOk()->assertJsonPath('data.balance', '60.00');
    $this->getJson('/api/v1/erp/stock', $headers)->assertOk()->assertJsonPath('data.value', '100.00');
    $this->postJson("/api/v1/erp/stock/{$chair->id}/take-out", ['reason' => 'damaged', 'quantity' => '1', 'day' => '2027-03-09'], $headers)->assertOk()->assertJsonPath('data.on_hand', '3.0000');
    $this->postJson('/api/v1/erp/stock/count', ['day' => '2027-03-09', 'lines' => [['item_id' => $chair->id, 'quantity' => '5']]], $headers)->assertOk()->assertJsonPath('data.value', '125.00');
    $this->getJson('/api/v1/erp/stock/movements', $headers)->assertOk()->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/erp/purchases?status=received', $headers)->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/erp/suppliers', $headers)->assertOk()->assertJsonPath('data.0.balance', '60.00');
    $this->get("/api/v1/erp/purchases/{$id}/pdf", $headers)->assertOk();
});
