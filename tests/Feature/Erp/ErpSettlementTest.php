<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Erp\Actions\ManageAdvance;
use App\Domain\Erp\Actions\ManageErp;
use App\Domain\Erp\Actions\ManageLeave;
use App\Domain\Erp\Actions\ManagePayrollRates;
use App\Domain\Erp\Enums\LeavingReason;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\AttendanceEntry;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Support\PayrollMath;
use App\Domain\Erp\Support\PayRules;
use App\Domain\Erp\Support\ServiceAward;
use App\Domain\Identity\Actions\ExportPersonalData;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ErpHelpers.php';

/*
| What payroll does past a plain month: overtime, sick leave paid in
| steps, the wages file for Saudi banks, and what someone who leaves gets.
*/

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-04-02 09:00'));
});

/**
 * A company that pays by a country's rules, someone in it on 9,000 a
 * month (6,000 of it basic), and their contract.
 *
 * @param  array<string, mixed>  $contract
 * @return array{0: User, 1: Company, 2: User, 3: Contract}
 */
function settlingCompany(string $country = 'SA', array $contract = []): array
{
    [$owner, $company] = erpCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    inCompany($company, function () use ($company, $owner, $country) {
        app(ManagePayrollRates::class)->settings($company, $owner, ['country' => $country, 'day_basis' => '30', 'deducts_absence' => true]);
        ErpSettings::query()->firstOrFail()->forceFill(['attendance_from' => null])->save();
        LeaveType::query()->where('yearly_days', 21)->firstOrFail();
    });
    test()->actingAs($owner)->post(route('erp.contracts.store', [$company, $person]), [
        'kind' => 'open', 'starts_on' => '2027-01-01', 'basic' => '6000', 'housing' => '1500', 'transport' => '1500', 'insurance' => null, ...$contract,
    ])->assertSessionHasNoErrors();

    return [$owner, $company, $person, Contract::withoutGlobalScopes()->latest('id')->firstOrFail()];
}

function monthOf(Company $company, User $owner, string $month = '2027-03'): Payroll
{
    test()->actingAs($owner)->post(route('erp.payroll.store', $company), ['month' => $month])->assertSessionHasNoErrors();

    return Payroll::withoutGlobalScopes()->latest('id')->firstOrFail();
}

/**
 * @return array<string, string>
 */
function linesOf(User $person): array
{
    return Payslip::withoutGlobalScopes()->where('user_id', $person->id)->latest('id')->firstOrFail()->lines()->withoutGlobalScopes()->pluck('amount', 'kind')->all();
}

it('works the award out as each law says', function (string $country, string $reason, string $from, string $to, string $amount) {
    $served = ServiceAward::length(CarbonImmutable::parse($from), CarbonImmutable::parse($to));
    $award = ServiceAward::work(LeavingReason::from($reason), '9000.00', $served['exact'], PayRules::defaults($country)['service']);
    expect($award['amount'])->toBe($amount);
})->with([
    // Half a month for each of five years, then a whole one.
    'seven years' => ['SA', 'ended', '2020-01-01', '2026-12-31', '40500.00'],
    'half a year' => ['SA', 'ended', '2026-01-01', '2026-07-02', '2256.16'],
    'resigned under two years' => ['SA', 'resigned', '2025-02-01', '2026-12-31', '0.00'],
    'resigned at two' => ['SA', 'resigned', '2025-01-01', '2026-12-31', '3000.00'],
    'resigned at five' => ['SA', 'resigned', '2022-01-01', '2026-12-31', '7500.00'],
    'resigned past five' => ['SA', 'resigned', '2020-01-01', '2026-12-31', '27000.00'],
    'resigned at ten' => ['SA', 'resigned', '2017-01-01', '2026-12-31', '67500.00'],
    'resigned with it all' => ['SA', 'resigned_full', '2025-02-01', '2027-01-31', '9000.00'],
    'dismissed' => ['SA', 'dismissed', '2017-01-01', '2026-12-31', '0.00'],
    // In Egypt a pension takes its place, but for these two.
    'Egypt' => ['EG', 'ended', '2017-01-01', '2026-12-31', '0.00'],
    'Egypt, six years fixed' => ['EG', 'long_term', '2021-01-01', '2026-12-31', '54000.00'],
    'Egypt, four years fixed' => ['EG', 'long_term', '2023-01-01', '2026-12-31', '0.00'],
    'Egypt, past sixty' => ['EG', 'after_sixty', '2021-01-01', '2026-12-31', '31500.00'],
]);

it('counts service with leap days and days that are not service', function () {
    $length = fn (string $from, string $to, int $out = 0) => array_slice(ServiceAward::length(CarbonImmutable::parse($from), CarbonImmutable::parse($to), $out), 0, 2);
    expect($length('2024-02-29', '2026-02-27'))->toBe(['years' => 2, 'days' => 0])
        ->and($length('2027-01-01', '2027-01-01'))->toBe(['years' => 0, 'days' => 1])
        ->and($length('2025-01-01', '2026-12-31', 10))->toBe(['years' => 1, 'days' => 355])
        ->and($length('2027-01-01', '2027-01-05', 30))->toBe(['years' => 0, 'days' => 0]);
});

it('settles with someone who leaves', function () {
    [$owner, $company, $person, $contract] = settlingCompany('SA', ['starts_on' => '2022-04-01']);
    $advance = inCompany($company, function () use ($company, $owner, $person) {
        $manage = app(ManageAdvance::class);
        $advance = $manage->request($company, $person, ['amount' => '1000', 'installments' => 2, 'first_month' => '2027-05', 'reason' => null]);
        $manage->approve($advance, $owner, ['amount' => '1000', 'installments' => 2, 'first_month' => '2027-05']);

        return $manage->pay($advance, $owner, ['paid_on' => '2027-04-01', 'method' => 'cash']);
    });
    $form = ['reason' => 'resigned', 'service_from' => '2022-04-01', 'excluded_days' => 0, 'leave_days' => '5.25'];
    // They have to have left first.
    $this->post(route('erp.settlements.store', [$company, $contract]), $form)->assertSessionHasErrors('contract');
    $this->post(route('erp.contracts.end', [$company, $contract]), ['ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
    // 21 days a year for 90 of this one's 365.
    $this->get(route('erp.contracts.show', [$company, $person]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('settle.service_from', '2022-04-01')->where('settle.leave_days', 5.18)->where('reasons', ['ended', 'resigned', 'resigned_full', 'dismissed']));

    $this->post(route('erp.settlements.store', [$company, $contract]), [...$form, 'reason' => 'after_sixty'])->assertSessionHasErrors('reason');
    $this->post(route('erp.settlements.store', [$company, $contract]), $form)->assertSessionHasNoErrors();
    $this->post(route('erp.settlements.store', [$company, $contract]), $form)->assertSessionHasErrors('contract');
    $one = Settlement::withoutGlobalScopes()->firstOrFail();
    // Exactly five years: a third of 22,500, and 5.25 days of 300.
    expect([$one->award, $one->leave_pay, $one->advances, $one->total])->toBe(['7500.00', '1575.00', '1000.00', '8075.00'])->and($one->facts['due_on'])->toBe('2027-04-14');

    $this->put(route('erp.settlements.update', [$company, $one]), [...$form, 'lines' => [['kind' => 'addition', 'label' => 'Ticket', 'amount' => '500'], ['kind' => 'deduction', 'label' => 'Laptop', 'amount' => '99999']]])->assertSessionHasNoErrors();
    $this->post(route('erp.settlements.approve', [$company, $one]))->assertSessionHasErrors('settlement');
    $this->put(route('erp.settlements.update', [$company, $one]), [...$form, 'lines' => [['kind' => 'addition', 'label' => 'Ticket', 'amount' => '500']]])->assertSessionHasNoErrors();
    $this->get(route('erp.settlements.show', [$company, $one]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('settlement.total', '8575.00')->where('salary_done', false));

    // Not theirs to see before it's approved.
    $this->actingAs($person)->get(route('erp.settlements.pdf', [$company, $one]))->assertForbidden();
    $this->get(route('erp.settlements.show', [$company, $one]))->assertForbidden();
    $this->post(route('erp.settlements.approve', [$company, $one]))->assertForbidden();

    $this->actingAs($owner)->post(route('erp.settlements.approve', [$company, $one]))->assertSessionHasNoErrors();
    expect($advance->refresh()->status->value)->toBe('settled');
    $repayment = $advance->repayments()->withoutGlobalScopes()->firstOrFail();
    $this->delete(route('erp.advances.repayments.destroy', [$company, $advance, $repayment]))->assertSessionHasErrors('advance');
    $this->put(route('erp.contracts.update', [$company, $contract]), ['kind' => 'open', 'starts_on' => '2022-04-01', 'basic' => '1', 'ends_on' => '2027-03-31'])->assertSessionHasErrors('contract');
    $this->delete(route('erp.contracts.destroy', [$company, $contract]))->assertSessionHasErrors('contract');

    $this->post(route('erp.settlements.reopen', [$company, $one]))->assertSessionHasNoErrors();
    expect($advance->refresh()->repaid_total)->toBe('0.00');
    // Another advance paid back meanwhile changes what is due, so it's shown first.
    inCompany($company, fn () => app(ManageAdvance::class)->repay($advance->refresh(), $owner, ['amount' => '400', 'repaid_on' => '2027-04-02', 'method' => 'cash']));
    $this->post(route('erp.settlements.approve', [$company, $one]))->assertSessionHasErrors('settlement');
    expect($one->refresh()->total)->toBe('8975.00');
    $this->post(route('erp.settlements.approve', [$company, $one]))->assertSessionHasNoErrors();
    $this->post(route('erp.settlements.pay', [$company, $one]), ['paid_on' => '2027-04-02', 'method' => 'transfer'])->assertSessionHasNoErrors();
    $this->post(route('erp.settlements.reopen', [$company, $one]))->assertSessionHasErrors('settlement');
    $this->delete(route('erp.settlements.destroy', [$company, $one]))->assertSessionHasErrors('settlement');

    $this->actingAs($person)->get(route('erp.payslips.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('settlements.0.total', '8975.00')->where('settlements.0.note', null));
    expect($this->get(route('erp.settlements.pdf', [$company, $one]))->assertOk()->getContent())->toStartWith('%PDF');
    $sets = (new ReflectionMethod(ExportPersonalData::class, 'datasets'))->invoke(app(ExportPersonalData::class), $person);
    expect($sets['settlements']->get()->toJson())->toContain('8975')
        ->and(AuditLog::query()->where('action', 'like', 'erp.settlement%')->pluck('data')->toJson())->not->toContain('8975');
});

it('pays overtime by the rules of the company', function () {
    [$owner, $company, $person] = settlingCompany();
    monthOf($company, $owner);
    $slip = Payslip::withoutGlobalScopes()->firstOrFail();
    // An hour is 9,000 / 240, and half of the basic 25.
    $this->put(route('erp.payslips.overtime.update', [$company, $slip]), ['day' => '10', 'rest' => '2'])->assertSessionHasNoErrors();
    expect(linesOf($person)['overtime'])->toBe('600.00')->and($slip->refresh()->net)->toBe('9600.00');

    $rules = PayRules::defaults('SA');
    $rules['overtime'] = ['hours' => '8', 'base' => 'gross', 'day' => '35', 'night' => '70', 'rest' => '100'];
    $this->put(route('erp.payroll.rules.update', $company), $rules)->assertSessionHasNoErrors();
    $this->put(route('erp.payslips.overtime.update', [$company, $slip]), ['day' => '10', 'night' => '4', 'rest' => '2'])->assertSessionHasNoErrors();
    // 506.25, 255 and 150.
    expect(linesOf($person)['overtime'])->toBe('911.25');
    $this->put(route('erp.payslips.overtime.update', [$company, $slip]), [])->assertSessionHasNoErrors();
    expect(linesOf($person))->not->toHaveKey('overtime');

    // Bands and years have to rise, and only the last band is open.
    $rules['service']['bands'] = [['to' => null, 'months' => '1'], ['to' => '5', 'months' => '0.5']];
    $this->put(route('erp.payroll.rules.update', $company), $rules)->assertSessionHasErrors('service.bands');
    $rules = PayRules::defaults('SA');
    $rules['service']['resigned'] = [['years' => '5', 'percent' => '50'], ['years' => '2', 'percent' => '30']];
    $this->put(route('erp.payroll.rules.update', $company), $rules)->assertSessionHasErrors('service.resigned');
});

it('points out hours past the working day without paying them', function () {
    [$owner, $company, $person] = settlingCompany();
    inCompany($company, function () use ($company, $person) {
        ErpSettings::query()->firstOrFail()->forceFill(['attendance_from' => '2027-03-30'])->save();

        // Tuesday two hours late, Wednesday ten minutes, and a Friday off.
        foreach (['2027-03-30' => ['09:00', '19:00'], '2027-03-31' => ['09:00', '17:10'], '2027-03-26' => ['10:00', '13:00']] as $day => [$in, $out]) {
            AttendanceEntry::query()->create(['company_id' => $company->id, 'user_id' => $person->id, 'day' => $day,
                'in_at' => CarbonImmutable::parse("$day $in", $company->timezone)->utc(), 'out_at' => CarbonImmutable::parse("$day $out", $company->timezone)->utc()]);
        }
    });
    monthOf($company, $owner);
    $slip = Payslip::withoutGlobalScopes()->firstOrFail();
    expect($slip->facts['extra_hours'])->toEqual(['day' => 2, 'rest' => 3])->and(linesOf($person))->not->toHaveKey('overtime');
});

it('pays sick leave in steps over a year of its own', function () {
    $steps = [['days' => 30, 'percent' => '100'], ['days' => 60, 'percent' => '75'], ['days' => 30, 'percent' => '0']];
    $days = [];

    for ($day = CarbonImmutable::parse('2026-01-10'), $i = 0; $i < 122; $i++, $day = $day->addDay()) {
        $days[$day->toDateString()] = 2;
    }

    $found = PayrollMath::leaveSteps([...$days, '2027-01-09' => 2, '2027-01-10' => 1], $steps);
    expect(array_count_values(array_map(fn (array $parts) => $parts[0]['percent'], $found)))->toBe(['100' => 31, '75' => 60, '0' => 33]);
    // A day that starts one step and ends in the next.
    expect(PayrollMath::leaveSteps(['2027-01-01' => 1, '2027-01-02' => 2], [['days' => 1, 'percent' => '100']])['2027-01-02'])->toBe([['percent' => '100', 'halves' => 1], ['percent' => '0', 'halves' => 1]]);

    [$owner, $company, $person] = settlingCompany();
    inCompany($company, function () use ($company, $owner, $person) {
        $sick = LeaveType::query()->create(['company_id' => $company->id, 'name' => 'Ill', 'paid' => true, 'counts_weekends' => true, 'pay_steps' => $steps = [['days' => 30, 'percent' => '100'], ['days' => 60, 'percent' => '75']]]);
        app(ManageLeave::class)->record($company, $person->id, $owner, ['leave_type_id' => $sick->id, 'starts_on' => '2027-02-09', 'ends_on' => '2027-03-20', 'part' => 'full', 'reason' => null]);
    });
    monthOf($company, $owner);
    // Thirty days end on 10 March, so ten are at three quarters of 300.
    expect(linesOf($person)['sick_leave'])->toBe('750.00')
        ->and(Payslip::withoutGlobalScopes()->firstOrFail()->facts['reduced_days'])->toEqual([['percent' => '75', 'days' => 10]]);
});

it('starts Saudi companies with sick leave in steps', function () {
    [, $company] = memberOf();
    $company->forceFill(['country' => 'SA'])->save();
    [$owner] = memberOf($company);
    inCompany($company, function () use ($company, $owner) {
        app(ManageErp::class)->enable($company, $owner);
        $sick = LeaveType::query()->whereNotNull('pay_steps')->sole();
        expect($sick->pay_steps)->toHaveCount(3)->and($sick->counts_weekends)->toBeTrue();
        expect(ErpSettings::query()->firstOrFail()->pay_rules['service']['award'])->toBeTrue();
    });
});

it('writes the wages file for a Saudi bank', function () {
    [$owner, $company, $person] = settlingCompany();
    [$other] = memberOf($company, CompanyRole::Member);
    $this->actingAs($owner)->post(route('erp.contracts.store', [$company, $other]), ['kind' => 'open', 'starts_on' => '2027-01-01', 'basic' => '4000']);
    $this->put(route('erp.contracts.person.update', [$company, $person]), ['id_number' => '1098765432', 'iban' => 'SA0380000000608010167519'])->assertSessionHasNoErrors();
    $person->forceFill(['name' => 'Sara Ali'])->save();
    $payroll = monthOf($company, $owner);
    $url = route('erp.payroll.wages', [$company, $payroll, 'day' => '2027-04-05']);
    $this->get(route('erp.payroll.show', [$company, $payroll]))->assertInertia(fn (AssertableInertia $page) => $page->where('wages', null));
    $this->post(route('erp.payroll.approve', [$company, $payroll]))->assertSessionHasNoErrors();
    $this->get($url)->assertNotFound();
    $bank = ['bank' => 'NCBK', 'account' => 'SA03 8000 0000 6080 1016 7519', 'establishment' => '12345', 'labor_id' => '1-234567'];
    $this->put(route('erp.payroll.wages-file.update', $company), $bank)->assertSessionHasErrors('labor_id');
    $this->put(route('erp.payroll.wages-file.update', $company), [...$bank, 'labor_id' => '1234567'])->assertSessionHasNoErrors();
    $this->get(route('erp.payroll.show', [$company, $payroll]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('wages.ready', true)->where('wages.people', 1)->has('wages.left_out', 1)->where('wages.left_out.0.why', ['id', 'iban']));

    $lines = explode("\r\n", $this->get($url)->assertOk()->streamedContent());
    expect($lines[0])->toStartWith("[DEST-ID]\t[ESTB-ID]\t[BANK-ACC]")
        ->and(explode("\t", $lines[1]))->toBe(['NCBK', '12345', 'SA0380000000608010167519', 'SAR', '20270405', '9000,00', '', 'T270402090000', '', '1234567'])
        ->and(explode("\t", $lines[3]))->toBe(['9000,00', 'SA0380000000608010167519', 'Sara Ali', 'RJHI', '', '', '6000,00', '1500,00', '1500,00', '0,00', '1098765432', '', '', ''])
        ->and($lines[4])->toBe('-');
    $this->actingAs($person)->get($url)->assertForbidden();
});

it('settles through the API', function () {
    [$owner, $company, $person, $contract] = settlingCompany('EG', ['taxed' => false]);
    $headers = ['X-Company' => $company->slug];
    Sanctum::actingAs($owner);
    $url = '/api/v1/erp';
    $this->postJson("$url/contracts/{$contract->id}/end", ['ends_on' => '2027-03-31'], $headers)->assertOk();
    $this->getJson("$url/contracts/{$contract->id}/settlement", $headers)->assertOk()->assertJsonPath('data.leave_days', 5.18);
    $form = ['reason' => 'ended', 'service_from' => '2027-01-01', 'leave_days' => '3'];
    $id = $this->postJson("$url/contracts/{$contract->id}/settlement", $form, $headers)->assertCreated()->assertJsonPath('data.total', '900.00')->json('data.id');
    $this->putJson("$url/settlements/$id", [...$form, 'leave_days' => '4'], $headers)->assertOk()->assertJsonPath('data.total', '1200.00');
    $this->getJson("$url/settlements/$id", $headers)->assertOk();
    $this->postJson("$url/settlements/$id/approve", [], $headers)->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("$url/settlements/$id/reopen", [], $headers)->assertOk();
    $this->postJson("$url/settlements/$id/approve", [], $headers)->assertOk();
    $this->postJson("$url/settlements/$id/pay", ['paid_on' => '2027-04-02', 'method' => 'cash'], $headers)->assertOk()->assertJsonPath('data.status', 'paid');
    $this->get("$url/settlements/$id/pdf", $headers)->assertOk();

    $payroll = $this->postJson("$url/payroll", ['month' => '2027-03'], $headers)->assertCreated()->json('data');
    $this->putJson("$url/payslips/{$payroll['payslips'][0]['id']}/overtime", ['day' => '8'], $headers)->assertOk()->assertJsonPath('data.overtime.day', '8.00');
    $this->getJson("$url/payroll/{$payroll['id']}/wages/check", $headers)->assertOk()->assertJsonPath('data', null);
    $this->putJson("$url/payroll/rules", PayRules::defaults('EG'), $headers)->assertOk()->assertJsonPath('data.settings.pay_rules.overtime.night', '70');
    $this->putJson("$url/payroll/wages-file", ['bank' => 'RJHI', 'account' => 'SA0380000000608010167519', 'establishment' => '1', 'labor_id' => '12'], $headers)->assertOk();

    Sanctum::actingAs($person);
    $this->getJson("$url/settlements", $headers)->assertOk()->assertJsonPath('data.0.total', '1200.00');
    $this->getJson("$url/settlements/$id", $headers)->assertForbidden();
});
