<?php

namespace App\Domain\Erp\Enums;

enum PurchaseStatus: string
{
    case Draft = 'draft';
    // Sent to the supplier; some of it may have come.
    case Ordered = 'ordered';
    // All of it came, or no more of it will.
    case Received = 'received';
    case Cancelled = 'cancelled';

    /**
     * Whether the supplier is owed for it.
     */
    public function counts(): bool
    {
        return $this === self::Ordered || $this === self::Received;
    }

    /**
     * @return list<string>
     */
    public static function counted(): array
    {
        return [self::Ordered->value, self::Received->value];
    }
}
