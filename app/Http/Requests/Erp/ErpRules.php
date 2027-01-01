<?php

namespace App\Http\Requests\Erp;

use App\Domain\Erp\Actions\RepeatStatement;
use App\Domain\Erp\Actions\SaveDocument;
use App\Domain\Erp\Enums\DocumentStatus;
use App\Domain\Erp\Enums\ExpenseCategory;
use App\Domain\Erp\Enums\ExpenseStatus;
use App\Domain\Erp\Enums\ItemKind;
use App\Domain\Erp\Enums\PaymentMethod;
use App\Domain\Erp\Enums\StatementCovers;
use App\Domain\Erp\Queries\UnbilledWork;
use App\Domain\Erp\Support\Accounts;
use App\Domain\Erp\Support\Erp;
use App\Domain\Erp\Support\ExpenseReceipts;
use App\Domain\Tasks\Enums\RepeatFrequency;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use Illuminate\Validation\Rule;

/**
 * Validation shared by the web and API ERP controllers.
 */
class ErpRules
{
    private const MONEY = ['numeric', 'decimal:0,2', 'min:0', 'max:999999999'];

    private const PERCENT = ['numeric', 'decimal:0,2', 'min:0', 'max:100'];

    private const DAY = ['date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'];

    /**
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        return [
            'currency' => ['sometimes', Rule::in(Erp::CURRENCIES)],
            'tax_registered' => ['sometimes', 'boolean'],
            'tax_rate' => ['sometimes', ...self::PERCENT],
            'payment_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'quote_valid_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'terms' => ['sometimes', 'nullable', 'string', 'max:5000'],
            ...self::legal(),
            'leads_see_profit' => ['sometimes', 'boolean'],
            'uses_stock' => ['sometimes', 'boolean'],
            'remind_clients' => ['sometimes', 'boolean'],
            'account_codes' => ['sometimes', 'nullable', 'array:'.implode(',', array_keys(Accounts::DEFAULTS))],
            'account_codes.*' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9.\-\/]+$/'],
            'locked_until' => ['sometimes', 'nullable', ...self::DAY, 'before_or_equal:today'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function client(): array
    {
        return [
            ...self::legal(),
            'payment_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function legal(): array
    {
        return [
            'legal' => ['sometimes', 'nullable', 'array:'.implode(',', Erp::LEGAL_FIELDS)],
            'legal.legal_name' => ['nullable', 'string', 'max:200'],
            // Saudi VAT numbers are 15 digits, Egyptian ones 9; others vary.
            'legal.tax_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'legal.registration_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\- ]+$/'],
            'legal.building' => ['nullable', 'string', 'max:20'],
            'legal.street' => ['nullable', 'string', 'max:120'],
            'legal.district' => ['nullable', 'string', 'max:120'],
            'legal.city' => ['nullable', 'string', 'max:80'],
            'legal.postal_code' => ['nullable', 'string', 'max:12'],
            'legal.country' => ['nullable', 'string', 'size:2', 'alpha:ascii'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function item(): array
    {
        return [
            'kind' => ['required', Rule::enum(ItemKind::class)],
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['nullable', 'string', 'max:60'],
            'unit' => ['nullable', 'string', 'max:30'],
            'price' => ['required', ...self::MONEY],
            'tax_rate' => ['nullable', ...self::PERCENT],
            'description' => ['nullable', 'string', 'max:1000'],
            'tracks_stock' => ['sometimes', 'boolean'],
            'low_at' => ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:9999999'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function billRate(): array
    {
        return [
            'target' => ['required', Rule::in(['default', 'project', 'client', 'person'])],
            'target_id' => ['nullable', 'required_unless:target,default', 'integer'],
            'hourly_rate' => ['required', ...self::MONEY],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function costRate(): array
    {
        return [
            'user_id' => ['required', 'integer'],
            'hourly_cost' => ['required', ...self::MONEY],
            'effective_from' => ['required', ...self::DAY],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function document(): array
    {
        return [
            'client_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:200'],
            'language' => ['sometimes', Rule::in(['ar', 'en'])],
            'issued_on' => ['nullable', ...self::DAY],
            'due_on' => ['nullable', ...self::DAY],
            'discount_percent' => ['sometimes', ...self::PERCENT],
            'notes' => ['nullable', 'string', 'max:5000'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'lines' => ['sometimes', 'array', 'max:'.SaveDocument::MAX_LINES],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.project_id' => ['nullable', 'integer'],
            'lines.*.description' => ['required', 'string', 'max:1000'],
            'lines.*.unit' => ['nullable', 'string', 'max:30'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:9999999'],
            'lines.*.unit_price' => ['required', ...self::MONEY],
            'lines.*.tax_rate' => ['nullable', ...self::PERCENT],
        ];
    }

    /**
     * A statement that comes back: the next one's day, how often, and
     * which months each says it covers.
     *
     * @return array<string, mixed>
     */
    public static function repeat(): array
    {
        return [
            'frequency' => ['required', Rule::enum(RepeatFrequency::class)->only(RepeatStatement::FREQUENCIES)],
            'starts_on' => ['required', ...self::DAY, 'after:'.app(CompanyCalendar::class)->today()->toDateString()],
            'ends_on' => ['nullable', ...self::DAY, 'after_or_equal:starts_on'],
            'covers' => ['nullable', Rule::enum(StatementCovers::class)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function documentFilters(): array
    {
        return [
            'status' => ['nullable', Rule::enum(DocumentStatus::class)],
            'client_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function unbilled(bool $required = true): array
    {
        $need = $required ? 'required' : 'nullable';

        return [
            'client_id' => [$need, 'integer'],
            'project_id' => ['nullable', 'integer'],
            'from' => ['nullable', ...self::DAY],
            'to' => [$need, ...self::DAY, 'after_or_equal:from'],
            'group_by' => ['nullable', Rule::in(UnbilledWork::GROUPS)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function build(): array
    {
        return [
            'include_expenses' => ['nullable', 'boolean'],
            'language' => ['nullable', Rule::in(['ar', 'en'])],
        ];
    }

    /**
     * The validated input the way BuildStatement takes it.
     *
     * @param  array<string, mixed>  $data
     * @return array{client_id: int, project_id: int|null, from: string|null, to: string, group_by: string|null, include_expenses: bool, language: string|null}
     */
    public static function statement(array $data): array
    {
        return [
            'client_id' => (int) $data['client_id'],
            'project_id' => isset($data['project_id']) ? (int) $data['project_id'] : null,
            'from' => $data['from'] ?? null,
            'to' => (string) $data['to'],
            'group_by' => $data['group_by'] ?? null,
            'include_expenses' => (bool) ($data['include_expenses'] ?? true),
            'language' => $data['language'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payment(): array
    {
        return [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'paid_on' => ['required', ...self::DAY],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function expense(): array
    {
        return [
            'project_id' => ['nullable', 'integer'],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'vendor' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'tax_amount' => ['nullable', ...self::MONEY],
            'spent_on' => ['required', ...self::DAY, 'before_or_equal:tomorrow'],
            'billable' => ['nullable', 'boolean'],
            'reimbursable' => ['nullable', 'boolean'],
            // The size is checked against the company's own limit too.
            'receipt' => ['nullable', 'file', 'mimes:'.implode(',', ExpenseReceipts::MIMES), 'max:20480'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function expenseFilters(): array
    {
        return [
            'view' => ['nullable', Rule::in(['mine', 'review', 'all'])],
            'status' => ['nullable', Rule::enum(ExpenseStatus::class)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function period(): array
    {
        return [
            'from' => ['nullable', ...self::DAY],
            'to' => ['nullable', ...self::DAY, 'after_or_equal:from'],
        ];
    }
}
