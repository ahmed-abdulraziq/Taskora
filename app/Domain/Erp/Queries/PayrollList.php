<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\PayrollScheme;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\PayrollRate;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Models\Settlement;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The months' payrolls with their payslips and rates, and one person's own
 * payslips, which show once they're approved.
 */
class PayrollList
{
    public function __construct(private PayrollPresenter $present) {}

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function months(): LengthAwarePaginator
    {
        return Payroll::query()->withCount('payslips')->with('approver:id,name')->orderByDesc('month')->paginate(24)
            ->through(fn (Payroll $payroll) => $this->present->payroll($payroll));
    }

    /**
     * @return array{payroll: array<string, mixed>, payslips: list<array<string, mixed>>}
     */
    public function month(Payroll $payroll, User $viewer): array
    {
        $slips = $payroll->payslips()->with(['lines', 'user:id,name,avatar_url'])->get();

        return [
            'payroll' => $this->present->payroll($payroll->load('approver:id,name')->loadCount('payslips')),
            'payslips' => array_values($slips->map(fn (Payslip $slip) => $this->present->payslip($slip->setRelation('payroll', $payroll), $viewer))->all()),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function mine(User $user): LengthAwarePaginator
    {
        return Payslip::query()->select('erp_payslips.*')
            ->join('erp_payrolls', 'erp_payrolls.id', '=', 'erp_payslips.payroll_id')
            ->where('erp_payslips.user_id', $user->id)
            ->where('erp_payrolls.status', '!=', PayrollStatus::Draft->value)
            ->with(['payroll', 'lines', 'user:id,name,avatar_url'])
            ->orderByDesc('erp_payrolls.month')->paginate(12)
            ->through(fn (Payslip $slip) => $this->present->payslip($slip, $user));
    }

    /**
     * Their own settlements, once approved.
     *
     * @return list<array<string, mixed>>
     */
    public function mySettlements(User $user): array
    {
        return array_values(Settlement::query()->where('user_id', $user->id)->where('status', '!=', PayrollStatus::Draft)->with(['user:id,name,avatar_url', 'approver:id,name'])
            ->orderByDesc('left_on')->get()->map(fn (Settlement $one) => $this->present->settlement($one, $user))->all());
    }

    /**
     * How payroll is worked out in the company, with the rates of its
     * country.
     *
     * @return array<string, mixed>
     */
    public function rules(ErpSettings $settings): array
    {
        $schemes = PayrollScheme::of($settings->payroll_country);

        return [
            'settings' => $this->present->settings($settings),
            'schemes' => array_map(fn (PayrollScheme $scheme) => ['value' => $scheme->value, 'is_tax' => $scheme->isTax()], $schemes),
            'rates' => PayrollRate::query()->whereIn('scheme', $schemes)->orderByDesc('effective_from')->get()->map(fn (PayrollRate $rate) => $this->present->rate($rate))->all(),
        ];
    }
}
