<?php

namespace App\Domain\Erp\Support;

/**
 * Adds a document up: each line's net is rounded on its own, the discount
 * is taken off each tax rate's share, and tax is worked out once per rate
 * on what is left. This is the order e-invoices use, so the same lines
 * give the same total once they become one.
 */
class DocumentTotals
{
    /**
     * @param  iterable<array{quantity: string|int|float, unit_price: string|int|float, tax_rate: string|int|float}>  $lines
     * @return array{subtotal: numeric-string, discount_total: numeric-string, net_total: numeric-string, tax_total: numeric-string, total: numeric-string, tax_breakdown: list<array{rate: numeric-string, taxable: numeric-string, tax: numeric-string}>}
     */
    public static function of(iterable $lines, string|int|float $discountPercent = 0): array
    {
        $byRate = [];

        foreach ($lines as $line) {
            $rate = Money::round($line['tax_rate']);
            $byRate['r'.$rate] ??= ['rate' => $rate, 'nets' => []];
            $byRate['r'.$rate]['nets'][] = Money::times($line['quantity'], $line['unit_price']);
        }

        $breakdown = [];
        $subtotal = $discount = '0';

        foreach ($byRate as ['rate' => $rate, 'nets' => $nets]) {
            $net = Money::sum($nets);
            $off = Money::percent($net, $discountPercent);
            $taxable = Money::minus($net, $off);
            $subtotal = Money::sum([$subtotal, $net]);
            $discount = Money::sum([$discount, $off]);
            $breakdown[] = ['rate' => $rate, 'taxable' => $taxable, 'tax' => Money::percent($taxable, $rate)];
        }

        usort($breakdown, fn (array $a, array $b) => Money::compare($b['rate'], $a['rate']));
        $netTotal = Money::minus($subtotal, $discount);
        $tax = Money::sum(array_column($breakdown, 'tax'));

        return [
            'subtotal' => Money::round($subtotal),
            'discount_total' => Money::round($discount),
            'net_total' => $netTotal,
            'tax_total' => $tax,
            'total' => Money::sum([$netTotal, $tax]),
            'tax_breakdown' => $breakdown,
        ];
    }
}
