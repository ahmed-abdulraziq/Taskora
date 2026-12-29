<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Erp\Enums\AttendanceCheck;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The ERP section of one company: whether it's on, its currency and tax,
 * and what prints on its documents.
 *
 * @property int $id
 * @property int $company_id
 * @property CarbonImmutable|null $enabled_at
 * @property string $currency
 * @property bool $tax_registered
 * @property numeric-string $tax_rate
 * @property int $payment_days
 * @property int $quote_valid_days
 * @property bool $remind_clients whether clients late to pay are emailed on their own
 * @property string|null $terms
 * @property array<string, string|null>|null $legal
 * @property bool $leads_see_profit
 * @property bool $uses_stock whether it sells products and keeps their quantities
 * @property CarbonImmutable|null $locked_until
 * @property array<string, string|null>|null $account_codes the accountant's own numbers, see Accounts
 * @property CarbonImmutable|null $attendance_from null while attendance is off
 * @property int $late_grace_minutes
 * @property AttendanceCheck $attendance_check how it makes sure people are at work, see Whereabouts
 * @property list<string>|null $attendance_networks the company's own addresses, see OfficeNetwork
 * @property string|null $payroll_country whose insurance and tax rules it follows
 * @property string $payroll_day_basis 30 or calendar
 * @property bool $payroll_deducts_absence
 * @property array<string, mixed>|null $pay_rules overtime and end of service, see PayRules
 * @property array<string, string|null>|null $wages_file the company at its bank, see WagesFile
 * @property string|null $rates_reviewer
 * @property CarbonImmutable|null $rates_reviewed_at
 */
class ErpSettings extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_settings';

    protected $fillable = [
        'company_id', 'currency', 'tax_registered', 'tax_rate', 'payment_days', 'quote_valid_days',
        'terms', 'legal', 'leads_see_profit', 'uses_stock', 'locked_until', 'remind_clients', 'account_codes',
        'attendance_from', 'late_grace_minutes', 'attendance_check', 'attendance_networks',
        'payroll_country', 'payroll_day_basis', 'payroll_deducts_absence', 'pay_rules', 'wages_file',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'enabled_at' => 'immutable_datetime',
            'tax_registered' => 'boolean',
            'tax_rate' => 'decimal:2',
            'payment_days' => 'integer',
            'quote_valid_days' => 'integer',
            'remind_clients' => 'boolean',
            'legal' => 'array',
            'account_codes' => 'array',
            'leads_see_profit' => 'boolean',
            'uses_stock' => 'boolean',
            'locked_until' => 'immutable_date',
            'attendance_from' => 'immutable_date',
            'late_grace_minutes' => 'integer',
            'attendance_check' => AttendanceCheck::class,
            'attendance_networks' => 'array',
            'payroll_deducts_absence' => 'boolean',
            'pay_rules' => 'array',
            'wages_file' => 'array',
            'rates_reviewed_at' => 'immutable_datetime',
        ];
    }

    public function isEnabled(): bool
    {
        return $this->enabled_at !== null;
    }

    /**
     * The tax rate of a line whose item doesn't set one: none at all when
     * the company isn't registered for tax.
     *
     * @return numeric-string
     */
    public function defaultTaxRate(): string
    {
        return $this->tax_registered ? $this->tax_rate : '0.00';
    }
}
