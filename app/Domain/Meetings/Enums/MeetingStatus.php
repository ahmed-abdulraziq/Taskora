<?php

namespace App\Domain\Meetings\Enums;

enum MeetingStatus: string
{
    case Scheduled = 'scheduled';
    case Cancelled = 'cancelled';
}
