<?php

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CustomRole;
use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Actions\ManageAdvance;
use App\Domain\Erp\Actions\ManageLeave;
use App\Domain\Erp\Actions\ManagePayrollRates;
use App\Domain\Erp\Models\Advance;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\EmployeeFile;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\LeaveType;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\PayrollRate;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Notifications\ContractsEnding;
use App\Domain\Erp\Notifications\PayslipReady;
use App\Domain\Identity\Actions\ExportPersonalData;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ErpHelpers.php';

/*
| Contracts and payroll: what a month comes to, that approving and
| reopening keep advances right, and that nobody but its person and
| whoever runs payroll sees a salary.
*/

beforeEach(function () {
    Notification::fake();
    // March 2027 has 31 days, and is over.
    $this->travelTo(CarbonImmutable::parse('2027-04-02 09:00'));
});

/**
 * @param  array<string, mixed>  $settings
 * @return array{0: User, 1: Company}
 */
function payrollCompany(string $country = 'SA', array $settings = []): array
{
    [$owner, $company] = erpCompany();
    inCompany($company, function () use ($company, $owner, $country, $settings) {
        app(ManagePayrollRates::class)->settings($company, $owner, ['country' => $country, 'day_basis' => '30', 'deducts_absence' => true]);
        ErpSettings::query()->firstOrFail()->forceFill($settings)->save();
    });

    return [$owner, $company];
}

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function contractForm(array $data = []): array
{
    return ['kind' => 'open', 'starts_on' => '2027-01-01', 'basic' => '6000', 'housing' => '1500', 'transport' => '600', 'insurance' => 'sa_foreign', ...$data];
}

/**
 * @return array<string, string> kind => amount
 */
function payslipLines(User $person): array
{
    return Payslip::withoutGlobalScopes()->where('user_id', $person->id)->latest('id')->firstOrFail()->lines()->withoutGlobalScopes()->pluck('amount', 'kind')->all();
}

function startPayroll(Company $company, User $owner, string $month = '2027-03'): Payroll
{
    test()->actingAs($owner)->post(route('erp.payroll.store', $company), ['month' => $month])->assertSessionHasNoErrors();

    return Payroll::withoutGlobalScopes()->latest('id')->firstOrFail();
}

it('works out a Saudi month and pays it', function () {
    [$owner, $company] = payrollCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    [$other] = memberOf($company, CompanyRole::Member);
    $this->actingAs($owner);
    $this->post(route('erp.contracts.store', [$company, $person]), contractForm(['insurance' => 'sa_before']))->assertSessionHasNoErrors();
    $this->post(route('erp.contracts.store', [$company, $other]), contractForm(['starts_on' => '2027-03-17', 'housing' => null, 'transport' => null]))->assertSessionHasNoErrors();

    $payroll = startPayroll($company, $owner);
    // 9.75% of basic and housing off the pay, and 11.75% by the company.
    expect(payslipLines($person))->toEqual(['basic' => '6000.00', 'housing' => '1500.00', 'transport' => '600.00', 'insurance' => '731.25', 'employer_insurance' => '881.25'])
        // 15 of 30 days, and nothing off a foreigner for insurance.
        ->and(payslipLines($other))->toBe(['basic' => '3000.00', 'employer_insurance' => '60.00'])
        ->and($payroll->refresh()->net)->toBe('10368.75');

    // Nobody sees it until it's approved.
    $slip = Payslip::withoutGlobalScopes()->where('user_id', $person->id)->firstOrFail();
    $this->actingAs($person)->get(route('erp.payslips.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->has('payslips.data', 0)->has('contracts', 1)->where('contracts.0.note', null));
    $this->get(route('erp.payslips.pdf', [$company, $slip]))->assertForbidden();

    $this->actingAs($owner)->post(route('erp.payroll.approve', [$company, $payroll]))->assertSessionHasNoErrors();
    Notification::assertSentTo($person, PayslipReady::class, fn (PayslipReady $n) => ! str_contains((string) $n->toMail($person)->render(), '7,368'));
    $this->actingAs($person)->get(route('erp.payslips.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->has('payslips.data', 1)->where('payslips.data.0.net', '7368.75'));
    expect($this->get(route('erp.payslips.pdf', [$company, $slip]))->assertOk()->getContent())->toStartWith('%PDF');
    $this->actingAs($other)->get(route('erp.payslips.pdf', [$company, $slip]))->assertForbidden();

    $this->actingAs($owner)->post(route('erp.payroll.pay', [$company, $payroll]), ['paid_on' => '2027-04-02', 'method' => 'transfer', 'reference' => 'B-1'])->assertSessionHasNoErrors();
    $this->post(route('erp.payroll.reopen', [$company, $payroll]))->assertSessionHasErrors('payroll');
    $this->delete(route('erp.payroll.destroy', [$company, $payroll]))->assertSessionHasErrors('payroll');

    // Admins read the log, so it never says how much.
    $log = AuditLog::query()->where('action', 'like', 'erp.%')->pluck('data')->toJson();
    expect($log)->toContain('2027-03')->not->toContain('7368')->not->toContain('6000');
});

it('works out an Egyptian month with tax', function () {
    [$owner, $company] = payrollCompany('EG');
    [$person] = memberOf($company, CompanyRole::Member);
    [$late] = memberOf($company, CompanyRole::Member);
    $form = ['basic' => '20000', 'housing' => null, 'transport' => null, 'insurance' => 'eg_insurance', 'taxed' => true];
    $this->actingAs($owner)->post(route('erp.contracts.store', [$company, $person]), contractForm($form))->assertSessionHasNoErrors();
    $this->post(route('erp.contracts.store', [$company, $late]), contractForm([...$form, 'starts_on' => '2027-03-02', 'taxed' => false]))->assertSessionHasNoErrors();
    startPayroll($company, $owner);

    // Insured on the 19,300 ceiling: 2,219.50. A year of what is left,
    // less 20,000, is 193,360: 0 + 1,500 + 2,250 + 20% of 123,360.
    expect(payslipLines($person))->toEqual(['basic' => '20000.00', 'insurance' => '2219.50', 'tax' => '2368.50', 'levy' => '10.00', 'employer_insurance' => '3715.25'])
        // No insurance for the month someone begins in, unless on its first.
        ->and(payslipLines($late))->not->toHaveKey('insurance');
});

it('takes absence and unpaid leave off by the day', function () {
    [$owner, $company] = payrollCompany('SA', ['attendance_from' => '2027-03-29']);
    [$person] = memberOf($company, CompanyRole::Member);
    // Nobody is absent before they join.
    Membership::query()->where('user_id', $person->id)->update(['joined_at' => '2027-01-01']);
    inCompany($company, function () use ($company, $owner, $person) {
        app(ManageLeave::class)->record($company, $person->id, $owner, [
            'leave_type_id' => LeaveType::query()->where('paid', false)->firstOrFail()->id, 'starts_on' => '2027-03-29', 'ends_on' => '2027-03-29', 'part' => 'full', 'reason' => null,
        ]);
    });
    $this->actingAs($owner)->post(route('erp.contracts.store', [$company, $person]), contractForm(['basic' => '3000', 'housing' => null, 'transport' => null, 'insurance' => null]));
    $payroll = startPayroll($company, $owner);
    $lines = payslipLines($person);
    // Monday on unpaid leave; Tuesday and Wednesday nobody clocked in.
    expect($lines)->toBe(['basic' => '3000.00', 'absence' => '200.00', 'unpaid_leave' => '100.00'])
        ->and($payroll->refresh()->counted_to?->toDateString())->toBe('2027-03-31');

    // Off in the settings: absence shows, but costs nothing.
    $this->put(route('erp.payroll.settings.update', $company), ['country' => 'SA', 'day_basis' => 'calendar', 'deducts_absence' => false])->assertSessionHasNoErrors();
    $this->post(route('erp.payroll.refresh', [$company, $payroll]))->assertSessionHasNoErrors();
    $slip = Payslip::withoutGlobalScopes()->firstOrFail();
    expect(payslipLines($person))->toBe(['basic' => '3000.00', 'unpaid_leave' => '96.77'])->and($slip->facts['absent_days'])->toEqual(2);
});

it('takes advances off when approved and gives them back when reopened', function () {
    [$owner, $company] = payrollCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $advance = inCompany($company, function () use ($company, $owner, $person) {
        $manage = app(ManageAdvance::class);
        $advance = $manage->request($company, $person, ['amount' => '900', 'installments' => 3, 'first_month' => '2027-04', 'reason' => 'x']);
        $manage->approve($advance, $owner, ['amount' => '900', 'installments' => 3, 'first_month' => '2027-04']);

        return $manage->pay($advance, $owner, ['paid_on' => '2027-04-02', 'method' => 'cash']);
    });
    $this->actingAs($owner)->post(route('erp.contracts.store', [$company, $person]), contractForm());
    $payroll = startPayroll($company, $owner, '2027-04');
    expect(payslipLines($person)['advance'])->toBe('300.00');
    $slip = Payslip::withoutGlobalScopes()->firstOrFail();

    $this->put(route('erp.payslips.advance.update', [$company, $slip]), ['amount' => '901'])->assertSessionHasErrors('amount');
    $this->put(route('erp.payslips.advance.update', [$company, $slip]), ['amount' => '0'])->assertSessionHasNoErrors();
    expect(payslipLines($person))->not->toHaveKey('advance');
    $this->put(route('erp.payslips.advance.update', [$company, $slip]), ['amount' => '900'])->assertSessionHasNoErrors();
    $this->post(route('erp.payroll.approve', [$company, $payroll]))->assertSessionHasNoErrors();
    expect($advance->refresh()->status->value)->toBe('settled');

    // It came with the salary, so it only goes with it.
    $repayment = $advance->repayments()->withoutGlobalScopes()->firstOrFail();
    $this->delete(route('erp.advances.repayments.destroy', [$company, $advance, $repayment]))->assertSessionHasErrors();
    $this->post(route('erp.payroll.reopen', [$company, $payroll]))->assertSessionHasNoErrors();
    expect($advance->refresh()->status->value)->toBe('paid')->and($advance->repaid_total)->toBe('0.00')
        ->and(Advance::withoutGlobalScopes()->count())->toBe(1);
});

it('keeps additions and shows what changed before it approves', function () {
    [$owner, $company] = payrollCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $this->actingAs($owner)->post(route('erp.contracts.store', [$company, $person]), contractForm());
    $payroll = startPayroll($company, $owner);
    $slip = Payslip::withoutGlobalScopes()->firstOrFail();
    $this->post(route('erp.payslips.lines.store', [$company, $slip]), ['kind' => 'addition', 'label' => 'مكافأة', 'amount' => '500'])->assertSessionHasNoErrors();
    $this->post(route('erp.payslips.lines.store', [$company, $slip]), ['kind' => 'basic', 'label' => 'x', 'amount' => '5'])->assertSessionHasErrors('kind');
    $basic = $slip->lines()->withoutGlobalScopes()->where('kind', 'basic')->firstOrFail();
    $this->delete(route('erp.payslips.lines.destroy', [$company, $slip, $basic]))->assertSessionHasErrors('payslip');
    expect($slip->refresh()->net)->toBe('8600.00');

    // The contract changes after it was worked out.
    $this->put(route('erp.contracts.update', [$company, Contract::withoutGlobalScopes()->firstOrFail()]), contractForm(['basic' => '7000']))->assertSessionHasNoErrors();
    $this->post(route('erp.payroll.approve', [$company, $payroll]))->assertSessionHasErrors('payroll');
    expect($slip->refresh()->net)->toBe('9600.00')->and($payroll->refresh()->status->value)->toBe('draft');
    $this->post(route('erp.payroll.approve', [$company, $payroll]))->assertSessionHasNoErrors();

    // Deductions over the pay hold it back.
    $april = startPayroll($company, $owner, '2027-04');
    $slip = Payslip::withoutGlobalScopes()->latest('id')->firstOrFail();
    $this->post(route('erp.payslips.lines.store', [$company, $slip]), ['kind' => 'deduction', 'label' => 'x', 'amount' => '20000'])->assertSessionHasNoErrors();
    $this->post(route('erp.payroll.approve', [$company, $april]))->assertSessionHasErrors('payroll');
});

it('starts a month once, never ahead, and only with contracts', function () {
    [$owner, $company] = payrollCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $this->actingAs($owner);
    $this->post(route('erp.payroll.store', $company), ['month' => '2027-03'])->assertSessionHasErrors('month');
    expect(Payroll::withoutGlobalScopes()->count())->toBe(0);
    $this->post(route('erp.contracts.store', [$company, $person]), contractForm());
    $this->post(route('erp.payroll.store', $company), ['month' => '2027-05'])->assertSessionHasErrors('month');
    startPayroll($company, $owner);
    $this->post(route('erp.payroll.store', $company), ['month' => '2027-03'])->assertSessionHasErrors('month');
    $this->get(route('erp.payroll.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->has('payrolls.data', 1)->where('months.0', '2027-04')->where('months.1', '2027-02'));
});

it('gives a raise as a new contract and closes approved months', function () {
    [$owner, $company] = payrollCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $this->actingAs($owner);
    $this->post(route('erp.contracts.store', [$company, $person]), contractForm(['basic' => '3000', 'housing' => null, 'transport' => null]));
    $first = Contract::withoutGlobalScopes()->firstOrFail();
    $this->post(route('erp.contracts.store', [$company, $person]), contractForm(['starts_on' => '2027-03-11', 'basic' => '6000', 'housing' => null, 'transport' => null]))->assertSessionHasNoErrors();
    expect($first->refresh()->ends_on?->toDateString())->toBe('2027-03-10');

    // 10 days at 3,000 and the 20 left at 6,000.
    $payroll = startPayroll($company, $owner);
    expect(payslipLines($person)['basic'])->toBe('5000.00');
    $this->post(route('erp.payroll.approve', [$company, $payroll]))->assertSessionHasNoErrors();

    $second = Contract::withoutGlobalScopes()->latest('id')->firstOrFail();
    $this->put(route('erp.contracts.update', [$company, $second]), contractForm(['starts_on' => '2027-03-11', 'basic' => '9000', 'housing' => null, 'transport' => null]))->assertSessionHasErrors('contract');
    $this->delete(route('erp.contracts.destroy', [$company, $second]))->assertSessionHasErrors('contract');
    $this->post(route('erp.contracts.end', [$company, $second]), ['ends_on' => '2027-03-20'])->assertSessionHasErrors('ends_on');
    $this->post(route('erp.contracts.store', [$company, $person]), contractForm(['starts_on' => '2027-03-15']))->assertSessionHasErrors('starts_on');
    $this->post(route('erp.contracts.end', [$company, $second]), ['ends_on' => '2027-04-15', 'reason' => 'استقالة'])->assertSessionHasNoErrors();
    startPayroll($company, $owner, '2027-04');
    expect(payslipLines($person)['basic'])->toBe('3000.00');
    $this->post(route('erp.contracts.store', [$company, $person]), contractForm(['kind' => 'fixed', 'starts_on' => '2027-05-01']))->assertSessionHasErrors('ends_on');
});

it('keeps salaries to whoever runs payroll', function () {
    [$owner, $company] = payrollCompany();
    [$admin] = memberOf($company, CompanyRole::Admin);
    [$hr] = memberOf($company, CompanyRole::Member);
    [$person] = memberOf($company, CompanyRole::Member);
    $this->actingAs($owner)->post(route('erp.contracts.store', [$company, $hr]), contractForm());
    $this->post(route('erp.contracts.store', [$company, $person]), contractForm());
    $payroll = startPayroll($company, $owner);
    $contract = Contract::withoutGlobalScopes()->where('user_id', $person->id)->firstOrFail();

    foreach ([$admin, $hr, $person] as $user) {
        $this->actingAs($user);
        $this->get(route('erp.contracts.index', $company))->assertForbidden();
        $this->get(route('erp.contracts.show', [$company, $person]))->assertForbidden();
        $this->get(route('erp.payroll.index', $company))->assertForbidden();
        $this->get(route('erp.payroll.show', [$company, $payroll]))->assertForbidden();
        $this->get(route('erp.payroll.export', [$company, $payroll]))->assertForbidden();
        $this->get(route('erp.payroll.settings', $company))->assertForbidden();
        $this->post(route('erp.payroll.approve', [$company, $payroll]))->assertForbidden();
        $this->put(route('erp.contracts.update', [$company, $contract]), contractForm())->assertForbidden();
        $this->get(route('erp.payslips.index', $company))->assertOk();
    }

    // Given the permission, HR runs everyone's but their own.
    $role = inCompany($company, fn () => CustomRole::query()->create(['name' => 'Payroll', 'permissions' => ['erp.payroll']]));
    Membership::query()->where('company_id', $company->id)->where('user_id', $hr->id)->firstOrFail()->forceFill(['custom_role_id' => $role->id])->save();
    $this->actingAs($hr->fresh())->get(route('erp.payroll.show', [$company, $payroll]))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('payslips', 2)->where('payslips', fn ($slips) => collect($slips)->pluck('can.change', 'user.id')->all() === [$hr->id => false, $person->id => true] || collect($slips)->pluck('can.change', 'user.id')->all() === [$person->id => true, $hr->id => false]));
    $this->post(route('erp.contracts.store', [$company, $hr]), contractForm(['starts_on' => '2027-06-01', 'basic' => '90000']))->assertForbidden();
    $this->put(route('erp.contracts.update', [$company, $contract]), contractForm(['basic' => '6500']))->assertSessionHasNoErrors();
});

it('checks bank details, keeps them encrypted and exports them', function () {
    Storage::fake(config('files.disk'));
    [$owner, $company] = payrollCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $this->actingAs($owner)->post(route('erp.contracts.store', [$company, $person]), contractForm());
    $save = fn (array $data) => $this->put(route('erp.contracts.person.update', [$company, $person]), ['id_number' => '29801011234567', 'id_expires_on' => '2027-05-01', 'bank_name' => 'Al Rajhi', ...$data]);
    $save(['iban' => 'SA03 8000 0000 6080 1016 7518'])->assertSessionHasErrors('iban');
    $save(['iban' => 'sa03 8000 0000 6080 1016 7519'])->assertSessionHasNoErrors();
    expect((string) DB::table('erp_employee_files')->value('iban'))->not->toContain('6080')
        ->and(EmployeeFile::withoutGlobalScopes()->firstOrFail()->iban)->toBe('SA0380000000608010167519');

    $csv = $this->get(route('erp.payroll.export', [$company, startPayroll($company, $owner)]))->assertOk()->streamedContent();
    expect($csv)->toContain('SA0380000000608010167519')->toContain('29801011234567')->toContain('8100.00')
        ->and(AuditLog::query()->where('action', 'erp.payroll_exported')->exists())->toBeTrue();

    // The signed copy opens for its person and nobody else.
    $contract = Contract::withoutGlobalScopes()->firstOrFail();
    $this->post(route('erp.contracts.file.store', [$company, $contract]), ['file' => UploadedFile::fake()->create('c.exe', 10)])->assertSessionHasErrors('file');
    $this->post(route('erp.contracts.file.store', [$company, $contract]), ['file' => UploadedFile::fake()->image('contract.png')])->assertSessionHasNoErrors();
    [$other] = memberOf($company, CompanyRole::Admin);
    $this->actingAs($person)->get(route('erp.contracts.file', [$company, $contract]))->assertOk();
    $this->actingAs($other)->get(route('erp.contracts.file', [$company, $contract]))->assertForbidden();

    $sets = (new ReflectionMethod(ExportPersonalData::class, 'datasets'))->invoke(app(ExportPersonalData::class), $person);
    expect((string) $sets['contracts']->get()->toJson())->toContain('6000');
});

it('forgets the accountant’s review when a rate changes', function () {
    [$owner, $company] = payrollCompany('EG');
    $this->actingAs($owner)->post(route('erp.payroll.rates.review', $company), ['reviewer' => 'Mona, CPA'])->assertSessionHasNoErrors();
    $this->get(route('erp.payroll.settings', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('settings.reviewer', 'Mona, CPA')->has('rates', 3)->has('schemes', 2));
    $rate = ['scheme' => 'eg_insurance', 'effective_from' => '2028-01-01', 'employee' => '12', 'employer' => '20', 'min' => '5000', 'max' => '4000'];
    $this->post(route('erp.payroll.rates.store', $company), $rate)->assertSessionHasErrors('max');
    $this->post(route('erp.payroll.rates.store', $company), [...$rate, 'max' => '22000'])->assertSessionHasNoErrors();
    expect(ErpSettings::withoutGlobalScopes()->firstOrFail()->rates_reviewer)->toBeNull();

    $tax = ['scheme' => 'eg_tax', 'effective_from' => '2028-01-01', 'exemption' => '30000', 'levy' => '0.05'];
    $this->post(route('erp.payroll.rates.store', $company), [...$tax, 'brackets' => [['to' => '50000', 'percent' => '0'], ['to' => '40000', 'percent' => '10'], ['to' => null, 'percent' => '20']]])->assertSessionHasErrors('brackets');
    $this->post(route('erp.payroll.rates.store', $company), [...$tax, 'brackets' => [['to' => '50000', 'percent' => '0'], ['to' => null, 'percent' => '20']]])->assertSessionHasNoErrors();
    $new = PayrollRate::withoutGlobalScopes()->where('scheme', 'eg_tax')->latest('effective_from')->firstOrFail();
    $this->delete(route('erp.payroll.rates.destroy', [$company, $new]))->assertSessionHasNoErrors();

    // With nothing in force, a salary can't be approved.
    PayrollRate::withoutGlobalScopes()->delete();
    [$person] = memberOf($company, CompanyRole::Member);
    $this->post(route('erp.contracts.store', [$company, $person]), contractForm(['insurance' => 'eg_insurance']))->assertSessionHasNoErrors();
    $this->post(route('erp.payroll.approve', [$company, startPayroll($company, $owner)]))->assertSessionHasErrors('payroll');
});

it('reminds once about contracts, trials and IDs that run out', function () {
    [$owner, $company] = payrollCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $this->actingAs($owner);
    $this->post(route('erp.contracts.store', [$company, $person]), contractForm(['kind' => 'fixed', 'ends_on' => '2027-05-20', 'probation_ends_on' => '2027-04-10']));
    $this->put(route('erp.contracts.person.update', [$company, $person]), ['id_expires_on' => '2027-05-01']);
    $this->artisan('erp:remind-contracts')->assertSuccessful();
    $this->artisan('erp:remind-contracts')->assertSuccessful();
    Notification::assertSentToTimes($owner, ContractsEnding::class, 1);
    Notification::assertNotSentTo($person, ContractsEnding::class);
    $this->get(route('erp.contracts.index', $company))->assertInertia(fn (AssertableInertia $page) => $page->where('people', fn ($people) => collect($people)->firstWhere('person.id', $person->id)['alerts'] === [
        ['kind' => 'ending', 'date' => '2027-05-20'], ['kind' => 'probation', 'date' => '2027-04-10'], ['kind' => 'no_iban', 'date' => null], ['kind' => 'id_ending', 'date' => '2027-05-01'],
    ]));
});

it('does the same through the API', function () {
    [$owner, $company] = payrollCompany();
    [$person] = memberOf($company, CompanyRole::Member);
    $headers = ['X-Company' => $company->slug];
    Sanctum::actingAs($owner);
    $url = '/api/v1/erp';
    $contract = $this->postJson("$url/contracts/people/{$person->id}", contractForm(), $headers)->assertCreated()->assertJsonPath('data.gross', '8100.00')->json('data.id');
    $this->getJson("$url/contracts", $headers)->assertOk()->assertJsonCount(2, 'data');
    $this->getJson("$url/contracts/people/{$person->id}", $headers)->assertOk()->assertJsonPath('data.contracts.0.id', $contract);
    $payroll = $this->postJson("$url/payroll", ['month' => '2027-03'], $headers)->assertCreated()->assertJsonPath('data.payslips.0.net', '8100.00')->json('data');
    $slip = $payroll['payslips'][0]['id'];
    $line = $this->postJson("$url/payslips/$slip/lines", ['kind' => 'deduction', 'label' => 'x', 'amount' => '100'], $headers)->assertCreated()->assertJsonPath('data.net', '8000.00')->json('data.lines');
    $this->deleteJson("$url/payslips/$slip/lines/".collect($line)->firstWhere('kind', 'deduction')['id'], [], $headers)->assertOk()->assertJsonPath('data.net', '8100.00');
    $this->postJson("$url/payroll/{$payroll['id']}/approve", [], $headers)->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("$url/payroll/{$payroll['id']}/pay", ['paid_on' => '2027-04-02', 'method' => 'transfer'], $headers)->assertOk()->assertJsonPath('data.status', 'paid');
    $this->getJson("$url/payroll/settings", $headers)->assertOk()->assertJsonPath('data.settings.country', 'SA');

    Sanctum::actingAs($person);
    $this->getJson("$url/payslips", $headers)->assertOk()->assertJsonPath('data.0.net', '8100.00');
    $this->getJson("$url/contracts/mine", $headers)->assertOk()->assertJsonPath('data.0.id', $contract);
    $this->getJson("$url/me", $headers)->assertOk()->assertJsonPath('data.payslip.net', '8100.00');
    $this->getJson("$url/payroll", $headers)->assertForbidden();
    $this->getJson("$url/contracts", $headers)->assertForbidden();
});
