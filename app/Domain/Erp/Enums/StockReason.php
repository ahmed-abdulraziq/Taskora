<?php

namespace App\Domain\Erp\Enums;

/**
 * Why a quantity came in or left.
 */
enum StockReason: string
{
    // What was there when the company started keeping count.
    case Opening = 'opening';
    case Received = 'received';
    // Sent back to the supplier.
    case Returned = 'returned';
    // On an issued statement, and back when that statement is voided.
    case Sold = 'sold';
    case Unsold = 'unsold';
    // What a count found different.
    case Counted = 'counted';
    case Damaged = 'damaged';
    // Taken for the company's own work, or a project's.
    case Used = 'used';

    /**
     * What counts as a cost when it leaves. Buying stock isn't one: it's
     * worth what was paid until it's sold.
     *
     * @return list<string>
     */
    public static function costs(): array
    {
        return array_column([self::Sold, self::Unsold, self::Counted, self::Damaged, self::Used], 'value');
    }

    /**
     * What a person takes out by hand.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Damaged, self::Used];
    }
}
