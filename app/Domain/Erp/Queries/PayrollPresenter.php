<?php

namespace App\Domain\Erp\Queries;

use App\Domain\Erp\Enums\PayrollScheme;
use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Enums\PayslipLineKind;
use App\Domain\Erp\Models\Contract;
use App\Domain\Erp\Models\EmployeeFile;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\PayrollRate;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Models\PayslipLine;
use App\Domain\Erp\Models\Settlement;
use App\Domain\Erp\Support\PayrollAccess;
use App\Domain\Erp\Support\PayRules;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;

/**
 * Contracts and payroll the way the web pages and the API both send them.
 */
class PayrollPresenter
{
    public function __construct(private PayrollAccess $access, private CompanyCalendar $calendar) {}

    /**
     * @return array<string, mixed>
     */
    public function contract(Contract $contract): array
    {
        $runs = $this->access->runs();

        return [
            'id' => $contract->id,
            'kind' => $contract->kind->value,
            'job_title' => $contract->job_title,
            'starts_on' => $contract->starts_on->toDateString(),
            'ends_on' => $contract->ends_on?->toDateString(),
            'probation_ends_on' => $contract->probation_ends_on?->toDateString(),
            'currency' => $contract->currency,
            'basic' => $contract->basic,
            'housing' => $contract->housing,
            'transport' => $contract->transport,
            'other' => $contract->other,
            'gross' => $contract->gross(),
            'insurance' => $contract->insurance?->value,
            'insurance_wage' => $contract->insurance_wage,
            'taxed' => $contract->taxed,
            // Notes are the company's own.
            'note' => $runs ? $contract->note : null,
            'end_reason' => $runs ? $contract->end_reason : null,
            'ended' => $contract->ended_at !== null,
            'state' => $this->state($contract),
            'file_name' => $contract->file_name,
        ];
    }

    /**
     * @return 'upcoming'|'active'|'finished'
     */
    public function state(Contract $contract): string
    {
        $today = $this->calendar->today()->toDateString();

        return match (true) {
            $contract->starts_on->toDateString() > $today => 'upcoming',
            $contract->covers($today) => 'active',
            default => 'finished',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function employeeFile(?EmployeeFile $file): array
    {
        return [
            'id_number' => $file?->id_number,
            'id_expires_on' => $file?->id_expires_on?->toDateString(),
            'bank_name' => $file?->bank_name,
            'iban' => $file?->iban,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payroll(Payroll $payroll): array
    {
        return [
            'id' => $payroll->id,
            'month' => $payroll->month->format('Y-m'),
            'status' => $payroll->status->value,
            'currency' => $payroll->currency,
            'people' => (int) ($payroll->getAttribute('payslips_count') ?? $payroll->payslips()->count()),
            'gross' => $payroll->gross,
            'deductions' => $payroll->deductions,
            'net' => $payroll->net,
            'employer' => $payroll->employer,
            'counted_to' => $payroll->counted_to?->toDateString(),
            // Days of the month an absence could still fall on.
            'month_over' => $this->calendar->today()->greaterThan($payroll->lastDay()->toDateString()),
            'approver' => $payroll->approver?->only(['id', 'name']),
            'approved_on' => $payroll->approved_at?->setTimezone($this->calendar->timezone())->toDateString(),
            'paid_on' => $payroll->paid_on?->toDateString(),
            'method' => $payroll->method?->value,
            'reference' => $payroll->reference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payslip(Payslip $slip, User $viewer): array
    {
        $payroll = $slip->payroll;
        $facts = $slip->facts ?? [];

        return [
            'id' => $slip->id,
            'month' => $payroll->month->format('Y-m'),
            'status' => $payroll->status->value,
            'paid_on' => $payroll->paid_on?->toDateString(),
            'currency' => $payroll->currency,
            'user' => $slip->user?->only(['id', 'name', 'avatar_url']),
            'person_name' => $slip->person_name,
            'job_title' => $slip->job_title,
            'gross' => $slip->gross,
            'deductions' => $slip->deductions,
            'net' => $slip->net,
            'employer' => $slip->employer,
            'advance_amount' => $slip->advance_amount,
            'overtime' => $slip->overtime ?? (object) [],
            'facts' => [
                'basis' => (int) ($facts['basis'] ?? 30),
                'days' => (int) ($facts['days'] ?? 0),
                'absent_days' => (float) ($facts['absent_days'] ?? 0),
                'unpaid_days' => (float) ($facts['unpaid_days'] ?? 0),
                'reduced_days' => $facts['reduced_days'] ?? [],
                'extra_hours' => $facts['extra_hours'] ?? null,
                'late_days' => (int) ($facts['late_days'] ?? 0),
                'late_minutes' => (int) ($facts['late_minutes'] ?? 0),
                'insurance' => $facts['insurance'] ?? null,
                'insurance_wage' => $facts['insurance_wage'] ?? null,
                'yearly_taxable' => $facts['yearly_taxable'] ?? null,
                'warnings' => $facts['warnings'] ?? [],
            ],
            'lines' => $slip->lines
                ->sortBy(fn (PayslipLine $line) => [array_search($line->kind, PayslipLineKind::cases(), true), $line->id])
                ->map(fn (PayslipLine $line) => [
                    'id' => $line->id,
                    'kind' => $line->kind->value,
                    'side' => $line->kind->side(),
                    'manual' => $line->kind->isManual(),
                    'label' => $line->label,
                    'amount' => $line->amount,
                ])->values()->all(),
            'can' => ['change' => $payroll->status === PayrollStatus::Draft && $this->access->canChange($viewer, $slip->user_id)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settlement(Settlement $settlement, User $viewer): array
    {
        $runs = $this->access->runs();
        $change = $this->access->canChange($viewer, $settlement->user_id);

        return [
            'id' => $settlement->id,
            'contract_id' => $settlement->contract_id,
            'user' => $settlement->user?->only(['id', 'name', 'avatar_url']),
            'person_name' => $settlement->person_name,
            'job_title' => $settlement->job_title,
            'status' => $settlement->status->value,
            'currency' => $settlement->currency,
            'reason' => $settlement->reason->value,
            'service_from' => $settlement->service_from->toDateString(),
            'left_on' => $settlement->left_on->toDateString(),
            'excluded_days' => $settlement->excluded_days,
            'wage' => $settlement->wage,
            'award' => $settlement->award,
            'leave_days' => (float) $settlement->leave_days,
            'leave_pay' => $settlement->leave_pay,
            'lines' => $settlement->lines ?? [],
            'advances' => $settlement->advances,
            'total' => $settlement->total,
            'facts' => $settlement->facts,
            'note' => $runs ? $settlement->note : null,
            'approver' => $settlement->approver?->only(['id', 'name']),
            'approved_on' => $settlement->approved_at?->setTimezone($this->calendar->timezone())->toDateString(),
            'paid_on' => $settlement->paid_on?->toDateString(),
            'method' => $settlement->method?->value,
            'reference' => $settlement->reference,
            'can' => ['change' => $change],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rate(PayrollRate $rate): array
    {
        return [
            'id' => $rate->id,
            'scheme' => $rate->scheme->value,
            'is_tax' => $rate->scheme->isTax(),
            'effective_from' => $rate->effective_from->toDateString(),
            'data' => $rate->data,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(ErpSettings $settings): array
    {
        return [
            'country' => $settings->payroll_country,
            'day_basis' => $settings->payroll_day_basis,
            'deducts_absence' => $settings->payroll_deducts_absence,
            'pay_rules' => PayRules::for($settings),
            'wages_file' => $settings->wages_file,
            'attendance_on' => $settings->attendance_from !== null,
            'reviewer' => $settings->rates_reviewer,
            'reviewed_on' => $settings->rates_reviewed_at?->setTimezone($this->calendar->timezone())->toDateString(),
        ];
    }

    /**
     * The insurances a contract can follow here.
     *
     * @return list<string>
     */
    public function insurances(ErpSettings $settings): array
    {
        return array_map(fn (PayrollScheme $scheme) => $scheme->value, PayrollScheme::insurances($settings->payroll_country));
    }
}
