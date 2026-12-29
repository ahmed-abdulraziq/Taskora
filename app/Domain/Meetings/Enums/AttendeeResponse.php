<?php

namespace App\Domain\Meetings\Enums;

enum AttendeeResponse: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Tentative = 'tentative';
    case Declined = 'declined';

    /**
     * The answers someone can give (not "pending").
     *
     * @return list<string>
     */
    public static function answers(): array
    {
        return [self::Accepted->value, self::Tentative->value, self::Declined->value];
    }

    /**
     * The calendar invite's PARTSTAT for this answer.
     */
    public function partstat(): string
    {
        return match ($this) {
            self::Pending => 'NEEDS-ACTION',
            self::Accepted => 'ACCEPTED',
            self::Tentative => 'TENTATIVE',
            self::Declined => 'DECLINED',
        };
    }
}
