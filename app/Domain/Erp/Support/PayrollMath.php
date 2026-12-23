<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Models\Contract;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The sums behind a payslip, with nothing read or saved: which days of a
 * month each contract pays for, insurance, and yearly tax by the month.
 */
class PayrollMath
{
    /**
     * The part of the month each contract covers, in days out of $basis.
     *
     * With a 30-day basis a whole month is 30 days, whatever its length,
     * even when two contracts share it: the later one takes what is left.
     *
     * @param  iterable<Contract>  $contracts  in order, never overlapping
     * @return list<array{contract: Contract, from: string, to: string, days: int}>
     */
    public static function segments(iterable $contracts, CarbonImmutable $month, int $basis): array
    {
        $first = $month->startOfMonth()->toDateString();
        $last = $month->endOfMonth()->toDateString();
        $segments = [];
        $covered = 0;

        foreach ($contracts as $contract) {
            $from = max($first, $contract->starts_on->toDateString());
            $to = min($last, $contract->ends_on?->toDateString() ?? $last);

            if ($from <= $to) {
                $days = (int) round(CarbonImmutable::parse($from, 'UTC')->diffInDays(CarbonImmutable::parse($to, 'UTC'))) + 1;
                $segments[] = ['contract' => $contract, 'from' => $from, 'to' => $to, 'days' => $days];
                $covered += $days;
            }
        }

        $whole = $covered >= $month->daysInMonth;
        $left = $basis;

        foreach ($segments as $i => $segment) {
            $isLast = $i === count($segments) - 1;
            $segments[$i]['days'] = $whole && $isLast ? $left : min($segment['days'], $left);
            $left -= $segments[$i]['days'];
        }

        return $segments;
    }

    /**
     * $days out of $basis of a monthly amount, not rounded yet.
     */
    public static function share(BigDecimal|string $monthly, BigDecimal|string|int|float $days, int $basis): BigDecimal
    {
        return Money::of($monthly)->multipliedBy(Money::of($days))->dividedBy($basis, 8, RoundingMode::HalfUp);
    }

    /**
     * The wage insurance is worked out on, inside the rate's limits.
     *
     * @param  array<string, mixed>  $rate
     * @return numeric-string
     */
    public static function insuredWage(Contract $contract, array $rate): string
    {
        $wage = Money::of($contract->insurance_wage
            ?? (($rate['base'] ?? 'gross') === 'basic_housing' ? Money::sum([$contract->basic, $contract->housing]) : $contract->gross()));

        if (isset($rate['min']) && $wage->isLessThan(Money::of($rate['min']))) {
            $wage = Money::of($rate['min']);
        }

        if (isset($rate['max']) && $wage->isGreaterThan(Money::of($rate['max']))) {
            $wage = Money::of($rate['max']);
        }

        return Money::round($wage);
    }

    /**
     * How much of the month insurance is owed for, as [part, whole]. Some
     * go by the day. Others take whole months: none for the month someone
     * begins in, unless on its first day, and all of the one they leave in.
     *
     * @param  array<string, mixed>  $rate
     * @param  list<array{contract: Contract, from: string, to: string, days: int}>  $segments
     * @return array{int, int}
     */
    public static function insuredShare(array $rate, array $segments, int $basis): array
    {
        if (($rate['partial'] ?? 'days') === 'months') {
            return [$segments !== [] && str_ends_with($segments[0]['from'], '-01') ? 1 : 0, 1];
        }

        return [array_sum(array_column($segments, 'days')), $basis];
    }

    /**
     * @param  array{int, int}  $share
     * @return numeric-string
     */
    public static function insurance(string $wage, string $percent, array $share): string
    {
        return Money::round(Money::of($wage)->multipliedBy(Money::of($percent))->multipliedBy($share[0])->dividedBy(100 * $share[1], 8, RoundingMode::HalfUp));
    }

    /**
     * What a year at this month's pay is taxed on: twelve months, less
     * the exemption, down to a whole ten.
     *
     * @param  array<string, mixed>  $table
     * @return numeric-string
     */
    public static function yearlyTaxable(string $monthly, array $table): string
    {
        $year = Money::of($monthly)->multipliedBy(12)->minus(Money::of($table['exemption'] ?? 0));

        return $year->isNegativeOrZero() ? '0.00' : Money::round($year->dividedBy(10, 0, RoundingMode::Down)->multipliedBy(10));
    }

    /**
     * A year's tax. Each band is charged at its own percent, or at the
     * lowest one left to an income this high.
     *
     * @param  array<string, mixed>  $table
     * @return numeric-string
     */
    public static function yearlyTax(string $taxable, array $table): string
    {
        $income = Money::of($taxable);
        $floor = BigDecimal::zero();

        foreach ($table['floors'] ?? [] as $step) {
            if ($income->isGreaterThan(Money::of($step['over'])) && Money::of($step['percent'])->isGreaterThan($floor)) {
                $floor = Money::of($step['percent']);
            }
        }

        $tax = BigDecimal::zero();
        $from = BigDecimal::zero();

        foreach ($table['brackets'] ?? [] as $band) {
            if ($income->isLessThanOrEqualTo($from)) {
                break;
            }

            $to = $band['to'] === null || $income->isLessThan(Money::of($band['to'])) ? $income : Money::of($band['to']);
            $percent = Money::of($band['percent']);
            $tax = $tax->plus($to->minus($from)->multipliedBy($percent->isLessThan($floor) ? $floor : $percent));
            $from = $to;
        }

        return Money::round($tax->dividedBy(100, 8, RoundingMode::HalfUp));
    }

    /**
     * @param  array<string, mixed>  $table
     * @return numeric-string
     */
    public static function monthlyTax(string $monthly, array $table): string
    {
        return Money::round(Money::of(self::yearlyTax(self::yearlyTaxable($monthly, $table), $table))->dividedBy(12, 8, RoundingMode::HalfUp));
    }
}
