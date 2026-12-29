<?php

namespace App\Domain\Meetings\Enums;

/**
 * Who said someone attended: the organizer, the person themselves, or
 * the online meeting service's attendance report.
 */
enum AttendanceSource: string
{
    case Manual = 'manual';
    case Attendee = 'self';
    case Teams = 'teams';
    case GoogleMeet = 'google_meet';

    /**
     * The source for an online meeting service's own report.
     */
    public static function reportOf(MeetingProvider $provider): ?self
    {
        return match ($provider) {
            MeetingProvider::Teams => self::Teams,
            MeetingProvider::GoogleMeet => self::GoogleMeet,
            default => null,
        };
    }

    public function isReport(): bool
    {
        return $this === self::Teams || $this === self::GoogleMeet;
    }
}
