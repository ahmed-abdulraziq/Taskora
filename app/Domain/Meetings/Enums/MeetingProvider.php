<?php

namespace App\Domain\Meetings\Enums;

/**
 * Where a meeting happens: a room, a link pasted from Zoom, Google Meet
 * or anything else, or Microsoft Teams once the company connects it.
 */
enum MeetingProvider: string
{
    case InPerson = 'in_person';
    case Link = 'link';
    case Teams = 'teams';

    /**
     * Made on a service the company connects with its own account.
     */
    public function isOnline(): bool
    {
        return $this === self::Teams;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
