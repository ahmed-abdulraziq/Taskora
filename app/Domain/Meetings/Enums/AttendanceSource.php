<?php

namespace App\Domain\Meetings\Enums;

/**
 * Who said someone attended: the organizer, the person themselves, or
 * Teams' attendance report (once Teams is connected).
 */
enum AttendanceSource: string
{
    case Manual = 'manual';
    case Attendee = 'self';
    case Teams = 'teams';
}
