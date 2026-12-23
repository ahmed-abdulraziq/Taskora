<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Enums\ExpenseCategory;
use App\Domain\Erp\Enums\PaymentMethod;
use App\Domain\Erp\Enums\RepaymentMethod;
use App\Domain\Erp\Models\ErpSettings;

/**
 * The accounts the journal is written in, each with a number to start
 * from. A company puts its accountant's own numbers in place of them.
 */
class Accounts
{
    public const DEFAULTS = [
        'cash' => '1010',
        'bank' => '1020',
        'receivables' => '1100',
        'inventory' => '1200',
        'shipping' => '1210',
        'advances' => '1300',
        'input_tax' => '1400',
        'suppliers' => '2100',
        'staff_expenses' => '2200',
        'salaries_payable' => '2210',
        'insurance_payable' => '2300',
        'income_tax' => '2310',
        'output_tax' => '2400',
        'opening' => '3900',
        'sales' => '4000',
        'cost_of_goods' => '5000',
        'materials_used' => '5050',
        'stock_losses' => '5100',
        'salaries' => '5200',
        'employer_insurance' => '5210',
        'end_of_service' => '5220',
        'expense_travel' => '5301',
        'expense_meals' => '5302',
        'expense_software' => '5303',
        'expense_equipment' => '5304',
        'expense_materials' => '5305',
        'expense_subcontractor' => '5306',
        'expense_office' => '5307',
        'expense_marketing' => '5308',
        'expense_fees' => '5309',
        'expense_other' => '5310',
    ];

    /**
     * @return array<string, string>
     */
    public static function codes(ErpSettings $settings): array
    {
        return [...self::DEFAULTS, ...array_filter(array_intersect_key($settings->account_codes ?? [], self::DEFAULTS), filled(...))];
    }

    public static function name(string $account): string
    {
        return (string) __('erp.accounts.'.$account);
    }

    public static function expense(ExpenseCategory $category): string
    {
        return 'expense_'.$category->value;
    }

    /** Where money paid this way comes from or goes to. */
    public static function money(PaymentMethod|RepaymentMethod|null $method): string
    {
        return $method?->value === 'cash' ? 'cash' : 'bank';
    }
}
