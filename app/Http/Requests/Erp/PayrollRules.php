<?php

namespace App\Http\Requests\Erp;

use App\Domain\Erp\Actions\ManageContract;
use App\Domain\Erp\Enums\ContractKind;
use App\Domain\Erp\Enums\LeavingReason;
use App\Domain\Erp\Enums\OvertimeKind;
use App\Domain\Erp\Enums\PaymentMethod;
use App\Domain\Erp\Enums\PayrollScheme;
use App\Domain\Erp\Support\WagesFile;
use App\Domain\Files\Support\PrivateUploads;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Validation shared by the web and API controllers of contracts and
 * payroll.
 */
class PayrollRules
{
    private const DAY = ['date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'];

    private const AMOUNT = ['numeric', 'decimal:0,2', 'min:0', 'max:99999999'];

    private const PERCENT = ['numeric', 'decimal:0,4', 'min:0', 'max:100'];

    /**
     * @return array<string, mixed>
     */
    public static function contract(): array
    {
        return [
            'kind' => ['required', Rule::enum(ContractKind::class)],
            'job_title' => ['nullable', 'string', 'max:160'],
            'starts_on' => ['required', ...self::DAY],
            'ends_on' => ['nullable', ...self::DAY, 'after_or_equal:starts_on'],
            'probation_ends_on' => ['nullable', ...self::DAY, 'after_or_equal:starts_on'],
            'basic' => ['required', ...self::AMOUNT, 'gt:0'],
            'housing' => ['nullable', ...self::AMOUNT],
            'transport' => ['nullable', ...self::AMOUNT],
            'other' => ['nullable', ...self::AMOUNT],
            'insurance' => ['nullable', Rule::enum(PayrollScheme::class)],
            'insurance_wage' => ['nullable', ...self::AMOUNT],
            'taxed' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function end(): array
    {
        return ['ends_on' => ['required', ...self::DAY], 'reason' => ['nullable', 'string', 'max:500']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function upload(): array
    {
        return ['file' => ['required', 'file', 'mimes:'.implode(',', PrivateUploads::MIMES)]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function employeeFile(): array
    {
        return [
            'id_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
            'id_expires_on' => ['nullable', ...self::DAY],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'iban' => ['nullable', 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_string($value) || ! ManageContract::isIban($value)) {
                    $fail(__('erp.errors.iban'));
                }
            }],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function month(): array
    {
        return ['month' => ['required', 'date_format:Y-m', 'after:1999-12', 'before:2100-01']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function line(): array
    {
        return [
            'kind' => ['required', Rule::in(['addition', 'deduction'])],
            'label' => ['required', 'string', 'max:160'],
            'amount' => ['required', ...self::AMOUNT, 'gt:0'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function advance(): array
    {
        return ['amount' => ['present', 'nullable', ...self::AMOUNT]];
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
     * Hours of overtime by kind.
     *
     * @return array<string, mixed>
     */
    public static function overtime(): array
    {
        return array_fill_keys(array_column(OvertimeKind::cases(), 'value'), ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:744']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function settlement(): array
    {
        return [
            'reason' => ['required', Rule::enum(LeavingReason::class)],
            'service_from' => ['required', 'date_format:Y-m-d', 'after:1949-12-31', 'before:2100-01-01'],
            'excluded_days' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'leave_days' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999'],
            'lines' => ['nullable', 'array', 'max:20'],
            'lines.*.kind' => ['required', Rule::in(['addition', 'deduction'])],
            'lines.*.label' => ['required', 'string', 'max:160'],
            'lines.*.amount' => ['required', ...self::AMOUNT, 'gt:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * How overtime and the end of service are worked out.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $percent = ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:1000'];
        $months = ['numeric', 'decimal:0,2', 'min:0', 'max:12'];

        return [
            'overtime' => ['required', 'array:hours,base,day,night,rest'],
            'overtime.hours' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:24'],
            'overtime.base' => ['required', Rule::in(['basic', 'gross'])],
            'overtime.day' => $percent,
            'overtime.night' => $percent,
            'overtime.rest' => $percent,
            'service' => ['required', 'array'],
            'service.award' => ['required', 'boolean'],
            'service.base' => ['required', Rule::in(['basic', 'gross'])],
            'service.bands' => ['nullable', 'required_if_accepted:service.award', 'array', 'max:10'],
            'service.bands.*.to' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:80'],
            'service.bands.*.months' => ['required', ...$months],
            'service.resigned' => ['nullable', 'array', 'max:10'],
            'service.resigned.*.years' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:80'],
            'service.resigned.*.percent' => ['required', ...self::PERCENT],
            'service.resigned.*.over' => ['nullable', 'boolean'],
            'service.long_term' => ['nullable', ...$months],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function wagesFile(): array
    {
        return [
            'bank' => ['required', Rule::in(array_values(array_unique(WagesFile::BANKS)))],
            'account' => ['required', 'string', 'max:50', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_string($value) || ! ManageContract::isIban($value) || ! str_starts_with(ManageContract::plainIban($value), 'SA')) {
                    $fail(__('erp.errors.iban'));
                }
            }],
            'establishment' => ['required', 'regex:/^\d{1,10}$/'],
            'labor_id' => ['required', 'regex:/^\d{2,15}$/'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function valueDate(): array
    {
        return ['day' => ['required', ...self::DAY]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        return [
            'country' => ['nullable', Rule::in(PayrollScheme::COUNTRIES)],
            'day_basis' => ['required', Rule::in(['30', 'calendar'])],
            'deducts_absence' => ['required', 'boolean'],
        ];
    }

    /**
     * An insurance's rates, or a tax's when the scheme is one.
     *
     * @return array<string, mixed>
     */
    public static function rate(?string $scheme): array
    {
        $common = ['scheme' => ['required', Rule::enum(PayrollScheme::class)], 'effective_from' => ['required', ...self::DAY]];

        if (PayrollScheme::tryFrom((string) $scheme)?->isTax()) {
            return [
                ...$common,
                'exemption' => ['required', ...self::AMOUNT],
                'levy' => ['required', ...self::PERCENT],
                'brackets' => ['required', 'array', 'min:1', 'max:15'],
                'brackets.*.to' => ['nullable', ...self::AMOUNT, 'gt:0'],
                'brackets.*.percent' => ['required', ...self::PERCENT],
                'floors' => ['nullable', 'array', 'max:15'],
                'floors.*.over' => ['required', ...self::AMOUNT],
                'floors.*.percent' => ['required', ...self::PERCENT],
            ];
        }

        return [
            ...$common,
            'employee' => ['required', ...self::PERCENT],
            'employer' => ['required', ...self::PERCENT],
            'min' => ['nullable', ...self::AMOUNT],
            'max' => ['nullable', ...self::AMOUNT, 'gt:0'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function review(): array
    {
        return ['reviewer' => ['required', 'string', 'max:120']];
    }
}
