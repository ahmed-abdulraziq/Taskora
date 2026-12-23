<?php

namespace App\Domain\Companies\Enums;

/**
 * What happens when someone with the company's verified email domain
 * signs up (T-119).
 */
enum JoinPolicy: string
{
    case Off = 'off';
    // They join as Members by themselves.
    case Auto = 'auto';
    // They ask, and an Owner or Admin approves.
    case Request = 'request';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
