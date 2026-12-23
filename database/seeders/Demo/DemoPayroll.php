<?php

namespace Database\Seeders\Demo;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Erp\Actions\ManageContract;
use App\Domain\Erp\Actions\ManagePayroll;
use App\Domain\Erp\Actions\ManagePayrollRates;
use App\Domain\Erp\Actions\ManageSettlement;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\Payslip;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * The salaries of a demo company: contracts with what makes each need
 * someone (one that runs out, a trial, an ID, no bank account, no contract
 * at all), last month paid, this month as a draft with overtime, and the
 * settlement of whoever's term is ending.
 */
class DemoPayroll
{
    private bool $arabic;

    public function __construct(private ManageContract $contracts, private ManagePayroll $payroll, private ManagePayrollRates $rates, private ManageSettlement $settlements, private CompanyCalendar $calendar) {}

    /**
     * Runs inside the company, after its attendance, leave and advances.
     *
     * @param  list<User>  $people  without the Guests
     */
    public function build(Company $company, User $owner, array $people): void
    {
        $this->arabic = $company->locale === 'ar';
        $staff = array_values(array_filter($people, fn (User $user) => $user->id !== $owner->id));
        $members = Membership::query()->where('company_id', $company->id)->with('user')->get()->keyBy('user_id');
        $today = $this->calendar->today();
        $month = $today->startOfMonth();

        // Its currency and registered details are Saudi, wherever it is.
        $this->rates->settings($company, $owner, ['country' => 'SA', 'day_basis' => '30', 'deducts_absence' => true]);
        $this->rates->wagesFile($company, $owner, ['bank' => 'RJHI', 'account' => $this->iban(900), 'establishment' => '100200300', 'labor_id' => '7-1000200']);

        foreach ($staff as $i => $person) {
            $member = $members[$person->id] ?? null;

            // One was hired and nobody wrote their contract yet.
            if (! $member || ($i === 5 && count($staff) > 6)) {
                continue;
            }

            $basic = 5000 + ($i * 1700) % 9000;
            $form = [
                'kind' => $i % 6 === 2 ? 'fixed' : 'open',
                'job_title' => $member->job_title,
                'starts_on' => $month->subMonths(10 + $i % 5)->toDateString(),
                'ends_on' => $i % 6 === 2 ? $today->addDays(38)->toDateString() : null,
                'probation_ends_on' => $i % 6 === 3 ? $today->addDays(9)->toDateString() : null,
                'basic' => (string) $basic,
                'housing' => (string) ($basic / 4),
                'transport' => '600',
                'insurance' => ['sa_before', 'sa_foreign', 'sa_new'][$i % 3],
            ];
            $this->contracts->create($company, $owner, $member, $form);

            // A raise from this month.
            if ($i === 1) {
                $this->contracts->create($company, $owner, $member, [...$form, 'starts_on' => $month->toDateString(), 'basic' => (string) ($basic + 1000)]);
            }

            $this->contracts->saveFile($company, $owner, $person->id, [
                'id_number' => (string) ($i % 3 === 1 ? 2400000000 + $i * 137 : 1000000000 + $i * 137),
                'id_expires_on' => $today->addDays($i % 6 === 4 ? 25 : 400 + $i)->toDateString(),
                'bank_name' => $this->arabic ? 'بنك تجريبي' : 'Demo Bank',
                'iban' => $i % 6 === 0 && $i > 0 ? null : $this->iban($i),
            ]);
        }

        if ($staff === []) {
            return;
        }

        $last = $this->payroll->start($company, $owner, $month->subMonth()->format('Y-m'));
        $this->payroll->approve($company, $last, $owner, tell: false);
        $this->payroll->pay($last, $owner, ['paid_on' => $month->toDateString(), 'method' => 'transfer', 'reference' => 'SAL-'.$last->month->format('Ym')]);

        $draft = $this->payroll->start($company, $owner, $month->format('Y-m'));
        $slip = Payslip::query()->where('payroll_id', $draft->id)->orderBy('id')->first();

        if ($slip) {
            $this->payroll->addLine($company, $slip, $owner, ['kind' => 'addition', 'label' => $this->arabic ? 'مكافأة تسليم المشروع' : 'Project delivery bonus', 'amount' => '750']);
            $this->payroll->setOvertime($company, $slip, $owner, ['day' => '6', 'rest' => '4']);
        }

        $ending = Contract::query()->where('kind', 'fixed')->whereNotNull('ends_on')->orderBy('id')->first();

        if ($ending) {
            $start = $this->settlements->suggest($ending);
            $this->settlements->create($company, $ending, $owner, [
                'reason' => 'ended', 'service_from' => $ending->starts_on->subYears(6)->toDateString(), 'excluded_days' => 0, 'leave_days' => $start['leave_days'],
                'lines' => [['kind' => 'addition', 'label' => $this->arabic ? 'تذكرة سفر' : 'Ticket home', 'amount' => '1200']],
            ]);
        }
    }

    /**
     * A made-up account whose check digits add up, at a bank that isn't
     * there.
     */
    private function iban(int $n): string
    {
        $account = '99'.str_pad((string) (700000 + $n), 18, '0', STR_PAD_LEFT);
        $left = 0;

        // SA is 28 10, and the check digits count as 00.
        foreach (str_split($account.'281000') as $digit) {
            $left = ($left * 10 + (int) $digit) % 97;
        }

        return 'SA'.str_pad((string) (98 - $left), 2, '0', STR_PAD_LEFT).$account;
    }
}
