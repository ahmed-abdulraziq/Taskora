<?php

namespace App\Domain\Erp\Enums;

/**
 * What someone needs to clock in at the company.
 */
enum AttendanceCheck: string
{
    case None = 'none';
    case Location = 'location';
    case Device = 'device';
    case Either = 'either';
    case Both = 'both';

    public function usesLocation(): bool
    {
        return in_array($this, [self::Location, self::Either, self::Both], true);
    }

    public function usesDevice(): bool
    {
        return in_array($this, [self::Device, self::Either, self::Both], true);
    }
}
