<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Enums\LeavingReason;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The end-of-service award: how long someone worked, how many months' pay
 * that earns, and how much of it their reason for leaving keeps.
 */
class ServiceAward
{
    /** Thirds, which a percent can only come close to. */
    private const THIRDS = ['33.33' => '1/3', '33.3333' => '1/3', '66.67' => '2/3', '66.6667' => '2/3'];

    /**
     * Whole years, and the days left over as a part of the year they fall
     * in. Both days count, and days that aren't service come off the end.
     *
     * @return array{years: int, days: int, exact: BigRational}
     */
    public static function length(CarbonImmutable $from, CarbonImmutable $to, int $excluded = 0): array
    {
        $from = CarbonImmutable::parse($from->toDateString(), 'UTC');
        $end = CarbonImmutable::parse($to->toDateString(), 'UTC')->addDay()->subDays($excluded);

        if ($end->lessThanOrEqualTo($from)) {
            return ['years' => 0, 'days' => 0, 'exact' => BigRational::zero()];
        }

        $years = 0;

        // One who began on 29 February has a year on the 28th.
        while ($from->addYearsNoOverflow($years + 1)->lessThanOrEqualTo($end)) {
            $years++;
        }

        $mark = $from->addYearsNoOverflow($years);
        $days = (int) round($mark->diffInDays($end));
        $whole = (int) round($mark->diffInDays($from->addYearsNoOverflow($years + 1)));

        return ['years' => $years, 'days' => $days, 'exact' => BigRational::of($years)->plus(BigRational::of($days)->dividedBy($whole))];
    }

    /**
     * @param  array<string, mixed>  $rules  the service part of PayRules
     * @return array{amount: numeric-string, months: numeric-string, percent: string, steps: list<array{years: numeric-string, months: string, amount: numeric-string}>}
     */
    public static function work(LeavingReason $reason, string $wage, BigRational $years, array $rules): array
    {
        $bands = match ($reason) {
            LeavingReason::Dismissed => [],
            // Owed only once the contract went on past five years.
            LeavingReason::LongTerm => isset($rules['long_term']) && $years->isGreaterThan(5) ? [['to' => null, 'months' => $rules['long_term']]] : [],
            LeavingReason::AfterSixty => $rules['bands'] ?? [],
            default => $rules['award'] ? $rules['bands'] ?? [] : [],
        };
        $percent = $reason === LeavingReason::Resigned ? self::share($years, $rules['resigned'] ?? []) : '100';
        $from = BigRational::zero();
        $months = BigRational::zero();
        $steps = [];

        foreach ($bands as $band) {
            $to = $band['to'] === null || $years->isLessThan(BigRational::of($band['to'])) ? $years : BigRational::of($band['to']);

            if ($to->isGreaterThan($from)) {
                $earned = $to->minus($from)->multipliedBy(BigRational::of($band['months']));
                $steps[] = ['years' => self::decimal($to->minus($from), 2), 'months' => (string) $band['months'], 'amount' => self::decimal($earned->multipliedBy(BigRational::of($wage)), 2)];
                $months = $months->plus($earned);
                $from = $to;
            }
        }

        $kept = $months->multipliedBy(BigRational::of($wage));
        $kept = isset(self::THIRDS[$percent]) ? $kept->multipliedBy(BigRational::of(self::THIRDS[$percent])) : $kept->multipliedBy(BigRational::of($percent))->dividedBy(100);

        return ['amount' => self::decimal($kept, 2), 'months' => self::decimal($months, 4), 'percent' => $percent, 'steps' => $steps];
    }

    /**
     * @param  list<array{years: string, percent: string, over?: bool}>  $steps  fewest years first
     */
    private static function share(BigRational $years, array $steps): string
    {
        $share = '0';

        foreach ($steps as $step) {
            $sign = $years->compareTo(BigRational::of($step['years']));

            if ($sign > 0 || ($sign === 0 && ! ($step['over'] ?? false))) {
                $share = (string) BigDecimal::of($step['percent'])->strippedOfTrailingZeros();
            }
        }

        return $share;
    }

    /**
     * @param  int<0, max>  $scale
     * @return numeric-string
     */
    public static function decimal(BigRational $value, int $scale): string
    {
        /** @var numeric-string */
        return (string) $value->toScale($scale, RoundingMode::HalfUp);
    }
}
