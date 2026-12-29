<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Enums\PayrollScheme;
use Illuminate\Support\Facades\DB;

/**
 * The insurance and tax rates a company's payroll starts with, by its
 * country. They are a starting point for an accountant to check: Taskora
 * says so until someone writes down that one did.
 *
 * Read on 23 December 2026. Saudi Arabia: gosi.gov.sa for the pension
 * (9% each), the 2% for hazards and the SAR 45,000 ceiling; the 0.75% for
 * unemployment (SANED), the SAR 1,500 floor and the steps for people first
 * insured since July 2024 come from payroll guides. Contributions go by
 * the day since February 2022. Egypt: the 2027 pension rates and wage
 * limits as the authority announced them on 22 December 2026, the other
 * branches from payroll guides, article 115 of law 148/2019 for the first
 * and last month, and the tax bands of law 7/2024.
 */
class PayrollDefaults
{
    /**
     * Adds what is missing, and leaves what the company already has.
     */
    public static function add(int $companyId, string $country): void
    {
        $country = strtoupper($country);

        if (! in_array($country, PayrollScheme::COUNTRIES, true)) {
            return;
        }

        $now = now();

        foreach (PayrollScheme::of($country) as $scheme) {
            if (DB::table('erp_payroll_rates')->where('company_id', $companyId)->where('scheme', $scheme->value)->exists()) {
                continue;
            }

            foreach (self::rates($scheme) as $from => $data) {
                DB::table('erp_payroll_rates')->insert([
                    'company_id' => $companyId,
                    'scheme' => $scheme->value,
                    'effective_from' => $from,
                    'data' => json_encode($data),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        DB::table('erp_settings')->where('company_id', $companyId)->whereNull('payroll_country')->update(['payroll_country' => $country]);
        DB::table('erp_settings')->where('company_id', $companyId)->whereNull('pay_rules')->update(['pay_rules' => json_encode(PayRules::defaults($country))]);
    }

    /**
     * @return array<string, array<string, mixed>> by the day each begins
     */
    public static function rates(PayrollScheme $scheme): array
    {
        $saudi = fn (string $employee, string $employer, ?string $min = '1500') => [
            'employee' => $employee, 'employer' => $employer, 'min' => $min, 'max' => '45000', 'base' => 'basic_housing', 'partial' => 'days',
        ];
        $egypt = fn (string $employee, string $employer, string $min, string $max) => [
            'employee' => $employee, 'employer' => $employer, 'min' => $min, 'max' => $max, 'base' => 'gross', 'partial' => 'months',
        ];

        return match ($scheme) {
            PayrollScheme::SaudiBefore => ['2024-01-01' => $saudi('9.75', '11.75')],
            PayrollScheme::SaudiNew => [
                '2024-07-01' => $saudi('9.75', '11.75'),
                '2025-07-01' => $saudi('10.25', '12.25'),
                '2026-07-01' => $saudi('10.75', '12.75'),
                '2027-07-01' => $saudi('11.25', '13.25'),
                '2028-07-01' => $saudi('11.75', '13.75'),
            ],
            PayrollScheme::SaudiForeign => ['2024-01-01' => $saudi('0', '2', null)],
            PayrollScheme::EgyptInsurance => [
                '2026-01-01' => $egypt('11', '18.75', '2700', '16700'),
                '2027-01-01' => $egypt('11.5', '19.25', '3200', '19300'),
            ],
            PayrollScheme::EgyptTax => ['2024-03-01' => [
                'exemption' => '20000',
                'levy' => '0.05',
                'brackets' => [
                    ['to' => '40000', 'percent' => '0'],
                    ['to' => '55000', 'percent' => '10'],
                    ['to' => '70000', 'percent' => '15'],
                    ['to' => '200000', 'percent' => '20'],
                    ['to' => '400000', 'percent' => '22.5'],
                    ['to' => '1200000', 'percent' => '25'],
                    ['to' => null, 'percent' => '27.5'],
                ],
                // Past each of these the lower bands stop applying.
                'floors' => [
                    ['over' => '600000', 'percent' => '10'],
                    ['over' => '700000', 'percent' => '15'],
                    ['over' => '800000', 'percent' => '20'],
                    ['over' => '900000', 'percent' => '22.5'],
                    ['over' => '1200000', 'percent' => '25'],
                ],
            ]],
        };
    }
}
