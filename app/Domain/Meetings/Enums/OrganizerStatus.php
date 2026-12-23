<?php

namespace App\Domain\Meetings\Enums;

/**
 * The organizer account online meetings are made in: signed in, or its
 * sign-in stopped working and an admin has to connect it again.
 */
enum OrganizerStatus: string
{
    case Connected = 'connected';
    case NeedsReconnect = 'needs_reconnect';
}
