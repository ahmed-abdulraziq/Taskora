<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Models\ErpSettings;

/**
 * What an hour of overtime and a year of service are worth, by country.
 * Like the rates in PayrollDefaults, a starting point the company edits
 * and an accountant checks.
 *
 * Read on 23 December 2026. Saudi Arabia, from hrsd.gov.sa: article 107
 * (the hour's pay and half of the basic one, with every hour on days off
 * and holidays counted as overtime) and articles 84 and 85 (half a month
 * for each of the first five years and a month after, on the last wage; a
 * third, two thirds or all of it to whoever resigns). Egypt, from the text
 * of law 14/2025: article 121 (35% by day, 70% by night, a day's pay more
 * on the rest day), 154 (a month a year when the company ends a fixed-term
 * contract past five years) and 172 (service past sixty). Others leaving
 * in Egypt have their pension instead of an award.
 */
class PayRules
{
    /** A leave day's worth, whatever the month: the wage over 30. */
    public const LEAVE_BASIS = 30;

    /**
     * overtime: hours in a day, what the extra percent is of (basic or
     * gross), and that percent by OvertimeKind.
     * service: whether whoever leaves gets an award at all, what it's
     * worked out on, months a year in bands up
     * to a year, the share of whoever resigns after so many years ("over"
     * for more than, not at least), and months a year for LongTerm.
     *
     * @return array{overtime: array<string, mixed>, service: array<string, mixed>}
     */
    public static function defaults(?string $country): array
    {
        $bands = [['to' => '5', 'months' => '0.5'], ['to' => null, 'months' => '1']];

        return match ($country) {
            'SA' => [
                'overtime' => ['hours' => '8', 'base' => 'basic', 'day' => '50', 'night' => '50', 'rest' => '50'],
                'service' => [
                    'award' => true,
                    'base' => 'gross',
                    'bands' => $bands,
                    'resigned' => [
                        ['years' => '2', 'percent' => '33.3333', 'over' => false],
                        ['years' => '5', 'percent' => '66.6667', 'over' => true],
                        ['years' => '10', 'percent' => '100', 'over' => false],
                    ],
                    'long_term' => null,
                ],
            ],
            'EG' => [
                'overtime' => ['hours' => '8', 'base' => 'gross', 'day' => '35', 'night' => '70', 'rest' => '100'],
                'service' => ['award' => false, 'base' => 'gross', 'bands' => $bands, 'resigned' => [], 'long_term' => '1'],
            ],
            default => [
                'overtime' => ['hours' => '8', 'base' => 'gross', 'day' => '0', 'night' => '0', 'rest' => '0'],
                'service' => ['award' => false, 'base' => 'gross', 'bands' => [], 'resigned' => [], 'long_term' => null],
            ],
        };
    }

    /**
     * @return array{overtime: array<string, mixed>, service: array<string, mixed>}
     */
    public static function for(ErpSettings $settings): array
    {
        /** @var array{overtime: array<string, mixed>, service: array<string, mixed>} */
        return $settings->pay_rules ?? self::defaults($settings->payroll_country);
    }
}
