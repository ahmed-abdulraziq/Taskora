<?php

namespace App\Domain\TimeTracking\Enums;

enum TimeEntrySource: string
{
    // Started and stopped with the timer.
    case Timer = 'timer';
    // Added by hand, or by typing in a timesheet cell.
    case Manual = 'manual';
    // Accepted from a meeting's suggestion (T-312).
    case Meeting = 'meeting';
}
