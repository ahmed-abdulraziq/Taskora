<?php

namespace App\Domain\Erp\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Exact decimal arithmetic for amounts, kept as strings such as "115.00".
 * Halves round away from zero, the way tax authorities round.
 */
class Money
{
    public static function of(BigDecimal|string|int|float|null $value): BigDecimal
    {
        // A float only gets here from JSON or a database sum: through a
        // string, so 0.1 stays 0.1.
        return $value instanceof BigDecimal ? $value : BigDecimal::of((string) ($value ?? 0));
    }

    /**
     * @param  int<0, max>  $scale
     * @return numeric-string
     */
    public static function round(BigDecimal|string|int|float|null $value, int $scale = 2): string
    {
        /** @var numeric-string $rounded */
        $rounded = (string) self::of($value)->toScale($scale, RoundingMode::HalfUp);

        return $rounded;
    }

    /**
     * @return numeric-string
     */
    public static function times(BigDecimal|string|int|float|null $a, BigDecimal|string|int|float|null $b): string
    {
        return self::round(self::of($a)->multipliedBy(self::of($b)));
    }

    /**
     * $percent of $amount.
     *
     * @return numeric-string
     */
    public static function percent(BigDecimal|string|int|float|null $amount, BigDecimal|string|int|float|null $percent): string
    {
        return self::round(self::of($amount)->multipliedBy(self::of($percent))->dividedBy(100, 6, RoundingMode::HalfUp));
    }

    /**
     * @param  iterable<BigDecimal|string|int|float|null>  $values
     * @return numeric-string
     */
    public static function sum(iterable $values): string
    {
        $total = BigDecimal::zero();

        foreach ($values as $value) {
            $total = $total->plus(self::of($value));
        }

        return self::round($total);
    }

    /**
     * @return numeric-string
     */
    public static function minus(BigDecimal|string|int|float|null $a, BigDecimal|string|int|float|null $b): string
    {
        return self::round(self::of($a)->minus(self::of($b)));
    }

    public static function compare(BigDecimal|string|int|float|null $a, BigDecimal|string|int|float|null $b): int
    {
        return self::of($a)->compareTo(self::of($b));
    }

    /**
     * Seconds as hours with two decimals, what a line bills.
     *
     * @return numeric-string
     */
    public static function hours(int $seconds): string
    {
        return self::round(BigDecimal::of($seconds)->dividedBy(3600, 6, RoundingMode::HalfUp));
    }

    /**
     * For people to read: 12,345.60 SAR.
     */
    public static function format(string|int|float|null $amount, string $currency): string
    {
        return number_format((float) self::round($amount), 2).' '.$currency;
    }
}
