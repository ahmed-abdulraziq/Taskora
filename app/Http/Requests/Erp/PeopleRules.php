<?php

namespace App\Http\Requests\Erp;

use App\Domain\Calendar\Support\WorkHours;
use App\Domain\Erp\Actions\ManageAdvance;
use App\Domain\Erp\Enums\AdvanceStatus;
use App\Domain\Erp\Enums\LeavePart;
use App\Domain\Erp\Enums\LeaveStatus;
use App\Domain\Erp\Enums\PaymentMethod;
use App\Domain\Erp\Enums\RepaymentMethod;
use BackedEnum;
use Illuminate\Validation\Rule;

/**
 * Validation shared by the web and API controllers of the ERP's people
 * part: leave, attendance and advances.
 */
class PeopleRules
{
    private const DAY = ['date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'];

    private const MONTH = ['date_format:Y-m', 'after:1999-12', 'before:2100-01'];

    private const AMOUNT = ['numeric', 'decimal:0,2', 'gt:0', 'max:999999999'];

    /**
     * @return array<string, mixed>
     */
    public static function leave(): array
    {
        return [
            // For whoever runs leave: written down for this person.
            'user_id' => ['nullable', 'integer'],
            'leave_type_id' => ['required', 'integer'],
            'starts_on' => ['required', ...self::DAY],
            'ends_on' => ['required', ...self::DAY, 'after_or_equal:starts_on'],
            'part' => ['nullable', Rule::enum(LeavePart::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function leaveFilters(): array
    {
        return self::filters(LeaveStatus::class);
    }

    /**
     * @return array<string, mixed>
     */
    public static function advanceFilters(): array
    {
        return self::filters(AdvanceStatus::class);
    }

    /**
     * @return array<string, mixed>
     */
    public static function leaveType(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'paid' => ['nullable', 'boolean'],
            'pay_steps' => ['nullable', 'array', 'max:6'],
            'pay_steps.*.days' => ['required', 'integer', 'min:1', 'max:366'],
            'pay_steps.*.percent' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'yearly_days' => ['nullable', 'numeric', 'multiple_of:0.5', 'min:0', 'max:366'],
            'counts_weekends' => ['nullable', 'boolean'],
            'parent_id' => ['nullable', 'integer'],
            'archived' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function allowance(): array
    {
        return [
            'user_id' => ['required', 'integer'],
            'leave_type_id' => ['required', 'integer'],
            'year' => ['required', 'integer', 'min:2000', 'max:2099'],
            'days' => ['nullable', 'numeric', 'multiple_of:0.5', 'min:0', 'max:366'],
            'adjustment' => ['nullable', 'numeric', 'multiple_of:0.5', 'min:-366', 'max:366'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function year(): array
    {
        return ['year' => ['nullable', 'integer', 'min:2000', 'max:2099']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function attendance(): array
    {
        return [
            'day' => ['required', ...self::DAY],
            'in' => ['required', 'regex:'.WorkHours::PATTERN],
            'out' => ['nullable', 'regex:'.WorkHours::PATTERN],
            'note' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function attendanceFilters(): array
    {
        return [
            'view' => ['nullable', Rule::in(['mine', 'team'])],
            'month' => ['nullable', ...self::MONTH],
            'user' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function attendanceSettings(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'late_grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function advance(bool $withReason = true): array
    {
        return [
            'amount' => ['required', ...self::AMOUNT],
            'installments' => ['required', 'integer', 'min:1', 'max:'.ManageAdvance::MAX_INSTALLMENTS],
            'first_month' => ['required', ...self::MONTH, 'after_or_equal:'.now()->subMonth()->format('Y-m')],
            ...($withReason ? ['reason' => ['nullable', 'string', 'max:500']] : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payout(): array
    {
        return [
            'paid_on' => ['required', ...self::DAY, 'before_or_equal:tomorrow'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function repayment(): array
    {
        return [
            'amount' => ['required', ...self::AMOUNT],
            'repaid_on' => ['required', ...self::DAY, 'before_or_equal:tomorrow'],
            'method' => ['required', Rule::enum(RepaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function note(bool $required = true): array
    {
        return ['note' => [$required ? 'required' : 'nullable', 'string', 'max:500']];
    }

    /**
     * @param  class-string<BackedEnum>  $statuses
     * @return array<string, mixed>
     */
    private static function filters(string $statuses): array
    {
        return [
            'view' => ['nullable', Rule::in(['mine', 'review', 'all'])],
            'status' => ['nullable', Rule::enum($statuses)],
        ];
    }
}
