<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Erp\Actions\ManageCatalog;
use App\Domain\Erp\Actions\ManagePurchase;
use App\Domain\Erp\Actions\ManageStock;
use App\Domain\Erp\Actions\RemindClients;
use App\Domain\Erp\Actions\VoidDocument;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\ErpDocument;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Expense;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Models\Supplier;
use App\Domain\Erp\Notifications\ClientOwes;
use App\Domain\Erp\Queries\ClientAccount;
use App\Domain\Erp\Queries\Journal;
use App\Domain\Erp\Support\Money;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ErpHelpers.php';

/*
| What each client owes and hears about it, and the entries the company's
| accountant takes away.
*/

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2027-03-20 09:00');
});

/**
 * A statement of $amount and tax, as a client got it.
 *
 * @param  array<string, mixed>  $data
 */
function billed(Company $company, User $user, $client, string $amount, string $day, string $due, array $data = []): ErpDocument
{
    return erpIssued($company, $user, $client, 'statement', [
        'issued_on' => $day, 'due_on' => $due,
        'lines' => [['description' => 'Work', 'quantity' => 1, 'unit_price' => $amount]], ...$data,
    ]);
}

/**
 * Each account's balance over a period, after checking that every entry
 * adds up.
 *
 * @return array<string, string>
 */
function balances(Company $company, string $from = '2027-01-01', string $to = '2027-12-31', bool $people = true): array
{
    return inCompany($company, function () use ($from, $to, $people) {
        $journal = app(Journal::class);
        $entries = $journal->entries($from, $to, $people);

        foreach ($entries as $entry) {
            expect(Money::sum(array_column($entry['lines'], 'amount')))->toBe('0.00', $entry['kind'].' '.$entry['reference']);
        }

        return array_column($journal->totals($entries), 'balance', 'account');
    });
}

it('runs a client’s account over a period', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    $old = billed($company, $owner, $client, '1000', '2026-12-01', '2026-12-10');
    billed($company, $owner, $client, '500', '2027-02-01', '2027-03-01');
    billed($company, $owner, $client, '200', '2027-03-15', '2027-04-15');
    $gone = billed($company, $owner, $client, '900', '2027-03-15', '2027-04-15');
    billed($company, $owner, erpClient($company, 'Other'), '7000', '2027-02-01', '2027-03-01');
    inCompany($company, fn () => app(VoidDocument::class)->handle($gone, $owner, 'Mistake'));
    $this->actingAs($owner);
    $this->post(route('erp.documents.payments.store', [$company, $old]), ['amount' => '300', 'paid_on' => '2026-12-20', 'method' => 'cash'])->assertSessionHasNoErrors();
    $this->post(route('erp.documents.payments.store', [$company, $old]), ['amount' => '100', 'paid_on' => '2027-02-01', 'method' => 'transfer'])->assertSessionHasNoErrors();

    $this->get(route('erp.clients.show', [$company, $client]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('erp/clients/show')
        ->where('filters', ['from' => '2027-01-01', 'to' => '2027-03-20'])
        ->where('account.opening', '700.00')
        ->where('account.billed', '700.00')
        ->where('account.paid', '100.00')
        ->where('account.closing', '1300.00')
        ->where('account.rows.0.billed', '500.00')
        ->where('account.rows.1.paid', '100.00')
        ->where('account.rows.1.balance', '1100.00')
        ->where('account.ages', ['not_due' => '200.00', '1_30' => '500.00', '31_60' => '0.00', '61_90' => '0.00', 'over_90' => '600.00'])
        ->where('account.late', '1100.00'));
    expect($this->get(route('erp.clients.pdf', [$company, $client]))->assertOk()->getContent())->toStartWith('%PDF');

    $member = joinCompany(User::factory()->create(), $company);
    $this->actingAs($member)->get(route('erp.clients.show', [$company, $client]))->assertForbidden();
    $this->post(route('erp.clients.remind', [$company, $client]))->assertForbidden();
});

it('reminds a client by hand, once a day', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company);
    $this->actingAs($owner);
    $remind = fn () => $this->post(route('erp.clients.remind', [$company, $client]));

    $remind()->assertSessionHasErrors('client');
    billed($company, $owner, $client, '500', '2027-02-01', '2027-03-01');
    billed($company, $owner, $client, '100', '2027-03-01', '2027-04-30');
    // No email to send it to.
    $remind()->assertSessionHasErrors('client');
    inCompany($company, fn () => $client->update(['contact_email' => 'pay@acme.test']));
    $remind()->assertSessionHasNoErrors();
    Notification::assertSentOnDemand(ClientOwes::class, fn (ClientOwes $mail, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'pay@acme.test'
        && $mail->total === '500.00 SAR' && count($mail->statements) === 1 && $mail->replyTo === $owner->email
        && str_contains((string) $mail->toMail($to)->render(), $mail->statements[0]['link']));
    $remind()->assertSessionHasErrors('client');
    Notification::assertSentOnDemandTimes(ClientOwes::class, 1);
    expect(AuditLog::withoutGlobalScopes()->where('action', 'erp.client_reminded')->count())->toBe(1);
});

it('reminds on its own only where it’s turned on, three times at most', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company, 'Acme', ['contact_email' => 'pay@acme.test']);
    billed($company, $owner, $client, '500', '2027-03-01', '2027-03-19');
    $run = fn () => app(RemindClients::class)->handle();

    $this->travelTo('2027-03-25 09:00');
    expect($run())->toBe(0);
    $this->actingAs($owner)->put(route('erp.settings.update', $company), ['remind_clients' => true])->assertSessionHasNoErrors();

    $this->travelTo('2027-03-21 09:00');
    expect($run())->toBe(0);
    $days = [];

    for ($day = 22; $day < 90; $day++) {
        $this->travelTo(now()->setDate(2027, 3, 1)->addDays($day - 1));

        if ($run() === 1) {
            $days[] = now()->toDateString();
        }
    }

    // 3, 14 and 30 days late.
    expect($days)->toBe(['2027-03-22', '2027-04-02', '2027-04-18']);
});

it('writes sales, payments and expenses as entries that add up', function () {
    [$owner, $company] = erpCompany(['tax_registered' => true, 'tax_rate' => '15']);
    $client = erpClient($company);
    $statement = billed($company, $owner, $client, '1000', '2027-03-01', '2027-03-31');
    $gone = billed($company, $owner, $client, '400', '2027-03-02', '2027-03-31');
    inCompany($company, fn () => app(VoidDocument::class)->handle($gone, $owner, 'Mistake'));
    $this->actingAs($owner)->post(route('erp.documents.payments.store', [$company, $statement]), ['amount' => '150', 'paid_on' => '2027-03-05', 'method' => 'cash'])->assertSessionHasNoErrors();
    inCompany($company, function () use ($owner) {
        $spend = fn (array $data) => Expense::query()->create(['user_id' => $owner->id, 'currency' => 'SAR', 'category' => 'travel', 'amount' => '115', 'tax_amount' => '15', 'spent_on' => '2027-03-03', 'reimbursable' => true, 'status' => 'approved', ...$data]);
        $spend([])->forceFill(['status' => 'reimbursed', 'reimbursed_at' => '2027-03-10 08:00'])->save();
        $spend(['category' => 'software', 'reimbursable' => false, 'tax_amount' => '0']);
        $spend(['status' => 'submitted']);
    });

    expect(balances($company))->toBe([
        'cash' => '150.00', 'bank' => '-230.00', 'receivables' => '1000.00', 'input_tax' => '15.00', 'staff_expenses' => '0.00', 'output_tax' => '-150.00',
        'sales' => '-1000.00', 'expense_travel' => '100.00', 'expense_software' => '115.00',
    ])->and(balances($company, '2027-03-05', '2027-03-05'))->toBe(['cash' => '150.00', 'receivables' => '-150.00']);
});

it('keeps stock and what suppliers are owed in step with the purchases', function (bool $registered) {
    [$owner, $company] = erpCompany(['uses_stock' => true, 'tax_registered' => $registered]);
    $client = erpClient($company);

    [$chair, $purchase] = inCompany($company, function () use ($company, $owner) {
        $item = app(ManageCatalog::class)->create($company, ['kind' => 'product', 'name' => 'Chair', 'price' => '300', 'tracks_stock' => true]);
        app(ManageStock::class)->count($company, $owner, ['day' => '2027-03-01', 'lines' => [['item_id' => $item->id, 'quantity' => '10', 'unit_cost' => '100']]]);
        $manage = app(ManagePurchase::class);
        $purchase = $manage->create($company, $owner, [
            'supplier_id' => Supplier::query()->create(['company_id' => $company->id, 'name' => 'Wood Co'])->id, 'extra_costs' => '100',
            'ordered_on' => '2027-03-01', 'lines' => [['item_id' => $item->id, 'quantity' => '10', 'unit_price' => '200', 'tax_rate' => '15']],
        ]);
        $manage->order($company, $purchase, $owner);
        $line = $purchase->lines()->firstOrFail()->id;
        $manage->receive($purchase, $owner, ['day' => '2027-03-02', 'lines' => [['id' => $line, 'quantity' => '4']]]);
        $manage->receive($purchase, $owner, ['day' => '2027-03-03', 'lines' => [['id' => $line, 'quantity' => '6']]]);
        $manage->sendBack($purchase, $owner, ['day' => '2027-03-04', 'lines' => [['id' => $line, 'quantity' => '1']]]);
        $manage->pay($purchase, $owner, ['amount' => '500', 'paid_on' => '2027-03-04', 'method' => 'transfer']);

        return [$item, $purchase->refresh()];
    });
    billed($company, $owner, $client, '0', '2027-03-06', '2027-03-31', ['lines' => [['item_id' => $chair->id, 'description' => 'Chair', 'quantity' => 2, 'unit_price' => '300']]]);
    inCompany($company, fn () => app(ManageStock::class)->takeOut($chair->refresh(), $owner, ['reason' => 'damaged', 'day' => '2027-03-07', 'quantity' => '1']));

    $found = balances($company);
    expect($found['inventory'])->toBe(inCompany($company, fn () => $chair->refresh()->stock_value))
        ->and($found['suppliers'])->toBe(Money::minus($purchase->paid_total, $purchase->total))
        // The share of shipping on the one sent back.
        ->and($found['shipping'])->toBe('10.00')
        ->and($found['opening'])->toBe('-1000.00')
        ->and($found['input_tax'] ?? null)->toBe($registered ? '270.00' : null)
        ->and((float) $found['cost_of_goods'])->toBeGreaterThan(0)
        ->and((float) $found['stock_losses'])->toBeGreaterThan(0);
})->with(['registered for tax' => true, 'not registered' => false]);

it('shows salaries and advances only to someone who sees salaries', function () {
    [$owner, $company] = erpCompany();
    inCompany($company, function () use ($company, $owner) {
        Advance::query()->create(['user_id' => $owner->id, 'currency' => 'SAR', 'amount' => '600', 'installments' => 2, 'first_due_on' => '2027-02-28', 'status' => 'paid'])
            ->forceFill(['paid_on' => '2027-02-03', 'method' => 'cash'])->save();
        $payroll = Payroll::query()->create(['month' => '2027-02-01', 'status' => 'paid', 'currency' => 'SAR']);
        $payroll->forceFill(['gross' => '5200', 'deductions' => '1000', 'net' => '4200', 'employer' => '550', 'paid_on' => '2027-03-01', 'method' => 'transfer'])->save();
        $slip = $payroll->payslips()->create(['company_id' => $company->id, 'user_id' => $owner->id, 'person_name' => 'Sara']);

        foreach (['basic' => '5000', 'overtime' => '200', 'absence' => '200', 'insurance' => '500', 'advance' => '300', 'employer_insurance' => '550'] as $kind => $amount) {
            $slip->lines()->create(['company_id' => $company->id, 'kind' => $kind, 'amount' => $amount]);
        }
    });

    expect(balances($company, '2027-02-01', '2027-02-28'))->toBe([
        'cash' => '-600.00', 'advances' => '300.00', 'salaries_payable' => '-4200.00', 'insurance_payable' => '-1050.00', 'salaries' => '5000.00', 'employer_insurance' => '550.00',
    ])->and(balances($company)['salaries_payable'])->toBe('0.00')
        ->and(balances($company, people: false))->toBe([]);

    $role = inCompany($company, fn () => CustomRole::query()->create(['name' => 'Books', 'permissions' => ['erp.finance']]));
    $books = joinCompany(User::factory()->create(), $company);
    $company->memberships()->where('user_id', $books->id)->firstOrFail()->forceFill(['custom_role_id' => $role->id])->save();
    $year = ['from' => '2027-01-01', 'to' => '2027-03-20'];

    $this->actingAs($owner)->get(route('erp.journal.index', [$company, ...$year]))->assertInertia(fn (AssertableInertia $page) => $page->where('withSalaries', true)->where('count', 3));
    $this->actingAs($books)->get(route('erp.journal.index', [$company, ...$year]))->assertInertia(fn (AssertableInertia $page) => $page->where('withSalaries', false)->where('count', 0));
    expect($this->get(route('erp.journal.export', [$company, ...$year]))->assertOk()->streamedContent())->not->toContain('4200');

    $admin = joinCompany(User::factory()->create(), $company, CompanyRole::Admin);
    $this->actingAs($admin)->get(route('erp.journal.index', $company))->assertForbidden();
});

it('writes what someone who left is owed, less their advance', function () {
    [$owner, $company] = erpCompany();
    inCompany($company, function () use ($company, $owner) {
        $contract = Contract::query()->forceCreate(['company_id' => $company->id, 'user_id' => $owner->id, 'person_name' => 'Sara', 'kind' => 'open', 'starts_on' => '2025-01-01', 'currency' => 'SAR', 'basic' => '6000']);
        Settlement::query()->create([
            'contract_id' => $contract->id, 'user_id' => $owner->id, 'person_name' => 'Sara', 'status' => 'paid', 'currency' => 'SAR', 'reason' => 'resigned',
            'service_from' => '2025-01-01', 'left_on' => '2027-02-28', 'excluded_days' => 0, 'leave_days' => '0',
        ])->forceFill(['award' => '5000', 'advances' => '1000', 'total' => '4000', 'approved_at' => '2027-03-01 22:30', 'paid_on' => '2027-03-05', 'method' => 'transfer'])->save();
        $company->forceFill(['timezone' => 'Asia/Riyadh'])->save();
    });

    // Approved at 22:30 UTC, which was already the 2nd in Riyadh.
    expect(balances($company->refresh(), '2027-03-02', '2027-03-02'))->toBe(['advances' => '-1000.00', 'salaries_payable' => '-4000.00', 'end_of_service' => '5000.00'])
        ->and(balances($company))->toBe(['bank' => '-4000.00', 'advances' => '-1000.00', 'salaries_payable' => '0.00', 'end_of_service' => '5000.00']);
});

it('exports the entries under the accountant’s own numbers, and in the API', function () {
    [$owner, $company] = erpCompany();
    $client = erpClient($company, '=HYPERLINK("x")', ['contact_email' => 'pay@acme.test']);
    billed($company, $owner, $client, '1000', '2027-03-01', '2027-03-10');
    $this->actingAs($owner);
    $this->put(route('erp.settings.update', $company), ['account_codes' => ['nope' => '1']])->assertSessionHasErrors('account_codes');
    $this->put(route('erp.settings.update', $company), ['account_codes' => ['sales' => '4-100', 'cash' => null]])->assertSessionHasNoErrors();

    $lines = explode("\n", trim($this->get(route('erp.journal.export', $company))->streamedContent()));
    expect($lines)->toHaveCount(3)
        ->and($lines[1])->toContain('ST-00001', '1100', "'=HYPERLINK", '1000.00,0.00,SAR')
        ->and($lines[2])->toContain('4-100', '0.00,1000.00,SAR');

    // Whoever isn't trusted with the books can't renumber them.
    $admin = joinCompany(User::factory()->create(), $company, CompanyRole::Admin);
    $this->actingAs($admin)->put(route('erp.settings.update', $company), ['account_codes' => ['sales' => '9']]);
    expect(inCompany($company, fn () => ErpSettings::query()->firstOrFail()->account_codes['sales']))->toBe('4-100');

    Sanctum::actingAs($owner, ['*']);
    $headers = ['X-Company' => $company->slug];
    $this->getJson('/api/v1/erp/journal', $headers)->assertOk()->assertJsonPath('data.entries.0.reference', 'ST-00001')->assertJsonPath('data.accounts.1.code', '4-100');
    $this->getJson("/api/v1/erp/clients/{$client->id}/account", $headers)->assertOk()->assertJsonPath('data.closing', '1000.00');
    $this->postJson("/api/v1/erp/clients/{$client->id}/remind", [], $headers)->assertNoContent();

    [, $other] = erpCompany();
    $this->getJson("/api/v1/erp/clients/{$client->id}/account", ['X-Company' => $other->slug])->assertNotFound();
    expect(inCompany($company, fn () => app(ClientAccount::class)->late($client)->firstOrFail()->reminders))->toBe(1);
});
