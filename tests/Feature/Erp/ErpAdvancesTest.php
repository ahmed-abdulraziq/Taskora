<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Erp\Actions\ManageAdvance;
use App\Domain\Erp\Enums\AdvanceStatus;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Notifications\PeopleRequestReviewed;
use App\Domain\Erp\Notifications\PeopleRequestSent;
use App\Domain\Identity\Actions\ExportPersonalData;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ErpHelpers.php';

/*
| Advances: from a request to being paid back, and that nobody but its
| person and whoever runs people sees one. Then the API of all three.
*/

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-02-10 09:00'));
});

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function advanceForm(array $data = []): array
{
    return ['amount' => '1000', 'installments' => 3, 'first_month' => '2027-03', 'reason' => 'ظرف عائلي', ...$data];
}

it('goes from a request to being paid back in full', function () {
    [$owner, $company] = erpCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $this->actingAs($person)->post(route('erp.advances.store', $company), advanceForm(['amount' => '1500']))->assertSessionHasNoErrors();
    $advance = Advance::query()->firstOrFail();
    Notification::assertSentTo($owner, PeopleRequestSent::class, fn (PeopleRequestSent $n) => ! str_contains((string) $n->toMail($owner)->render(), 'ظرف عائلي'));

    // Approved for less than was asked.
    $this->actingAs($owner);
    $this->post(route('erp.advances.approve', [$company, $advance]), advanceForm(['amount' => '2000']))->assertSessionHasErrors('amount');
    $this->post(route('erp.advances.approve', [$company, $advance]), advanceForm())->assertSessionHasNoErrors();
    $this->post(route('erp.advances.repayments.store', [$company, $advance]), ['amount' => '10', 'repaid_on' => '2027-02-10', 'method' => 'cash'])->assertSessionHasErrors('advance');
    $this->post(route('erp.advances.pay', [$company, $advance]), ['paid_on' => '2027-02-10', 'method' => 'transfer', 'reference' => 'TR-1'])->assertSessionHasNoErrors();
    Notification::assertSentTo($person, PeopleRequestReviewed::class, fn (PeopleRequestReviewed $n) => $n->outcome === 'paid' && str_contains((string) $n->toMail($person)->render(), '1,000'));
    // The money is out, so it can't be cancelled.
    $this->post(route('erp.advances.cancel', [$company, $advance]))->assertSessionHasErrors('advance');

    $repay = fn (string $amount, string $day = '2027-02-10') => $this->post(route('erp.advances.repayments.store', [$company, $advance]), ['amount' => $amount, 'repaid_on' => $day, 'method' => 'salary']);
    $repay('100', '2027-02-09')->assertSessionHasErrors('repaid_on');
    $repay('1000.01')->assertSessionHasErrors('amount');
    $repay('400')->assertSessionHasNoErrors();
    expect(ManageAdvance::schedule($advance->refresh()))->toBe([
        ['month' => '2027-03', 'amount' => '333.33', 'repaid' => '333.33'],
        ['month' => '2027-04', 'amount' => '333.33', 'repaid' => '66.67'],
        ['month' => '2027-05', 'amount' => '333.34', 'repaid' => '0.00'],
    ]);
    $this->actingAs($person)->get(route('erp.advances.index', $company))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('erp/advances')->where('outstanding', '600.00')->where('advances.data.0.balance', '600.00')->where('advances.data.0.can.repay', false));

    $this->actingAs($owner);
    $repay('600')->assertSessionHasNoErrors();
    expect($advance->refresh()->status)->toBe(AdvanceStatus::Settled);
    $repay('1')->assertSessionHasErrors('advance');
    $last = $advance->repayments()->where('amount', 600)->firstOrFail();
    $this->delete(route('erp.advances.repayments.destroy', [$company, $advance, $last]))->assertSessionHasNoErrors();
    expect($advance->refresh())->status->toBe(AdvanceStatus::Paid)->repaid_total->toBe('400.00')
        ->and(AuditLog::query()->orderBy('id')->pluck('action')->all())->toBe(['erp.enabled', 'erp.advance_approved', 'erp.advance_paid', 'erp.advance_repaid', 'erp.advance_repaid', 'erp.advance_repayment_removed']);
    $this->get(route('audit.index', $company))->assertOk();
});

it('stays between its person and whoever runs people', function () {
    [$owner, $company] = erpCompany();
    [$manager] = memberOf($company, CompanyRole::Manager);
    [$person] = memberOf($company, CompanyRole::Member);
    [$admin] = memberOf($company, CompanyRole::Admin);
    DB::table('company_user')->where('company_id', $company->id)->where('user_id', $person->id)->update(['manager_id' => $manager->id]);
    $this->actingAs($person)->post(route('erp.advances.store', $company), advanceForm());
    $advance = Advance::query()->firstOrFail();
    Notification::assertNotSentTo($manager, PeopleRequestSent::class);
    Notification::assertSentTo([$owner, $admin], PeopleRequestSent::class);

    // Not even their manager.
    $this->actingAs($manager)->get(route('erp.advances.index', [$company, 'view' => 'all']))->assertInertia(fn (AssertableInertia $page) => $page->has('advances.data', 0)->where('runs', false)->where('outstanding', '0.00'));
    foreach (['approve', 'reject', 'cancel', 'pay'] as $action) {
        $this->post(route('erp.advances.'.$action, [$company, $advance]), ['note' => 'x', ...advanceForm()])->assertForbidden();
    }

    // Nobody but an Owner decides on their own.
    $this->actingAs($admin)->post(route('erp.advances.store', $company), advanceForm());
    $own = Advance::query()->latest('id')->firstOrFail();
    $this->post(route('erp.advances.approve', [$company, $own]), advanceForm())->assertForbidden();
    $this->get(route('erp.advances.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('waiting', 1)->where('filters.view', 'review')->where('advances.data.0.id', $advance->id));
    $this->post(route('erp.advances.reject', [$company, $advance]), ['note' => 'الشهر القادم'])->assertSessionHasNoErrors();
    expect($advance->refresh())->status->toBe(AdvanceStatus::Rejected)->review_note->toBe('الشهر القادم');
    $this->post(route('erp.advances.cancel', [$company, $own]))->assertSessionHasNoErrors();
    $this->actingAs($owner)->get(route('erp.advances.index', [$company, 'view' => 'all', 'status' => 'cancelled']))->assertInertia(fn (AssertableInertia $page) => $page->has('advances.data', 1));
});

it('checks the amounts and respects the closed period', function () {
    [$owner, $company] = erpCompany(['locked_until' => '2027-01-31']);
    $this->actingAs($owner);

    foreach ([['amount' => '0'], ['installments' => 40], ['first_month' => '2026-05'], ['first_month' => 'soon']] as $bad) {
        $this->post(route('erp.advances.store', $company), advanceForm($bad))->assertSessionHasErrors(array_keys($bad));
    }

    $this->post(route('erp.advances.store', $company), advanceForm());
    $advance = Advance::query()->firstOrFail();
    $this->post(route('erp.advances.approve', [$company, $advance]), advanceForm())->assertSessionHasNoErrors();
    $this->post(route('erp.advances.pay', [$company, $advance]), ['paid_on' => '2027-01-20', 'method' => 'cash'])->assertSessionHasErrors('paid_on');
    $this->post(route('erp.advances.pay', [$company, $advance]), ['paid_on' => '2027-02-01', 'method' => 'cash'])->assertSessionHasNoErrors();
    $this->post(route('erp.advances.repayments.store', [$company, $advance]), ['amount' => '10', 'repaid_on' => '2027-02-02', 'method' => 'cash'])->assertSessionHasNoErrors();
    inCompany($company, fn () => ErpSettings::query()->firstOrFail()->update(['locked_until' => '2027-02-05']));
    $this->delete(route('erp.advances.repayments.destroy', [$company, $advance, $advance->repayments()->firstOrFail()]))->assertSessionHasErrors('advance');
    // The currency can't change under it either.
    $this->put(route('erp.settings.update', $company), ['currency' => 'EGP'])->assertSessionHasErrors('currency');
});

it('puts a person’s own records in their data export', function () {
    [, $company] = erpCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $this->actingAs($person)->post(route('erp.advances.store', $company), advanceForm());
    $type = (int) DB::table('erp_leave_types')->where('company_id', $company->id)->value('id');
    $this->post(route('erp.leave.store', $company), ['leave_type_id' => $type, 'starts_on' => '2027-02-16', 'ends_on' => '2027-02-16'])->assertSessionHasNoErrors();
    $this->post(route('erp.attendance.in', $company))->assertSessionHasNoErrors();

    $sets = (new ReflectionMethod(ExportPersonalData::class, 'datasets'))->invoke(app(ExportPersonalData::class), $person);
    foreach (['leave', 'attendance', 'advances'] as $name) {
        expect($sets[$name]->get())->toHaveCount(1);
    }
});

it('does the same over the API', function () {
    [$owner, $company] = erpCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $h = companyHeaders($company);
    $as = function (User $user) {
        app()->forgetInstance(CompanyCalendar::class);
        Sanctum::actingAs($user);
    };

    $as($person);
    $type = $this->getJson('/api/v1/erp/leave/types', $h)->assertOk()->json('data.0.id');
    $leave = $this->postJson('/api/v1/erp/leave', ['leave_type_id' => $type, 'starts_on' => '2027-02-16', 'ends_on' => '2027-02-16'], $h)->assertCreated()->assertJsonPath('data.days', 1)->json('data.id');
    $other = $this->postJson('/api/v1/erp/leave', ['leave_type_id' => $type, 'starts_on' => '2027-02-17', 'ends_on' => '2027-02-17'], $h)->json('data.id');
    $this->postJson("/api/v1/erp/leave/{$leave}/approve", [], $h)->assertForbidden();
    $this->postJson('/api/v1/erp/leave', ['user_id' => $owner->id, 'leave_type_id' => $type, 'starts_on' => '2027-02-16', 'ends_on' => '2027-02-16'], $h)->assertForbidden();
    $entry = $this->postJson('/api/v1/erp/attendance/in', [], $h)->assertCreated()->json('data.id');
    $this->travel(2)->hours();
    $this->postJson('/api/v1/erp/attendance/out', [], $h)->assertOk()->assertJsonPath('data.open', false);
    $this->getJson('/api/v1/erp/attendance?month=2027-02', $h)->assertOk()->assertJsonPath('data.totals.present', 1);
    $this->getJson('/api/v1/erp/attendance?user='.$owner->id, $h)->assertNotFound();
    $this->getJson('/api/v1/erp/attendance/team', $h)->assertForbidden();
    $advance = $this->postJson('/api/v1/erp/advances', advanceForm(), $h)->assertCreated()->assertJsonPath('data.status', 'submitted')->json('data.id');
    $second = $this->postJson('/api/v1/erp/advances', advanceForm(), $h)->json('data.id');
    $this->getJson('/api/v1/erp/me', $h)->assertOk()->assertJsonCount(2, 'data.leave.next');
    $this->getJson('/api/v1/erp/leave/balances', $h)->assertOk()->assertJsonPath('data.mine.0.waiting', 2)->assertJsonCount(0, 'data.team');

    $as($owner);
    $this->getJson('/api/v1/erp/leave?view=review', $h)->assertOk()->assertJsonCount(2, 'data');
    $this->postJson("/api/v1/erp/leave/{$leave}/approve", [], $h)->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("/api/v1/erp/leave/{$other}/reject", ['note' => 'x'], $h)->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->postJson("/api/v1/erp/leave/{$leave}/cancel", [], $h)->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson('/api/v1/erp/leave', ['user_id' => $person->id, 'leave_type_id' => $type, 'starts_on' => '2027-02-16', 'ends_on' => '2027-02-16'], $h)->assertCreated()->assertJsonPath('data.status', 'approved');
    $this->putJson('/api/v1/erp/leave/allowances', ['user_id' => $person->id, 'leave_type_id' => $type, 'year' => 2027, 'days' => 30], $h)->assertNoContent();
    $this->getJson('/api/v1/erp/leave/balances?year=2027', $h)->assertOk()->assertJsonPath('data.team.0.balances.0.yearly', 30);
    $new = $this->postJson('/api/v1/erp/leave/types', ['name' => 'Hajj', 'yearly_days' => 10], $h)->assertCreated()->json('data.id');
    $this->patchJson("/api/v1/erp/leave/types/{$new}", ['name' => 'Hajj', 'yearly_days' => 15], $h)->assertOk()->assertJsonPath('data.yearly_days', 15);
    $this->deleteJson("/api/v1/erp/leave/types/{$new}", [], $h)->assertNoContent();

    $this->getJson('/api/v1/erp/attendance/team', $h)->assertOk()->assertJsonCount(2, 'data');
    $this->putJson("/api/v1/erp/attendance/{$entry}", ['day' => '2027-02-09', 'in' => '09:00', 'out' => '17:00'], $h)->assertOk()->assertJsonPath('data.edited_by', $owner->name);
    $written = $this->postJson('/api/v1/erp/attendance', ['user_id' => $person->id, 'day' => '2027-02-08', 'in' => '09:00', 'out' => '17:00'], $h)->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/erp/attendance/{$written}", [], $h)->assertNoContent();

    $this->postJson("/api/v1/erp/advances/{$advance}/approve", advanceForm(), $h)->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("/api/v1/erp/advances/{$advance}/pay", ['paid_on' => '2027-02-10', 'method' => 'cash'], $h)->assertOk()->assertJsonPath('data.balance', '1000.00');
    $repayment = $this->postJson("/api/v1/erp/advances/{$advance}/repayments", ['amount' => 250, 'repaid_on' => '2027-02-10', 'method' => 'cash'], $h)->assertCreated()->assertJsonPath('data.balance', '750.00')->json('data.repayments.0.id');
    $this->deleteJson("/api/v1/erp/advances/{$advance}/repayments/{$repayment}", [], $h)->assertNoContent();
    $this->postJson("/api/v1/erp/advances/{$second}/reject", ['note' => 'x'], $h)->assertOk();
    $third = $this->postJson('/api/v1/erp/advances', advanceForm(), $h)->json('data.id');
    $this->postJson("/api/v1/erp/advances/{$third}/cancel", [], $h)->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->getJson('/api/v1/erp/advances?view=all', $h)->assertOk()->assertJsonCount(3, 'data');
});
